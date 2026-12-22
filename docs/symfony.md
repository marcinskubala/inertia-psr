# Symfony 8 integration

This example shows a practical way to integrate `inertia-psr` with **Symfony 8**.

It covers:

- registering the required services
- connecting Symfony session and flash handling to `inertia-psr`
- exposing the current PSR-7 request
- configuring the root HTML template
- returning an Inertia response from Symfony controllers
- outlining a practical approach for middleware integration

> This is a framework-integration example meant to show the overall wiring. In a real application, you may adapt naming, service configuration, and middleware registration to match your project conventions.

## 1. Install the required packages

Example installation:
```bash
composer require symfony/framework-bundle symfony/http-foundation symfony/psr-http-message-bridge nyholm/psr7 maskulabs/inertia-psr
```
You will typically also want:
```bash
composer require symfony/dependency-injection symfony/routing symfony/yaml
```
## 2. Project structure

A simple structure could look like this:
```text
project/
├── config/
│   ├── packages/
│   │   └── inertia_psr.yaml
│   └── services.yaml
├── public/
│   └── index.php
├── src/
│   ├── Controller/
│   │   ├── HomeController.php
│   │   └── ProfileController.php
│   ├── Http/
│   │   └── CurrentPsrRequestFactory.php
│   ├── Inertia/
│   │   ├── SymfonyFlashAdapter.php
│   │   └── SymfonySessionAdapter.php
│   └── Kernel.php
├── templates/
│   └── app.php
```
## 3. Create session and flash adapters

`inertia-psr` is framework-agnostic, so Symfony needs small adapters for session and flash handling.

### `src/Inertia/SymfonySessionAdapter.php`
```php
<?php

declare(strict_types=1);

namespace App\Inertia;

use MaskuLabs\InertiaPsr\Session\SessionInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class SymfonySessionAdapter implements SessionInterface
{
    public function __construct(
        private RequestStack $requestStack,
    ) {}

    public function set(string $key, mixed $value): void
    {
        $this->requestStack->getSession()->set($key, $value);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $session = $this->requestStack->getSession();
        $value = $session->get($key, $default);
        $session->remove($key);

        return $value;
    }
}
```
### `src/Inertia/SymfonyFlashAdapter.php`
```php
<?php

declare(strict_types=1);

namespace App\Inertia;

use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use Symfony\Component\HttpFoundation\RequestStack;

final class SymfonyFlashAdapter implements FlashInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $pulled = [];

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {}

    public function get(string $key): mixed
    {
        $flashBag = $this->requestStack->getSession()->getFlashBag();

        return $flashBag->peek($key)[0] ?? null;
    }

    public function pull(string $key): mixed
    {
        $flashBag = $this->requestStack->getSession()->getFlashBag();

        return $flashBag->get($key)[0] ?? null;
    }

    public function rememberPulled(string $key, array $data): void
    {
        $this->pulled[$key] = [
            ...($this->pulled[$key] ?? []),
            ...$data,
        ];
    }

    public function pullRemembered(string $key): array
    {
        $data = $this->pulled[$key] ?? [];
        unset($this->pulled[$key]);

        return $data;
    }

    public function set(string $key, mixed $value = true): void
    {
        $this->requestStack->getSession()->getFlashBag()->set($key, [$value]);
    }

    public function replace(string $key, mixed $value): void
    {
        $flashBag = $this->requestStack->getSession()->getFlashBag();

        if ($flashBag->has($key)) {
            $flashBag->set($key, [$value]);
        }
    }

    public function reflash(): void
    {
        $flashBag = $this->requestStack->getSession()->getFlashBag();

        foreach ($flashBag->peekAll() as $key => $messages) {
            $flashBag->set($key, $messages);
        }
    }

    public function reset(): void
    {
        $this->pulled = [];
    }
}
```
> This adapter stores each value as a single flash-bag entry, preserving associative arrays and other payload types. Implement `pull()` using a consuming read, unlike `get()` which uses `peek()`. The example assumes Symfony's standard `FlashBag`, whose remaining values are not given a new expiration by `set()`. If using a flash bag that tracks message lifetimes, implement `replace()` without renewing the message, so `forgetFlashed()` does not reflash other keys.

The `rememberPulled()` and `pullRemembered()` methods keep consumed page flash data in request-local adapter state. Use the same `FlashInterface` adapter instance for Inertia, middleware and the page/flash resolvers within a request so a version change can restore those values.

The core `Flash` service is stateless. The integration owns the lifetime of the flash adapter: use a fresh adapter for every request, or reset its request-local bookkeeping after the previous response has finished resolving and before the next request (for example, in a RoadRunner worker). The example adapter provides `reset()` for this purpose; it does not modify session flash data. This method is not part of `FlashInterface`. Concurrent requests must use distinct instances.

