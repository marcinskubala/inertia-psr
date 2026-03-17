<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PageResolver;

use Psr\Http\Message\ServerRequestInterface;

interface PageResolverInterface
{
    /**
     * Resolve page to page data
     *
     * @return array<string, mixed>
     */
    public function resolve(ServerRequestInterface $request, Page $page): array;
}
