<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use Closure;
use CurlHandle;

interface ConfiguresSsrRequestsInterface
{
    /**
     * Customize outgoing SSR requests, or reset the customization with null.
     *
     * @param (Closure(CurlHandle): void)|null $callback
     */
    public function configureRequestUsing(?Closure $callback = null): void;
}
