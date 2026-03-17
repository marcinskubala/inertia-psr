<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;

enum TestBackedEnum: string
{
    case Foo = 'foo-value';
}

enum TestUnitEnum
{
    case Baz;
}

final class OncePropTest extends TestCase
{
    public function test_can_invoke_with_a_callback(): void
    {
        $onceProp = new OnceProp(
            new CallableResolver(),
            function () {
                return 'A once prop value';
            },
        );

        $this->assertSame('A once prop value', $onceProp());
    }

    public function test_can_set_custom_key(): void
    {
        $onceProp = new OnceProp(new CallableResolver(), fn() => 'value');

        $result = $onceProp->as('custom-key');
        $this->assertSame($onceProp, $result);
        $this->assertSame('custom-key', $onceProp->getKey());

        $onceProp->as(TestBackedEnum::Foo);
        $this->assertSame('foo-value', $onceProp->getKey());

        $onceProp->as(TestUnitEnum::Baz);
        $this->assertSame('Baz', $onceProp->getKey());
    }

    public function test_should_not_be_refreshed_by_default(): void
    {
        $onceProp = new OnceProp(new CallableResolver(), fn() => 'value');

        $this->assertFalse($onceProp->shouldBeRefreshed());
    }

    public function test_can_forcefully_refresh(): void
    {
        $onceProp = new OnceProp(new CallableResolver(), fn() => 'value');
        $onceProp->fresh();

        $this->assertTrue($onceProp->shouldBeRefreshed());
    }

    public function test_can_disable_forceful_refresh(): void
    {
        $onceProp = new OnceProp(new CallableResolver(), fn() => 'value');
        $onceProp->fresh();
        $onceProp->fresh(false);

        $this->assertFalse($onceProp->shouldBeRefreshed());
    }
}
