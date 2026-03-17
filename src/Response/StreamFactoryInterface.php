<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

interface StreamFactoryInterface
{
    public function createStream(ServerRequestInterface $request, array $pageData, string $rootView, array $viewData): StreamInterface;
}
