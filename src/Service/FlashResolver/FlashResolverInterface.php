<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\FlashResolver;

interface FlashResolverInterface
{
    /**
     * Resolve flash data from the session.
     *
     * @return array<string, mixed>
     */
    public function resolveFlashData(): array;
}
