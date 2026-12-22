<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Middleware;

use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;

final readonly class EnsureGetOnRedirect implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (
            $response->getStatusCode() === 302
            && RequestHelper::isInertia($request)
            && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE'], true)
        ) {
            return $response->withStatus(303);
        }

        return $response;
    }
}
