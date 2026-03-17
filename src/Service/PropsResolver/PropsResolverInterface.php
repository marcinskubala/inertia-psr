<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PropsResolver;

use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use Psr\Http\Message\ServerRequestInterface;

interface PropsResolverInterface
{
    /**
     * Resolve the given shared and page props, collecting their metadata.
     *
     * @param array<array-key, mixed|ProvidesInertiaPropertiesInterface> $shared
     * @param array<array-key, mixed|ProvidesInertiaPropertiesInterface> $props
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    public function resolve(
        ServerRequestInterface $request,
        string $component,
        array $shared,
        array $props,
    ): array;
}
