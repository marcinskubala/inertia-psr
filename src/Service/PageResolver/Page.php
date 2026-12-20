<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PageResolver;

final readonly class Page
{
    public function __construct(
        public string $component,
        public array $shared,
        public array $props,
        public string $url,
        public string $version,
        public bool $clearHistory,
        public bool $encryptHistory,
        public bool $preserveFragment = false,
    ) {}

    public function withProps(array $props): self
    {
        return new self(
            $this->component,
            $this->shared,
            $props,
            $this->url,
            $this->version,
            $this->clearHistory,
            $this->encryptHistory,
            $this->preserveFragment,
        );
    }
}
