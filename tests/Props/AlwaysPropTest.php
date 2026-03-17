<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;

final class AlwaysPropTest extends TestCase
{
    public function test_can_invoke(): void
    {
        $alwaysProp = new AlwaysProp(
            new CallableResolver(),
            function () {
                return 'An always value';
            },
        );

        $this->assertSame('An always value', $alwaysProp());
    }

    public function test_can_accept_scalar_values(): void
    {
        $alwaysProp = new AlwaysProp(new CallableResolver(), 'An always value');

        $this->assertSame('An always value', $alwaysProp());
    }

    public function test_string_function_names_are_not_invoked(): void
    {
        $alwaysProp = new AlwaysProp(new CallableResolver(), 'date');

        $this->assertSame('date', $alwaysProp());
    }

    public function test_can_accept_callables(): void
    {
        $callable = new class {
            public function __invoke(): string
            {
                return 'An always value';
            }
        };

        $alwaysProp = new AlwaysProp(new CallableResolver(), $callable);

        $this->assertSame('An always value', $alwaysProp());
    }
}
