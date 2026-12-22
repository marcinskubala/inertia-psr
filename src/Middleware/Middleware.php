<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Middleware;

use Closure;
use LogicException;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Response\ResponseInterface as InertiaResponseInterface;
use MaskuLabs\InertiaPsr\Session\PreviousLocationInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function in_array;

/** @psalm-suppress ClassMustBeFinal */
class Middleware implements MiddlewareInterface
{
    public function __construct(
        protected InertiaInterface $inertia,
        protected PsrResponseFactoryInterface $psrResponseFactory,
        protected FlashInterface $flash,
        protected SessionInterface $session,
        protected ?RequestRecorderInterface $recorder = null,
        protected bool $storePreviousUrl = false,
    ) {
        if ($storePreviousUrl && !$session instanceof PreviousLocationInterface) {
            throw new LogicException('Storing previous URLs requires a session implementing PreviousLocationInterface.');
        }
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(ServerRequestInterface $request): array
    {
        return [
            'errors' => $this->inertia->always(
                $this->resolveValidationErrors($request),
            ),
        ];
    }

    /**
     * Define the props that are shared once and remembered across navigations.
     *
     * @return array<string, Closure|OnceProp>
     */
    public function shareOnce(ServerRequestInterface $request): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $shared = $this->share($request);
        $this->inertia->share($shared);
        $this->recorder?->sharedPropsResolved($this, $shared);

        foreach ($this->shareOnce($request) as $key => $value) {
            match (true) {
                $value instanceof OnceProp => $this->inertia->share($key, $value),
                default => $this->inertia->shareOnce($key, $value),
            };
        }

        $response = $handler->handle($request);

        $vary = array_filter(array_map(trim(...), explode(',', $response->getHeaderLine('Vary'))));
        $response = [...$vary, Header::Inertia->value]
                |> array_unique(...)
                |> (static fn(array $x): string => implode(', ', $x))
                |> (static fn(string $x): ResponseInterface => $response->withHeader('Vary', $x));

        $isRedirect = $this->isRedirect($response);

        if ($isRedirect || $this->isLocationResponse($response)) {
            $this->reflash($request);
        }

        if (!RequestHelper::isInertia($request)) {
            return $this->resolvePageData($response);
        }

        if ($this->shouldStoreCurrentUrl($request, $response)) {
            $this->storeCurrentUrl($request);
        }

        if ($request->getMethod() === 'GET' && $request->getHeaderLine(Header::Version->value) !== $this->inertia->getVersion()) {
            $response = $this->onVersionChange($request, $response);
        }

        if ($response->getStatusCode() === 200 && $response->getBody()->getSize() === 0) {
            $response = $this->onEmptyResponse($request, $response);

            if ($this->isRedirect($response)) {
                $this->reflash($request);
            }
        }

        if ($response->getStatusCode() === 302 && in_array($request->getMethod(), ['PUT', 'PATCH', 'DELETE', 'QUERY'])) {
            $response = $response->withStatus(303);
        }

        if ($isRedirect && $this->redirectHasFragment($response) && !RequestHelper::isPrefetch($request)) {
            $response = $this->onRedirectWithFragment($request, $response);
        }

        return $this->resolvePageData($response);
    }

    /**
     * Determine if this Inertia visit should update the previous location.
     */
    public function shouldStoreCurrentUrl(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        return $this->storePreviousUrl
            && $this->session instanceof PreviousLocationInterface
            && RequestHelper::isInertia($request)
            && $request->getMethod() === 'GET'
            && $request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest'
            && !RequestHelper::isPrefetch($request)
            && !$this->isPartialReload($request, $response);
    }

    /**
     * Handle redirects with URL fragments.
     */
    public function onRedirectWithFragment(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->psrResponseFactory
            ->createResponse(409)
            ->withHeader(Header::Redirect->value, $response->getHeaderLine('Location'));
    }

    /**
     * Handle empty responses.
     */
    public function onEmptyResponse(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->inertia->back();
    }

    /**
     * Handle version changes.
     */
    public function onVersionChange(ServerRequestInterface $serverRequest, ResponseInterface $response): ResponseInterface
    {
        $this->flash->reflash();
        $this->inertia->reflashPulled();
        return $this->inertia->location((string) $serverRequest->getUri())
            ->withHeader(Header::Version->value, $this->inertia->getVersion());
    }

    /**
     * Resolves and prepares validation errors in such
     * a way that they are easier to use client-side.
     */
    public function resolveValidationErrors(ServerRequestInterface $request): object
    {
        $errors = $this->flash->get('errors') ?: [];
        return (object) $errors;
    }

    /**
     * Resolve the final page while the request's session is still available.
     */
    protected function resolvePageData(ResponseInterface $response): ResponseInterface
    {
        if ($response instanceof InertiaResponseInterface
            && !$this->isRedirect($response)
            && !$this->isLocationResponse($response)
        ) {
            $response->getPageData();
        }

        return $response;
    }

    /**
     * Store the current URL in the session.
     */
    protected function storeCurrentUrl(ServerRequestInterface $request): void
    {
        if ($this->session instanceof PreviousLocationInterface) {
            $this->session->storePreviousLocation($request);
        }
    }

    /**
     * Determine if the request reloads the same component that was rendered.
     */
    protected function isPartialReload(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        return $request->getHeaderLine(Header::PartialComponent->value) !== ''
            && $response instanceof InertiaResponseInterface
            && RequestHelper::isPartial($request, $response->getPage()->component);
    }

    /**
     * Reflash the session data for the next request.
     */
    protected function reflash(ServerRequestInterface $request): void
    {
        if ($flashed = $this->inertia->getFlashed()) {
            $this->flash->set(SessionKey::FlashData->value, $flashed);
        }
    }

    /**
     * Determine if the response instructs the client to visit another location.
     */
    protected function isLocationResponse(ResponseInterface $response): bool
    {
        return $response->getStatusCode() === 409
            && $response->hasHeader(Header::Location->value);
    }

    protected function isRedirect(ResponseInterface $response): bool
    {
        return in_array($response->getStatusCode(), [201, 301, 302, 303, 307, 308], true);
    }

    /**
     * Determine if the redirect response contains a URL fragment.
     */
    protected function redirectHasFragment(ResponseInterface $response): bool
    {
        return str_contains($response->getHeaderLine('Location'), '#');
    }
}
