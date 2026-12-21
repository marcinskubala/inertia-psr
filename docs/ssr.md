# Server-side rendering (SSR)

`maskulabs/inertia-psr` supports server-side rendering of Inertia pages through
an HTTP gateway and PSR-15 middleware. For frontend setup, including page
resolution, the SSR entry point and hydration, refer to the
[official Inertia v3 SSR documentation](https://inertiajs.com/docs/v3/advanced/server-side-rendering).
This guide covers the PHP adapter and its integration with the SSR engine.

## 1. Configure the SSR engine

The adapter does not start or manage the JavaScript runtime. Configure your
frontend with SSR support and choose the appropriate mode:

- **Development:** run your Vite dev server (for example, `npm run dev`) with
  the Inertia Vite plugin. Use the dev server URL reachable from PHP.
- **Production:** build the client and SSR bundles and run the generated
  SSR server, for example `node path/to/ssr-bundle.js`. Use the actual bundle
  path produced by your build. A process manager can keep the server running.

Unlike the Laravel adapter, `inertia-psr` does not automatically detect the
Vite hot file or provide Artisan commands for starting and stopping SSR.
The application is responsible for supplying the correct gateway configuration.

## 2. Configure the HTTP gateway

Development example:

```php
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;

$gateway = new HttpGateway(
    enabled: true,
    devMode: true,
    url: 'http://localhost:5173',
);
```

In production:

```php
$gateway = new HttpGateway(
    enabled: true,
    devMode: false,
    url: 'http://127.0.0.1:13714',
);
```

Constructor options:

| Argument | Default | Description |
|---|---|---|
| `enabled` | `false` | Boolean or closure determining whether SSR is enabled. A closure is evaluated when dispatching. |
| `devMode` | `true` | Selects the Vite development endpoint instead of the production endpoint. |
| `url` | `http://127.0.0.1:13714` | Base URL of the SSR engine, without the render endpoint suffix. |
| `timeout` | `null` | Optional request timeout in seconds (fractional seconds are supported). |
| `throwOnError` | `false` | Throw SSR request and rendering errors instead of falling back to client-side rendering. |

The gateway sends the resolved page object as JSON in a POST request to
`/__inertia_ssr` in development or `/render` in production.
Environment variable names and configuration loading are application-specific.
Use URLs that are accessible from the PHP process, especially when using containers.

## 3. Register the SSR middleware

In addition to the regular Inertia middleware, register
`MaskuLabs\InertiaPsr\Ssr\Middleware` on your Inertia routes.
Pass the same gateway instance to both the SSR middleware and the optional
`gateway` constructor argument of `Inertia`.

The other constructor dependencies are the same services used in a normal
Inertia setup (see the [Slim](slim.md), [Symfony](symfony.md) and [Yii 3](yii3.md)
integration guides).

```php
use MaskuLabs\InertiaPsr\Inertia;
use MaskuLabs\InertiaPsr\Ssr\Middleware as SsrMiddleware;

$inertia = new Inertia(
    request: $request,
    psrResponseFactory: $psrResponseFactory,
    responseFactory: $responseFactory,
    session: $session,
    callableResolver: $callableResolver,
    flash: $flash,
    gateway: $gateway,
);

$ssrMiddleware = new SsrMiddleware($gateway);
```

For example, the request-side order of a PSR-15 middleware pipeline can be:

```text
Session middleware
    -> Inertia middleware
        -> SSR middleware
            -> Route handler
```

The regular Inertia middleware and controllers should use the same Inertia
service. Register services through your application's dependency injection
mechanism, and scope the Inertia service and the gateway to the current
request when using conditional SSR. In long-running workers, request-specific
conditions must not leak into subsequent requests.

The SSR middleware calls the route handler first. If it receives an Inertia
response for an ordinary browser visit, it resolves the page and dispatches it
to the gateway. Requests carrying the `X-Inertia` header and non-Inertia
responses are returned without an SSR dispatch.

## 4. Render the root HTML template

The [default root template](../src/resources/app.php) already supports SSR.
If you provide a custom root template, the adapter's stream factory exposes:

- `$page`: the resolved Inertia page object.
- `$ssrResponse`: a nullable `MaskuLabs\InertiaPsr\Ssr\Response` containing
  the rendered `head` and `body` HTML.

Include `$ssrResponse->head` in the document head and use
`$ssrResponse->body` for the application markup when an SSR response is
available. When `$ssrResponse` is null, use the normal client-side bootstrap:
embed the page data and render the empty application root.

Follow the default template for the complete structure, including the fallback
branch. Always include the application-specific frontend assets in either mode.
The frontend entry point is responsible for hydrating SSR markup or mounting
the application when SSR is not used.

## 5. Disable SSR conditionally

The built-in gateway supports changing SSR behavior for the current request
through the Inertia service:

```php
$inertia->disableSsr();
$inertia->disableSsr($isPreview);
$inertia->disableSsr(static fn(): bool => $isPreview);
```

These are alternative examples. A closure is evaluated when the gateway
attempts to dispatch the page. Calling `disableSsr()` again replaces the
previous condition. A false condition enables SSR even when the constructor
originally set `enabled: false`, matching the Laravel adapter's behavior.

The method requires a configured gateway implementing
`DisablesSsrInterface`. Without it, a `LogicException` is thrown.
Applications that do not use SSR can omit both the gateway argument and the
SSR middleware.

## 6. Customize SSR HTTP requests

Use the `timeout` constructor option to set a timeout for both rendering and
health checks. If it is null, the gateway retains its existing defaults:
no explicit render timeout and a one-second health check timeout.

Use the Inertia service to customize the cURL request after the gateway has
set its default options and before it sends the request:

```php
$inertia->configureSsrRequestUsing(static function (CurlHandle $handle): void {
    curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 2);
    curl_setopt($handle, CURLOPT_TIMEOUT, 5);
});
```

The callback receives a mutable `CurlHandle` for both render and health
requests. It can override options such as timeouts or headers. When replacing
headers, preserve any defaults needed for rendering (such as
`Content-Type: application/json`).

Calling `configureSsrRequestUsing()` or passing null removes the callback;
the constructor's timeout remains in effect. The method requires a gateway
implementing `ConfiguresSsrRequestsInterface`, otherwise it throws a
`LogicException`. Scope request-specific customization to the current
request, as with conditional SSR.

## 7. Health checks and error handling

The built-in gateway implements `HasHealthCheckInterface`.
In production, check whether the SSR server is reachable:

```php
if (!$gateway->isHealthy()) {
    // Report the unavailable SSR server through your monitoring system.
}
```

The health check sends a HEAD request to `/health` and expects HTTP 200.
It is independent of the current enabled state. The Vite development
server is not required to expose this health endpoint.

If SSR is disabled or the gateway returns null, the middleware leaves the
response unchanged so the normal client-side bootstrap can be used.
By default, the built-in gateway logs transport, HTTP rendering and invalid
SSR JSON errors to the PHP error log and returns null. This matches the
Laravel adapter's fallback to client-side rendering. An empty SSR response
also falls back to client-side rendering.

Pass `throwOnError: true` to the gateway constructor to preserve exceptions,
for example when testing SSR. Transport and HTTP rendering failures throw
`MaskuLabs\InertiaPsr\Ssr\Exception`. On HTTP rendering errors, the exception
contains a `RenderFailed` event with the component, error type, hint and
source location. Invalid SSR JSON can throw a `JsonException`.

Errors encoding the outgoing page and application exceptions outside SSR
transport or response decoding are not suppressed.

## 8. Use a custom gateway

To replace the HTTP transport, implement `Ssr\GatewayInterface`:

- `dispatch(array $page): ?Ssr\Response` returns the rendered head and
  body, or null to leave the page unrendered.
- Implement `Ssr\DisablesSsrInterface` if the gateway should support
  `InertiaInterface::disableSsr()`.
- Implement `Ssr\ConfiguresSsrRequestsInterface` if the gateway should support
  `InertiaInterface::configureSsrRequestUsing()`.
- Implement `Ssr\HasHealthCheckInterface` if the gateway exposes a health check.

Register the custom gateway in place of `HttpGateway`, using the same
middleware and Inertia constructor wiring described above.
