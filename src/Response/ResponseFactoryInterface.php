<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use Psr\Http\Message\ServerRequestInterface;

interface ResponseFactoryInterface
{
    public function createResponse(
        ServerRequestInterface $request,
        Page $page,
        string $rootView,
    ): ResponseInterface;
}