## 4. Expose the current PSR-7 request

`inertia-psr` expects `Psr\Http\Message\ServerRequestInterface`, while Symfony works primarily with HttpFoundation requests.

Create a small factory that converts the current Symfony request to PSR-7.

### `src/Http/CurrentPsrRequestFactory.php`
```php
<?php

declare(strict_types=1);

namespace App\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class CurrentPsrRequestFactory
{
    public function __construct(
        private RequestStack $requestStack,
    ) {}

    public function createRequest(): ServerRequestInterface
    {
        $symfonyRequest = $this->requestStack->getCurrentRequest();

        if ($symfonyRequest === null) {
            throw new \RuntimeException('No current request available.');
        }

        $psr17Factory = new Psr17Factory();
        $psrHttpFactory = new PsrHttpFactory(
            serverRequestFactory: $psr17Factory,
            streamFactory: $psr17Factory,
            uploadedFileFactory: $psr17Factory,
            responseFactory: $psr17Factory,
        );

        return $psrHttpFactory->createRequest($symfonyRequest);
    }
}
```
## 5. Register services

Add service configuration in `config/services.yaml`.
```yaml
services:
    App\Inertia\SymfonySessionAdapter: ~

    App\Inertia\SymfonyFlashAdapter: ~

    App\Http\CurrentPsrRequestFactory: ~

    MaskuLabs\InertiaPsr\Session\SessionInterface:
        alias: App\Inertia\SymfonySessionAdapter

    MaskuLabs\InertiaPsr\Flash\FlashInterface:
        alias: App\Inertia\SymfonyFlashAdapter

    MaskuLabs\InertiaPsr\Flash\Flash:
        arguments:
            $flash: '@MaskuLabs\InertiaPsr\Flash\FlashInterface'

    MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface:
        class: MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver

    MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolverInterface:
        class: MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver

    MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface:
        class: MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver
        arguments:
            $callableResolver: '@MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface'
            $valueResolver: '@MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolverInterface'

    MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface:
        class: MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver
        arguments:
            $flash: '@MaskuLabs\InertiaPsr\Flash\Flash'

    MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface:
        class: MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver
        arguments:
            $propsResolver: '@MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface'
            $flashResolver: '@MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface'

    MaskuLabs\InertiaPsr\Response\StreamFactoryInterface:
        class: MaskuLabs\InertiaPsr\Response\StreamFactory
        arguments:
            $psrStreamFactory: '@Nyholm\Psr7\Factory\Psr17Factory'

    MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface:
        class: MaskuLabs\InertiaPsr\Response\ResponseFactory
        arguments:
            $psrResponseFactory: '@Nyholm\Psr7\Factory\Psr17Factory'
            $streamFactory: '@MaskuLabs\InertiaPsr\Response\StreamFactoryInterface'
            $pageResolver: '@MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface'
            $flash: '@MaskuLabs\InertiaPsr\Flash\Flash'

    Psr\Http\Message\ServerRequestInterface:
        factory: ['@App\Http\CurrentPsrRequestFactory', 'createRequest']

    MaskuLabs\InertiaPsr\InertiaInterface:
        class: MaskuLabs\InertiaPsr\Inertia
        arguments:
            $request: '@Psr\Http\Message\ServerRequestInterface'
            $psrResponseFactory: '@Nyholm\Psr7\Factory\Psr17Factory'
            $responseFactory: '@MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface'
            $session: '@MaskuLabs\InertiaPsr\Session\SessionInterface'
            $callableResolver: '@MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface'
            $flash: '@MaskuLabs\InertiaPsr\Flash\Flash'
        calls:
            - setRootView: ['%kernel.project_dir%/templates/inertia/app.php']
            - version: ['dev']
```
> `version('dev')` is fine for local setup examples. In production, replace it with a real asset version or build hash.

When using `defer(..., rescue: true)`, rescued exceptions are written to the PHP error log by default. To use Symfony's exception reporting or logging instead, supply a `Closure(Throwable): void` as the optional `exceptionReporter` argument of `PropsResolver` through a custom service factory.

## 6. Create the root HTML template

Create `templates/inertia/app.php`:
```php
<?php

declare(strict_types=1);

/** @var array $page */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Symfony + Inertia</title>
    <!-- Include frontend assets here:
         use the built JavaScript file in production,
         or @vite/client + your app entry script during development. -->
</head>
<body>
    <script type="application/json" data-page="app">
        <?php echo json_encode($page, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG); ?>
    </script>

    <div id="app"></div>
</body>
</html>
```
This is the HTML shell returned for the initial browser visit. Your frontend app then boots from the embedded page payload and the mounted app element.

