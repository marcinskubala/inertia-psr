<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props\ScrollProp;

interface ProvidesScrollMetadataInterface
{
    /**
     * Get the page name parameter.
     */
    public function getPageName(): string;

    /**
     * Get the previous page identifier.
     */
    public function getPreviousPage(): int|string|null;

    /**
     * Get the next page identifier.
     */
    public function getNextPage(): int|string|null;

    /**
     * Get the current page identifier.
     */
    public function getCurrentPage(): int|string|null;
}
