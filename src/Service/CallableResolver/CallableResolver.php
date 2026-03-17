<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\CallableResolver;

use Closure;

use function call_user_func;
use function is_callable;
use function is_string;

final readonly class CallableResolver implements CallableResolverInterface
{
    public function resolve(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Closure => $value(),
            !is_string($value) && is_callable($value) => call_user_func($value),
            default => $value,
        };
    }
}
