<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use Closure;
use DateTimeImmutable;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CallableResolverTest extends TestCase
{
    public function test_resolve_returns_scalar_value_without_changes(): void
    {
        $resolver = new CallableResolver();

        $this->assertSame('plain-value', $resolver->resolve('plain-value'));
        $this->assertSame(123, $resolver->resolve(123));
        $this->assertNull($resolver->resolve(null));
    }

    public function test_resolve_returns_array_without_changes(): void
    {
        $resolver = new CallableResolver();

        $value = ['name' => 'Jonathan', 'role' => 'admin'];

        $this->assertSame($value, $resolver->resolve($value));
    }

    public function test_resolve_executes_closure(): void
    {
        $resolver = new CallableResolver();

        $result = $resolver->resolve(static fn(): string => 'resolved-from-closure');

        $this->assertSame('resolved-from-closure', $result);
    }

    public function test_resolve_executes_closure_only_once_when_it_returns_another_closure(): void
    {
        $resolver = new CallableResolver();

        $result = $resolver->resolve(static fn(): Closure => static fn(): string => 'deep-value');

        $this->assertInstanceOf(Closure::class, $result);
        $this->assertSame('deep-value', $result());
    }

    public function test_resolve_executes_invokable_object(): void
    {
        $resolver = new CallableResolver();

        $invokable = new class {
            public bool $invoked = false;

            public function __invoke(): string
            {
                $this->invoked = true;

                return 'resolved-from-invokable';
            }
        };

        $result = $resolver->resolve($invokable);

        $this->assertSame('resolved-from-invokable', $result);
        $this->assertTrue($invokable->invoked);
    }

    public function test_resolve_returns_array_callable_without_invoking_it(): void
    {
        $resolver = new CallableResolver();

        $callable = [new class {
            public function make(): string
            {
                return 'resolved-from-array-callable';
            }
        }, 'make'];

        $this->assertSame($callable, $resolver->resolve($callable));
    }

    public function test_resolve_returns_static_array_callable_without_invoking_it(): void
    {
        $resolver = new CallableResolver();
        $value = [DateTimeImmutable::class, 'getLastErrors'];

        $this->assertIsCallable($value);
        $this->assertSame($value, $resolver->resolve($value));
    }

    public function test_resolve_returns_non_callable_object_without_changes(): void
    {
        $resolver = new CallableResolver();
        $value = new stdClass();

        $this->assertSame($value, $resolver->resolve($value));
    }

    public function test_resolve_returns_string_callable_name_without_invoking_it(): void
    {
        $resolver = new CallableResolver();

        $this->assertSame('strlen', $resolver->resolve('strlen'));
    }
}
