<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;

final class DeepMergePropTest extends TestCase
{
    public function test_can_invoke_with_a_callback(): void
    {
        $mergeProp = new MergeProp(new CallableResolver(), fn() => 'A merge prop value')->deepMerge();

        $this->assertSame('A merge prop value', $mergeProp());
    }

    public function test_can_invoke_with_a_non_callback(): void
    {
        $mergeProp = new MergeProp(new CallableResolver(), ['key' => 'value'])->deepMerge();

        $this->assertSame(['key' => 'value'], $mergeProp());
    }

    public function test_can_use_single_string_as_key_to_match_on(): void
    {
        $mergeProp = new MergeProp(new CallableResolver(), ['key' => 'value'])->matchOn('key');

        $this->assertEquals(['key'], $mergeProp->matchesOn());
    }

    public function test_can_use_an_array_of_strings_as_keys_to_match_on(): void
    {
        $mergeProp = new MergeProp(new CallableResolver(), ['key' => 'value'])->matchOn(['key', 'anotherKey']);

        $this->assertEquals(['key', 'anotherKey'], $mergeProp->matchesOn());
    }
}
