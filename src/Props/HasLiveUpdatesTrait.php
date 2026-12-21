<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use LogicException;
use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use ReflectionClass;
use Throwable;

use function in_array;
use function is_array;
use function is_string;

trait HasLiveUpdatesTrait
{
    protected bool $live = false;

    /**
     * Each declaration retains its own events and channels.
     *
     * @var list<array{events: array<int, string|BroadcastEventInterface>, channels: array<int, string|Channel>}>
     */
    protected array $liveDeclarations = [];

    protected ?int $liveThrottle = null;

    /**
     * @param string|BroadcastEventInterface|array<int, string|BroadcastEventInterface>|null $on
     * @param string|Channel|array<int, string|Channel>|null $channel
     */
    public function live(string|BroadcastEventInterface|array|null $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): static
    {
        if ($this instanceof MergeableInterface && $this->shouldMerge()) {
            throw new LogicException('Live updates are not supported on merge properties.');
        }

        $this->live = true;
        $this->liveDeclarations[] = [
            'events' => is_array($on) ? $on : ($on === null ? [] : [$on]),
            'channels' => is_array($channel) ? $channel : ($channel === null ? [] : [$channel]),
        ];

        if ($throttle !== null) {
            $this->liveThrottle = $throttle;
        }

        return $this;
    }

    public function isLive(): bool
    {
        return $this->live;
    }

    public function liveThrottle(): ?int
    {
        return $this->liveThrottle;
    }

    /**
     * @return list<array{channel: array{name: string, type: string}, events: list<string>}>
     */
    public function liveListeners(): array
    {
        $listeners = [];

        foreach ($this->liveDeclarations as $declaration) {
            foreach ($declaration['events'] as $event) {
                $resolvedEvent = $this->resolveBroadcastEvent($event);

                try {
                    $eventName = $resolvedEvent instanceof BroadcastEventInterface ? $resolvedEvent->broadcastAs() : $resolvedEvent;
                    $channels = $declaration['channels'] ?: $this->channelsFromEvent($resolvedEvent);
                } catch (Throwable $exception) {
                    if (is_string($event) && $resolvedEvent instanceof BroadcastEventInterface && !$exception instanceof LogicException) {
                        throw new LogicException("Unable to resolve the [{$event}] event name or channels from its class. Pass an event instance instead.", previous: $exception);
                    }

                    throw $exception;
                }

                foreach ($channels as $channel) {
                    $channel = is_string($channel) ? new Channel($channel) : $channel;
                    $key = "{$channel->type->value}:{$channel->name}";

                    $listeners[$key] ??= [
                        'channel' => ['name' => $channel->name, 'type' => $channel->type->value],
                        'events' => [],
                    ];

                    if (!in_array($eventName, $listeners[$key]['events'], true)) {
                        $listeners[$key]['events'][] = $eventName;
                    }
                }
            }
        }

        if ($listeners === []) {
            throw new LogicException('A live property must listen for at least one event. Pass the event to the [on] argument.');
        }

        return array_values($listeners);
    }

    /**
     * Resolve an event class implementing the broadcast-event contract without
     * creating its payload. Other strings are literal broadcast names.
     */
    protected function resolveBroadcastEvent(string|BroadcastEventInterface $event): string|BroadcastEventInterface
    {
        if (!is_string($event) || !is_a($event, BroadcastEventInterface::class, true)) {
            return $event;
        }

        try {
            return new ReflectionClass($event)->newInstanceWithoutConstructor();
        } catch (Throwable $exception) {
            throw new LogicException("Unable to resolve the [{$event}] broadcast event. Pass an event instance instead of its class name.", previous: $exception);
        }
    }

    /**
     * @return array<int, string|Channel>
     */
    protected function channelsFromEvent(string|BroadcastEventInterface $event): array
    {
        if (is_string($event)) {
            throw new LogicException("Unable to resolve channels for the [{$event}] event. Pass the [channel] argument.");
        }

        $channels = $event->broadcastOn();
        $channels = is_array($channels) ? $channels : [$channels];

        if ($channels === []) {
            throw new LogicException('The [' . $event::class . '] event does not broadcast on any channels. Pass the [channel] argument instead.');
        }

        return $channels;
    }
}
