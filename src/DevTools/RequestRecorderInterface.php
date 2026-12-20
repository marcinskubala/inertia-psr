<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\DevTools;

use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Optional observer of the Inertia page and prop lifecycle.
 *
 * When configured, the same recorder instance must be shared by Inertia,
 * Middleware, PageResolver and PropsResolver for the current request.
 * Implementations must not resolve or modify props, or let diagnostic failures
 * interrupt the request. Request/response recording is handled by the
 * DevTools integration's own middleware.
 */
interface RequestRecorderInterface
{
    /**
     * Observe the props returned by the Inertia middleware's share() method.
     * @param array<string, mixed> $shared
     */
    public function sharedPropsResolved(object $middleware, array $shared): void;

    /**
     * Observe the known keys registered by an Inertia::share() call.
     * @param list<array-key> $keys
     */
    public function propsShared(array $keys): void;

    /**
     * Observe a new page before its props are resolved.
     */
    public function pageRendering(Page $page): void;

    /**
     * Observe a successfully resolved prop, receiving its original prop type.
     */
    public function propResolved(string $path, mixed $prop): void;

    /**
     * Observe a rescued prop that was omitted from the response.
     */
    public function propRescued(string $path, mixed $prop): void;

    /**
     * Observe the resolved page payload, including props, metadata and flash data.
     * @param array<string, mixed> $page
     */
    public function pageRendered(ServerRequestInterface $request, array $page): void;
}
