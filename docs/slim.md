# Slim 4 + PHP-DI integration

This example shows a practical way to integrate `inertia-psr` with **Slim 4** using **PHP-DI**.

It covers:

- bootstrapping Slim with PHP-DI
- registering the required `inertia-psr` services
- providing simple session and flash adapters
- adding the Inertia middleware
- configuring the root HTML template
- returning an Inertia response from a Slim action

> This is a minimal but realistic example. In a production application, you will usually replace the sample session / flash adapters with your existing infrastructure.

## 1. Install the required packages

Example installation:
```bash
composer require slim/slim slim/psr7 php-di/php-di php-di/slim-bridge maskulabs/inertia-psr
```
## 2. Project structure

A simple structure could look like this:
```text
project/
├── config/
│   └── container.php
├── public/
│   └── index.php
├── routes/
│   └── web.php
├── src/
│   ├── Http/
│   │   └── HomeAction.php
│   └── Infrastructure/
│       ├── Flash/
│       │   └── NativeFlash.php
│       └── Session/
│           └── NativeSession.php
├── templates/
│   └── app.php
```
## 3. Create session and flash adapters

`inertia-psr` is framework-agnostic, so you need to connect it to your session layer.

### `src/Infrastructure/Session/NativeSession.php`
```php
<?php

declare(strict_types=1);

namespace App\Infrastructure\Session;

use MaskuLabs\InertiaPsr\Session\SessionInterface;

final class NativeSession implements SessionInterface
{
    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);

        return $value;
    }
}
```
### `src/Infrastructure/Flash/NativeFlash.php`
```php
<?php

declare(strict_types=1);

namespace App\Infrastructure\Flash;

use MaskuLabs\InertiaPsr\Flash\FlashInterface;

final class NativeFlash implements FlashInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $pulled = [];

    public function get(string $key): mixed
    {
        return $_SESSION['_flash'][$key] ?? null;
    }

    public function pull(string $key): mixed
    {
        $value = $this->get($key);
        unset($_SESSION['_flash'][$key]);

        return $value;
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
        $_SESSION['_flash'][$key] = $value;
    }

    public function replace(string $key, mixed $value): void
    {
        if (array_key_exists($key, $_SESSION['_flash'] ?? [])) {
            $_SESSION['_flash'][$key] = $value;
        }
    }

    public function reflash(): void
    {
        $_SESSION['_flash'] = $_SESSION['_flash'] ?? [];
    }

    public function reset(): void
    {
        $this->pulled = [];
    }
}
```
> These examples intentionally use `$_SESSION` directly to keep the integration easy to understand.

## 4. Register services in PHP-DI

Create your container definitions in `config/container.php`.
```php
<?php

declare(strict_types=1);

use App\Infrastructure\Flash\NativeFlash;
use App\Infrastructure\Session\NativeSession;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Inertia;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Middleware\Middleware as InertiaMiddleware;
use MaskuLabs\InertiaPsr\Response\ResponseFactory;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactory;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolverInterface;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface as PsrStreamFactoryInterface;

return [
    SessionInterface::class => \DI\autowire(NativeSession::class),

    FlashInterface::class => \DI\autowire(NativeFlash::class),

    Flash::class => static function (ContainerInterface $container): Flash {
        return new Flash(
            $container->get(FlashInterface::class),
        );
    },

    CallableResolverInterface::class => \DI\create(CallableResolver::class),

    CustomPropResolverInterface::class => \DI\create(CustomPropResolver::class),

    PropsResolverInterface::class => static function (ContainerInterface $container): PropsResolverInterface {
        return new PropsResolver(
            $container->get(CallableResolverInterface::class),
            $container->get(CustomPropResolverInterface::class),
        );
    },

    FlashResolverInterface::class => static function (ContainerInterface $container): FlashResolverInterface {
        return new FlashResolver(
            $container->get(Flash::class),
        );
    },

    PageResolverInterface::class => static function (ContainerInterface $container): PageResolverInterface {
        return new PageResolver(
            $container->get(PropsResolverInterface::class),
            $container->get(FlashResolverInterface::class),
        );
    },

    StreamFactoryInterface::class => static function (ContainerInterface $container): StreamFactoryInterface {
        return new StreamFactory(
            $container->get(PsrStreamFactoryInterface::class),
        );
    },

    ResponseFactoryInterface::class => static function (ContainerInterface $container): ResponseFactoryInterface {
        return new ResponseFactory(
            $container->get(PsrResponseFactoryInterface::class),
            $container->get(StreamFactoryInterface::class),
            $container->get(PageResolverInterface::class),
            $container->get(Flash::class),
        );
    },

    InertiaInterface::class => static function (ContainerInterface $container): Inertia {
        $inertia = new Inertia(
            request: $container->get(ServerRequestInterface::class),
            psrResponseFactory: $container->get(PsrResponseFactoryInterface::class),
            responseFactory: $container->get(ResponseFactoryInterface::class),
            session: $container->get(SessionInterface::class),
            callableResolver: $container->get(CallableResolverInterface::class),
            flash: $container->get(Flash::class),
        );

        $inertia->setRootView(__DIR__ . '/../templates/app.php');
        $inertia->version(static fn(): string => 'dev');

        return $inertia;
    },

    InertiaInterface::class => static function (ContainerInterface $container): InertiaInterface {
        return $container->get(Inertia::class);
    },

    InertiaMiddleware::class => static function (ContainerInterface $container): InertiaMiddleware {
        return new InertiaMiddleware(
            inertia: $container->get(InertiaInterface::class),
            psrResponseFactory: $container->get(PsrResponseFactoryInterface::class),
            flash: $container->get(FlashInterface::class),
            session: $container->get(SessionInterface::class),
        );
    },
];
```
> `version('dev')` is fine for local setup examples. In production, replace it with a real asset version or build hash.

