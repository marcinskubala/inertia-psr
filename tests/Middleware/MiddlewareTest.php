<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Middleware;

use HttpSoft\Message\Response;
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\InertiaInterface;
use MaskuLabs\InertiaPsr\Middleware\Middleware;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Closure;
use stdClass;

final class MiddlewareTest extends TestCase
{
    public function test_share_returns_errors_as_always_prop(): void
    {
        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn(['email' => 'Required']);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->with($this->callback(static function (object $errors): bool {
                return (array) $errors === ['email' => 'Required'];
            }))
            ->willReturn($alwaysProp);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->share(new ServerRequest());

        $this->assertSame(['errors' => $alwaysProp], $result);
    }

    public function test_share_once_returns_empty_array_by_default(): void
    {
        $middleware = new Middleware(
            $this->createStub(InertiaInterface::class),
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
        );

        $this->assertSame([], $middleware->shareOnce(new ServerRequest()));
    }

    public function test_process_shares_default_props_and_adds_vary_header(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->with($this->isInstanceOf(stdClass::class))
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with($request)
            ->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame(Header::Inertia->value, $result->getHeaderLine('Vary'));
    }

    public function test_process_shares_once_props_using_share_once_for_closures(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();

        $closure = static fn(): string => 'value';

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $inertia
            ->expects($this->once())
            ->method('shareOnce')
            ->with('auth.user', $closure);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($response);

        $middleware = new class (
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
            $closure,
        ) extends Middleware {
            public function __construct(
                InertiaInterface $inertia,
                ResponseFactoryInterface $psrResponseFactory,
                FlashInterface $flash,
                SessionInterface $session,
                private readonly Closure $closure,
            ) {
                parent::__construct($inertia, $psrResponseFactory, $flash, $session);
            }

            public function shareOnce(ServerRequestInterface $request): array
            {
                return [
                    'auth.user' => $this->closure,
                ];
            }
        };

        $middleware->process($request, $handler);
    }

    public function test_process_shares_once_prop_instance_using_share(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();

        $onceProp = $this->createMock(OnceProp::class);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->exactly(2))
            ->method('share')
            ->withAnyParameters();

        $inertia
            ->expects($this->never())
            ->method('shareOnce');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($response);

        $middleware = new class (
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
            $onceProp,
        ) extends Middleware {
            public function __construct(
                InertiaInterface $inertia,
                ResponseFactoryInterface $psrResponseFactory,
                FlashInterface $flash,
                SessionInterface $session,
                private readonly OnceProp $onceProp,
            ) {
                parent::__construct($inertia, $psrResponseFactory, $flash, $session);
            }

            public function shareOnce(ServerRequestInterface $request): array
            {
                return [
                    'stats' => $this->onceProp,
                ];
            }
        };

        $middleware->process($request, $handler);
    }

    public function test_process_reflashes_inertia_flash_data_for_redirects(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response(statusCode: 302);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);
        $flash
            ->expects($this->once())
            ->method('set')
            ->with(SessionKey::FlashData->value, ['success' => 'Saved']);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $inertia
            ->expects($this->once())
            ->method('getFlashed')
            ->willReturn(['success' => 'Saved']);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $middleware->process($request, $handler);
    }

    public function test_process_returns_response_unchanged_for_non_inertia_request(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response(statusCode: 200);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $inertia
            ->expects($this->never())
            ->method('getVersion');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame(200, $result->getStatusCode());
    }

    public function test_process_returns_location_response_on_inertia_version_change(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'old-version');

        $handledResponse = new Response(statusCode: 200);
        $locationResponse = new Response(statusCode: 409);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);
        $flash
            ->expects($this->once())
            ->method('reflash');

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $inertia
            ->expects($this->once())
            ->method('getVersion')
            ->willReturn('new-version');

        $inertia
            ->expects($this->once())
            ->method('location')
            ->with('/users')
            ->willReturn($locationResponse);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($handledResponse);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame($locationResponse, $result);
    }

    public function test_process_returns_back_response_for_empty_inertia_response(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'v1');

        $handledResponse = new Response(statusCode: 200);
        $backResponse = new Response(statusCode: 302);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $inertia
            ->expects($this->once())
            ->method('getVersion')
            ->willReturn('v1');

        $inertia
            ->expects($this->once())
            ->method('back')
            ->willReturn($backResponse);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($handledResponse);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame($backResponse, $result);
    }

    public function test_process_changes_302_to_303_for_put_requests(): void
    {
        $request = new ServerRequest(method: 'PUT', uri: '/users/1')
            ->withHeader(Header::Inertia->value, 'true');

        $response = new Response(statusCode: 302);

        $inertia = $this->createMock(InertiaInterface::class);
        $alwaysProp = $this->createMock(AlwaysProp::class);

        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn([]);

        $inertia
            ->expects($this->once())
            ->method('always')
            ->willReturn($alwaysProp);

        $inertia
            ->expects($this->once())
            ->method('share')
            ->with(['errors' => $alwaysProp]);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->method('handle')
            ->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame(303, $result->getStatusCode());
    }

    public function test_on_version_change_reflashes_and_returns_location_response(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();
        $locationResponse = new Response(statusCode: 409);

        $inertia = $this->createMock(InertiaInterface::class);
        $flash = $this->createMock(FlashInterface::class);

        $flash
            ->expects($this->once())
            ->method('reflash');

        $inertia
            ->expects($this->once())
            ->method('location')
            ->with('/dashboard')
            ->willReturn($locationResponse);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $this->assertSame($locationResponse, $middleware->onVersionChange($request, $response));
    }

    public function test_on_empty_response_returns_inertia_back_response(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();
        $backResponse = new Response(statusCode: 302);

        $inertia = $this->createMock(InertiaInterface::class);
        $inertia
            ->expects($this->once())
            ->method('back')
            ->willReturn($backResponse);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
        );

        $this->assertSame($backResponse, $middleware->onEmptyResponse($request, $response));
    }

    public function test_resolve_validation_errors_returns_object(): void
    {
        $flash = $this->createMock(FlashInterface::class);
        $flash
            ->expects($this->once())
            ->method('get')
            ->with('errors')
            ->willReturn(['email' => 'Required']);

        $middleware = new Middleware(
            $this->createStub(InertiaInterface::class),
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->resolveValidationErrors(new ServerRequest());

        $this->assertIsObject($result);
        $this->assertSame(['email' => 'Required'], (array) $result);
    }
}
