<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\CustomPropResolver;

use Closure;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use Yiisoft\Arrays\ArrayableInterface;

final readonly class CustomPropResolver implements CustomPropResolverInterface
{
    public function __construct(
        private CallableResolverInterface $callableResolver,
    ) {}

    public function resolve(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Closure => $this->callableResolver->resolve($value),
            $value instanceof ArrayableInterface => $value->toArray(),
            default => $value,
        };
    }
}
