<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

interface HasHealthCheckInterface
{
    /**
     * Determine if the SSR server is healthy and responsive.
     */
    public function isHealthy(): bool;
}
