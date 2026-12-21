<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PropsResolver;

use Psr\Http\Message\ServerRequestInterface;

interface BroadcastPropsResolverInterface
{
    /**
     * Resolve broadcast values without page filtering, metadata or dot-path expansion.
     *
     * @param array<array-key, mixed> $props
     * @return array<array-key, mixed>
     */
    public function resolveBroadcastProps(ServerRequestInterface $request, array $props): array;
}
