<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Middleware;

use MaskuLabs\InertiaPsr\InertiaInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class EncryptHistoryMiddleware implements MiddlewareInterface
{
    public function __construct(
        protected InertiaInterface $inertia,
    ) {}

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->inertia->encryptHistory();
        return $handler->handle($request);
    }
}
