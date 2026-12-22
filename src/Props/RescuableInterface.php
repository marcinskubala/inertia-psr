<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

interface RescuableInterface
{
    /**
     * Determine if resolution errors should be rescued.
     */
    public function shouldRescue(): bool;
}