Keep `JSON_HEX_TAG` when embedding the page JSON in a custom HTML template so that prop values containing HTML markup cannot interfere with the script element.

## 7. Return an Inertia response from a controller

Create `src/Controller/HomeController.php`:
```php
<?php

declare(strict_types=1);

namespace App\Controller;

use MaskuLabs\InertiaPsr\InertiaInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HomeController
{
    public function __construct(
        private InertiaInterface $inertia,
    ) {}

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(): Response
    {
        $this->inertia->share('app.name', 'Symfony 8 Demo');

        $psrResponse = $this->inertia->render('Home', [
            'stats' => [
                'users' => 120,
                'sales' => 54,
            ],
            'notifications' => $this->inertia->defer(
                static fn(): array => [
                    ['id' => 1, 'title' => 'Welcome'],
                    ['id' => 2, 'title' => 'Your profile is complete'],
                ],
                'sidebar',
            ),
        ]);

        return $this->toSymfonyResponse($psrResponse);
    }

    private function toSymfonyResponse(PsrResponseInterface $response): Response
    {
        $factory = new HttpFoundationFactory();

        return $factory->createResponse($response);
    }
}
```
## 8. Example POST action with flash and redirect

Create `src/Controller/ProfileController.php`:
```php
<?php

declare(strict_types=1);

namespace App\Controller;

use MaskuLabs\InertiaPsr\InertiaInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ProfileController
{
    public function __construct(
        private InertiaInterface $inertia,
    ) {}

    #[Route('/profile', name: 'app_profile_update', methods: ['POST'])]
    public function update(): Response
    {
        $this->inertia->flash('success', 'Profile updated successfully.');

        $psrResponse = $this->inertia->back();

        return $this->toSymfonyResponse($psrResponse);
    }

    private function toSymfonyResponse(PsrResponseInterface $response): Response
    {
        $factory = new HttpFoundationFactory();

        return $factory->createResponse($response);
    }
}
```
## 9. Middleware integration in Symfony

`inertia-psr` provides PSR-15 middleware, while Symfony uses its own HttpKernel request lifecycle.

Because of that, integrating the package middleware in Symfony typically requires a small bridge layer that:

1. converts the current Symfony request to PSR-7
2. passes it through the package middleware
3. converts the resulting PSR response back to a Symfony response

In practice, this is usually implemented with one of these approaches:

- a kernel event subscriber
- a custom kernel decorator
- a dedicated integration layer for your application

Run `MaskuLabs\InertiaPsr\Middleware\EnsureGetOnRedirect` globally in your PSR-15 bridge, outside authentication, rate limiting, and other middleware that can return a redirect without invoking the main Inertia middleware. It has no session dependency.

For simpler projects, you can also use `InertiaInterface` directly in controllers and keep shared props or request-specific logic there.

## 10. Optional: custom Inertia middleware class

If you want global shared props similar to other Inertia integrations, extend the package middleware.

### `src/Http/Middleware/AppInertiaMiddleware.php`
```php
<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use MaskuLabs\InertiaPsr\Middleware\Middleware;
use Psr\Http\Message\ServerRequestInterface;

final class AppInertiaMiddleware extends Middleware
{
    public function share(ServerRequestInterface $request): array
    {
        return array_merge(parent::share($request), [
            'app.name' => 'Symfony 8 Demo',
        ]);
    }

    public function shareOnce(ServerRequestInterface $request): array
    {
        return [
            'auth.permissions' => static fn(): array => ['users.read', 'users.write'],
        ];
    }
}
```
You can wire this class in place of the base middleware if your integration layer executes the PSR middleware stack.

## Notes

- Symfony uses HttpFoundation natively, so PSR-7 bridging is the key integration point.
- `nyholm/psr7` together with `symfony/psr-http-message-bridge` makes request and response conversion straightforward.
- For simple projects, using `InertiaInterface` directly in controllers may be enough.
- For more advanced setups, wrap the package middleware into a Symfony listener, subscriber, or kernel bridge.
- Replace `version('dev')` with a real asset build hash in production.
- The root HTML template must include the frontend JavaScript required to boot your Inertia app.

## Summary

With Symfony 8, integrating `inertia-psr` usually means:

1. registering the package services
2. adapting Symfony session and flash handling
3. exposing the current PSR-7 request
4. configuring a root HTML template
5. converting PSR responses back to Symfony responses
6. optionally bridging the package middleware into Symfony's request lifecycle

That gives you a clean Inertia.js v3 integration while keeping the adapter PSR-first and the Symfony-specific wiring explicit and easy to adapt.
