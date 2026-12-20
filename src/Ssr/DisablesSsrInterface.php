<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use Closure;

interface DisablesSsrInterface
{
    /**
     * Set the condition that determines whether SSR should be disabled.
     */
    public function disable(Closure|bool $condition): void;
}
