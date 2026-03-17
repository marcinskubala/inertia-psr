<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;

final class OptionalPropTest extends TestCase
{
    public function test_can_invoke(): void
    {
        $optionalProp = new OptionalProp(
            new CallableResolver(),
            function () {
                return 'A lazy value';
            },
        );

        $this->assertSame('A lazy value', $optionalProp());
    }

    public function test_is_onceable(): void
    {
        $optionalProp = new OptionalProp(new CallableResolver(), fn() => 'value')
            ->once()
            ->as('custom-key')
            ->until(60);

        $this->assertTrue($optionalProp->shouldResolveOnce());
        $this->assertSame('custom-key', $optionalProp->getKey());
        $this->assertNotNull($optionalProp->expiresAt());
    }
}
