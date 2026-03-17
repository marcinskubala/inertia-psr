<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use PHPUnit\Framework\TestCase;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Arrays\ArrayableTrait;
use Closure;
use stdClass;

final class CustomPropResolverTest extends TestCase
{
    public function test_resolve_returns_scalar_value_without_changes(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $this->assertSame('plain-value', $resolver->resolve('plain-value'));
    }

    public function test_resolve_returns_array_without_changes(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $value = ['name' => 'Jonathan', 'role' => 'admin'];

        $this->assertSame($value, $resolver->resolve($value));
    }

    public function test_resolve_executes_closure(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $result = $resolver->resolve(fn() => 'resolved-from-closure');

        $this->assertSame('resolved-from-closure', $result);
    }

    public function test_resolve_executes_closure_only_once_when_it_returns_another_closure(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $result = $resolver->resolve(fn() => fn() => 'deep-value');

        $this->assertInstanceOf(Closure::class, $result);
        $this->assertSame('deep-value', $result());
    }

    public function test_resolve_returns_invokable_object_without_invoking_it(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $invokable = new class {
            public bool $invoked = false;

            public function __invoke(): string
            {
                $this->invoked = true;

                return 'resolved-from-invokable';
            }
        };

        $this->assertSame($invokable, $resolver->resolve($invokable));
        $this->assertFalse($invokable->invoked);
    }

    public function test_resolve_returns_arrayable_from_closure_without_converting_it_to_array(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $result = $resolver->resolve(fn() => new class implements ArrayableInterface {
            use ArrayableTrait;

            public function toArray(array $fields = [], array $expand = [], bool $recursive = true): array
            {
                return [
                    'name' => 'Jonathan',
                    'permissions' => ['manage-users'],
                ];
            }
        });

        $this->assertInstanceOf(ArrayableInterface::class, $result);
        $this->assertSame(
            [
                'name' => 'Jonathan',
                'permissions' => ['manage-users'],
            ],
            $result->toArray(),
        );
    }

    public function test_resolve_converts_arrayable_to_array(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $arrayable = new class implements ArrayableInterface {
            use ArrayableTrait;

            public function toArray(array $fields = [], array $expand = [], bool $recursive = true): array
            {
                return [
                    'name' => 'Jonathan',
                    'role' => 'admin',
                ];
            }
        };

        $this->assertSame(
            [
                'name' => 'Jonathan',
                'role' => 'admin',
            ],
            $resolver->resolve($arrayable),
        );
    }

    public function test_resolve_returns_null_without_changes(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $this->assertNull($resolver->resolve(null));
    }

    public function test_resolve_returns_object_without_changes_when_it_is_not_supported_type(): void
    {
        $resolver = new CustomPropResolver(new CallableResolver());

        $object = new stdClass();
        $object->name = 'Jonathan';

        $this->assertSame($object, $resolver->resolve($object));
    }
}
