<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props\ScrollProp;

use JsonSerializable;

class ScrollMetadata implements ProvidesScrollMetadataInterface, JsonSerializable
{
    /**
     * Create a new scroll metadata instance.
     */
    public function __construct(
        protected string $pageName,
        protected int|string|null $previousPage = null,
        protected int|string|null $nextPage = null,
        protected int|string|null $currentPage = null,
    ) {}

    /**
     * Get the page name parameter.
     */
    public function getPageName(): string
    {
        return $this->pageName;
    }

    /**
     * Get the previous page identifier.
     */
    public function getPreviousPage(): int|string|null
    {
        return $this->previousPage;
    }

    /**
     * Get the next page identifier.
     */
    public function getNextPage(): int|string|null
    {
        return $this->nextPage;
    }

    /**
     * Get the current page identifier.
     */
    public function getCurrentPage(): int|string|null
    {
        return $this->currentPage;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'pageName' => $this->getPageName(),
            'previousPage' => $this->getPreviousPage(),
            'nextPage' => $this->getNextPage(),
            'currentPage' => $this->getCurrentPage(),
        ];
    }
}
