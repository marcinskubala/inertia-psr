<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\CustomPropResolver;

interface CustomPropResolverInterface
{
    public function resolve(mixed $value): mixed;
}
