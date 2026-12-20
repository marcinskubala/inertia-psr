<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\CallableResolver;

use function is_callable;
use function is_object;

final readonly class CallableResolver implements CallableResolverInterface
{
    public function resolve(mixed $value): mixed
    {
        return is_object($value) && is_callable($value) ? $value() : $value;
    }
}