To report exceptions rescued by deferred props through your application's error reporting, configure the optional `exceptionReporter` argument of `PropsResolver` (a `Closure(Throwable): void`). By default, rescued exceptions are written to the PHP error log. For example, if you have a PSR-3 logger registered in your container, pass:

```php
exceptionReporter: static function (\Throwable $exception) use ($container): void {
    $container->get(\Psr\Log\LoggerInterface::class)->error(
        $exception->getMessage(),
        ['exception' => $exception],
    );
},
```

This is only needed to customize exception reporting; `defer(..., rescue: true)` works without additional configuration.

## 5. Bootstrap Slim with PHP-DI

Create `public/index.php`:
```php
<?php

declare(strict_types=1);

use DI\Bridge\Slim\Bridge;
use DI\ContainerBuilder;
use MaskuLabs\InertiaPsr\Middleware\EnsureGetOnRedirect;
use MaskuLabs\InertiaPsr\Middleware\Middleware as InertiaMiddleware;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

session_start();

$containerBuilder = new ContainerBuilder();
$containerBuilder->addDefinitions(__DIR__ . '/../config/container.php');

$container = $containerBuilder->build();

AppFactory::setContainer($container);
$app = Bridge::create($container);

$app->addBodyParsingMiddleware();
$app->add(InertiaMiddleware::class);
$app->add(EnsureGetOnRedirect::class);

(require __DIR__ . '/../routes/web.php')($app);

$app->run();
```
Register `EnsureGetOnRedirect` globally, outside middleware that may short-circuit the request with a redirect (such as authentication or rate limiting). Slim executes middleware in reverse registration order. This middleware does not require session access.

Custom flash adapters must implement `FlashInterface::pull()` to retrieve and immediately remove a message, so flash data is consumed when an Inertia page is resolved. They must also implement `replace()` to update an existing message without extending its lifetime. This is used by `Inertia::forgetFlashed()`.

The `rememberPulled()` and `pullRemembered()` methods keep consumed page flash data in request-local adapter state so it can be restored if the page is discarded.

Use the same `FlashInterface` adapter instance for Inertia, middleware and the page/flash resolvers within a request.

The core `Flash` service is stateless. The integration owns the lifetime of the flash adapter: use a fresh adapter for every request, or reset its request-local bookkeeping after the previous response has finished resolving and before the next request (for example, in a RoadRunner worker). The example adapter provides `reset()` for this purpose; it does not modify session flash data. This method is not part of `FlashInterface`. Concurrent requests must use distinct instances.

## 6. Create the root Inertia template

Create `templates/app.php`:
```php
<?php

declare(strict_types=1);

/** @var array $page */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Slim + Inertia</title>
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
This template is returned for the initial full-page visit. Your frontend app then boots from the embedded page payload and the mounted app element.

Keep `JSON_HEX_TAG` when embedding the page JSON in a custom HTML template so that prop values containing HTML markup cannot interfere with the script element.

## 7. Add a Slim action

Create `src/Http/HomeAction.php`:
```php
<?php

declare(strict_types=1);

namespace App\Http;

use MaskuLabs\InertiaPsr\InertiaInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class HomeAction
{
    public function __construct(
        private InertiaInterface $inertia,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $this->inertia->share('app.name', 'Slim + PHP-DI Demo');

        return $this->inertia->render('Home', [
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
    }
}
```
## 8. Register routes

Create `routes/web.php`:
```php
<?php

declare(strict_types=1);

use App\Http\HomeAction;
use Slim\App;

return static function (App $app): void {
    $app->get('/', HomeAction::class);
};
```
## 9. Notes

- `inertia-psr` handles the server-side Inertia protocol, but you still need a frontend application and asset setup.
- The root template must include the frontend JavaScript required to boot your Inertia app.
- Using `$_SESSION` directly is fine for a minimal example, but most real applications will wrap session and flash handling behind existing infrastructure.
- In production, replace `version('dev')` with a real asset build hash or version string.

## Summary

With Slim 4 and PHP-DI, integrating `inertia-psr` usually means:

1. wiring the package services into the container
2. connecting session and flash handling
3. registering the package middleware
4. configuring a root HTML template
5. returning Inertia responses from Slim actions

That gives you a clean, PSR-first Inertia.js v3 integration while keeping the framework-specific wiring explicit and easy to adapt.
