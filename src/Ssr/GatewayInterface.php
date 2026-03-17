<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

interface GatewayInterface
{
    /**
     * Dispatch the Inertia page to the SSR engine.
     *
     * @param array<string, mixed> $page
     */
    public function dispatch(array $page): ?Response;
}
