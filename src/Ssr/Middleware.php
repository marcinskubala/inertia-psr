<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** @psalm-suppress ClassMustBeFinal */
class Middleware implements MiddlewareInterface
{
    public function __construct(
        protected GatewayInterface $gateway,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): PsrResponseInterface
    {
        $response = $handler->handle($request);

        if (RequestHelper::isInertia($request) || !($response instanceof ResponseInterface)) {
            return $response;
        }

        $pageData = $response->getPageData();

        $ssrResponse = $this->gateway->dispatch($pageData);

        return $ssrResponse instanceof Response ? $response->withViewData('ssrResponse', $ssrResponse) : $response;
    }
}
