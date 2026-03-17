<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ResponseFactory implements ResponseFactoryInterface
{
    public function __construct(
        protected PsrResponseFactoryInterface $psrResponseFactory,
        protected StreamFactoryInterface $streamFactory,
        protected PageResolverInterface $pageResolver,
        protected Flash $flash,
    ) {}

    public function createResponse(ServerRequestInterface $request, Page $page, string $rootView): ResponseInterface
    {
        $psrResponse = $this->psrResponseFactory->createResponse()
            ->withHeader('Content-Type', 'text/html; charset=UTF-8');

        if (RequestHelper::isInertia($request)) {
            $psrResponse = $psrResponse
                ->withHeader(Header::Inertia->value, 'true')
                ->withHeader('Content-Type', 'application/json; charset=UTF-8');
        }

        return new Response(
            request: $request,
            response: $psrResponse,
            streamFactory: $this->streamFactory,
            pageResolver: $this->pageResolver,
            flash: $this->flash,
            page: $page,
            rootView: $rootView,
        );
    }
}
