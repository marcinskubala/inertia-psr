<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use LogicException;
use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use MaskuLabs\InertiaPsr\Broadcasting\ChannelType;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\LiveProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LivePropTest extends TestCase
{
    public function test_live_prop_resolves_value_lazily_and_has_listeners(): void
    {
        $calls = 0;
        $prop = new LiveProp(
            new CallableResolver(),
            static function () use (&$calls): int {
                return ++$calls;
            },
            on: 'Updated',
            channel: 'orders',
        );

        $this->assertTrue($prop->isLive());
        $this->assertNull($prop->liveThrottle());
        $this->assertSame([
            ['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['Updated']],
        ], $prop->liveListeners());
        $this->assertSame(0, $calls);
        $this->assertSame(1, $prop());
    }

    public function test_repeated_declarations_group_events_without_leaking_channels(): void
    {
        $private = new Channel('orders.1', ChannelType::Private);
        $prop = new LiveProp(new CallableResolver(), 1, ['Created', 'Updated'], $private, 500);
        $prop->live('Updated', $private)
            ->live(['Updated', 'Removed'], ['orders', $private])
            ->live(throttle: 0);

        $this->assertSame(0, $prop->liveThrottle());
        $this->assertSame([
            ['channel' => ['name' => 'orders.1', 'type' => 'private'], 'events' => ['Created', 'Updated', 'Removed']],
            ['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['Updated', 'Removed']],
        ], $prop->liveListeners());
    }

    public function test_channels_of_the_same_name_but_different_types_are_distinct(): void
    {
        $prop = new LiveProp(
            new CallableResolver(),
            null,
            'Updated',
            [
                'test',
                new Channel('test', ChannelType::Private),
                new Channel('test', ChannelType::Presence),
                new Channel('test', ChannelType::EncryptedPrivate),
            ],
        );

        $this->assertSame([
            ['channel' => ['name' => 'test', 'type' => 'public'], 'events' => ['Updated']],
            ['channel' => ['name' => 'test', 'type' => 'private'], 'events' => ['Updated']],
            ['channel' => ['name' => 'test', 'type' => 'presence'], 'events' => ['Updated']],
            ['channel' => ['name' => 'test', 'type' => 'encrypted-private'], 'events' => ['Updated']],
        ], $prop->liveListeners());
    }

    public function test_event_instance_can_supply_channels_and_broadcast_name(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1, new OrderUpdated(42));
        $this->assertSame([
            ['channel' => ['name' => 'orders.42', 'type' => 'private'], 'events' => ['OrderUpdated']],
        ], $prop->liveListeners());

        $explicit = new LiveProp(new CallableResolver(), 1, new OrderUpdated(42), 'overridden');
        $this->assertSame([
            ['channel' => ['name' => 'overridden', 'type' => 'public'], 'events' => ['OrderUpdated']],
        ], $explicit->liveListeners());
    }

    public function test_event_class_can_supply_fixed_broadcast_name_and_channel(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1, OrdersChanged::class);
        $this->assertSame([
            ['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['OrdersChanged']],
        ], $prop->liveListeners());
    }

    public function test_event_class_with_dynamic_channel_requires_instance_or_explicit_channel(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1, OrderUpdated::class);
        $this->expectException(LogicException::class);
        $prop->liveListeners();
    }

    public function test_explicit_channel_allows_event_class_with_dynamic_channel(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1, OrderUpdated::class, 'orders');
        $this->assertSame([
            ['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['OrderUpdated']],
        ], $prop->liveListeners());
    }

    public function test_live_prop_requires_events(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1);
        $this->expectException(LogicException::class);
        $prop->liveListeners();
    }

    public function test_literal_event_requires_a_channel(): void
    {
        $prop = new LiveProp(new CallableResolver(), 1, 'Updated');
        $this->expectException(LogicException::class);
        $prop->liveListeners();
    }

    #[DataProvider('mergeCases')]
    public function test_live_and_merge_cannot_be_combined(string $first, string $second): void
    {
        $prop = new DeferProp(new CallableResolver(), static fn(): array => []);
        if ($first === 'live') {
            $prop->live('Updated', 'orders');
        } else {
            $prop->{$first}();
        }

        $this->expectException(LogicException::class);
        if ($second === 'live') {
            $prop->live('Updated', 'orders');
        } else {
            $prop->{$second}();
        }
    }

    public static function mergeCases(): iterable
    {
        yield ['merge', 'live'];
        yield ['deepMerge', 'live'];
        yield ['live', 'merge'];
        yield ['live', 'deepMerge'];
    }
}

final readonly class OrderUpdated implements BroadcastEventInterface
{
    public function __construct(private int $id) {}

    public function broadcastAs(): string
    {
        return 'OrderUpdated';
    }

    public function broadcastOn(): Channel
    {
        return new Channel('orders.' . $this->id, ChannelType::Private);
    }
}

final readonly class OrdersChanged implements BroadcastEventInterface
{
    public function broadcastAs(): string
    {
        return 'OrdersChanged';
    }

    public function broadcastOn(): string
    {
        return 'orders';
    }
}
