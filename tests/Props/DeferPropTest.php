<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;

final class DeferPropTest extends TestCase
{
    public function test_can_invoke(): void
    {
        $deferProp = new DeferProp(
            new CallableResolver(),
            function () {
                return 'A deferred value';
            },
            'default',
        );

        $this->assertSame('A deferred value', $deferProp());
        $this->assertSame('default', $deferProp->group());
        $this->assertFalse($deferProp->shouldRescue());
    }

    public function test_can_be_marked_as_rescuable(): void
    {
        $deferProp = new DeferProp(new CallableResolver(), static fn(): string => 'value', rescue: true);

        $this->assertTrue($deferProp->shouldRescue());
    }

    public function test_can_invoke_and_merge(): void
    {
        $deferProp = new DeferProp(
            new CallableResolver(),
            function () {
                return 'A deferred value';
            },
        )->merge();

        $this->assertSame('A deferred value', $deferProp());
    }

    public function test_is_onceable(): void
    {
        $deferProp = new DeferProp(
            new CallableResolver(),
            fn() => 'value',
        )->once(as: 'custom-key', until: 60);

        $this->assertTrue($deferProp->shouldResolveOnce());
        $this->assertSame('custom-key', $deferProp->getKey());
        $this->assertNotNull($deferProp->expiresAt());
    }
}
