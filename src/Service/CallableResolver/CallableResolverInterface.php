<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\CallableResolver;

interface CallableResolverInterface
{
    public function resolve(mixed $value): mixed;
}
