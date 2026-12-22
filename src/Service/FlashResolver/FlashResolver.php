<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\FlashResolver;

use MaskuLabs\InertiaPsr\Flash\Flash;

final readonly class FlashResolver implements FlashResolverInterface
{
    public function __construct(
        protected Flash $flash,
    ) {}

    /**
     * @inheritDoc
     */
    public function resolveFlashData(): array
    {
        $flashed = $this->flash->pullFlashedForPage();
        return $flashed !== [] ? ['flash' => $flashed] : [];
    }
}
