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
use MaskuLabs\InertiaPsr\Response\ResponseInterface as InertiaResponseInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Session\PreviousLocationInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Closure;
use LogicException;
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

    #[DataProvider('varyHeaderCases')]
    public function test_process_shares_default_props_and_adds_vary_header(string|array|null $vary, string $expected): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();
        if ($vary !== null) {
            $response = $response->withHeader('Vary', $vary);
        }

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

        $this->assertSame($expected, $result->getHeaderLine('Vary'));
    }

    public static function varyHeaderCases(): iterable
    {
        yield 'no header' => [null, 'X-Inertia'];
        yield 'existing header' => ['Accept-Language', 'Accept-Language, X-Inertia'];
        yield 'already present' => ['X-Inertia', 'X-Inertia'];
        yield 'multiple headers' => [['Accept-Encoding', 'Accept-Language'], 'Accept-Encoding, Accept-Language, X-Inertia'];
        yield 'duplicates and empty tokens' => ['Accept-Encoding, X-Inertia, , Accept-Encoding', 'Accept-Encoding, X-Inertia'];
        yield 'empty header' => ['', 'X-Inertia'];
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

    #[DataProvider('locationResponseCases')]
    public function test_process_reflashes_only_inertia_location_responses(int $status, string $header, bool $preserve): void
    {
        $request = new ServerRequest(method: 'POST', uri: '/users')
            ->withHeader(Header::Inertia->value, 'true');
        $response = new Response(statusCode: $status)->withHeader($header, '/dashboard');

        $inertia = $this->createMock(InertiaInterface::class);
        $inertia->expects($this->exactly($preserve ? 1 : 0))
            ->method('getFlashed')->willReturn(['success' => 'Saved']);
        $flash = $this->createMock(FlashInterface::class);
        $flash->expects($this->exactly($preserve ? 1 : 0))
            ->method('set')->with(SessionKey::FlashData->value, ['success' => 'Saved']);

        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);
        $middleware = new Middleware($inertia, new ResponseFactory(), $flash, $this->createStub(SessionInterface::class));

        $this->assertSame($status, $middleware->process($request, $handler)->getStatusCode());
    }

    public static function locationResponseCases(): array
    {
        return [
            'location response' => [409, Header::Location->value, true],
            'ordinary conflict' => [409, 'Location', false],
            'fragment redirect header alone' => [409, Header::Redirect->value, false],
            'other status' => [204, Header::Location->value, false],
        ];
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

    #[DataProvider('pageResolutionCases')]
    public function test_process_resolves_only_final_inertia_pages(
        bool $inertiaRequest,
        int $status,
        bool $location,
        bool $resolve,
    ): void {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        if ($inertiaRequest) {
            $request = $request->withHeader(Header::Inertia->value, 'true');
        }

        $response = $this->createMock(InertiaResponseInterface::class);
        $response->method('withHeader')->willReturnSelf();
        $response->method('getStatusCode')->willReturn($status);
        $response->method('hasHeader')->willReturnMap([
            [Header::Location->value, $location],
        ]);
        $response->method('getHeaderLine')->willReturn('');
        $response->expects($this->never())->method('getBody');
        $response->expects($resolve ? $this->once() : $this->never())
            ->method('getPageData')
            ->willReturn([]);

        $inertia = $this->createStub(InertiaInterface::class);
        $inertia->method('getVersion')->willReturn('');
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
        );

        $this->assertSame($response, $middleware->process($request, $handler));
    }

    public static function pageResolutionCases(): iterable
    {
        yield 'initial HTML page' => [false, 200, false, true];
        yield 'Inertia error page' => [true, 422, false, true];
        yield 'HTML redirect' => [false, 302, false, false];
        yield 'Inertia redirect' => [true, 302, false, false];
        yield 'Inertia location response' => [true, 409, true, false];
    }

    #[DataProvider('previousLocationCases')]
    public function test_process_stores_previous_location_for_eligible_visits(
        bool $enabled,
        string $method,
        array $headers,
        ?string $component,
        bool $expected,
    ): void {
        $request = new ServerRequest(method: $method, uri: 'https://example.com/users?page=2');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = $this->createStub(InertiaResponseInterface::class);
        $response->method('withHeader')->willReturnSelf();
        $response->method('getStatusCode')->willReturn(200);
        $body = $this->createStub(StreamInterface::class);
        $body->method('getSize')->willReturn(1);
        $response->method('getBody')->willReturn($body);
        $response->method('getPage')->willReturn(new Page(
            component: $component ?? 'Users',
            shared: [],
            props: [],
            url: '/users?page=2',
            version: '',
            clearHistory: false,
            encryptHistory: false,
        ));

        $session = $this->createMock(PreviousLocationInterface::class);
        if ($expected) {
            $session->expects($this->once())->method('storePreviousLocation')->with($request);
        } else {
            $session->expects($this->never())->method('storePreviousLocation');
        }

        $inertia = $this->createStub(InertiaInterface::class);
        $inertia->method('getVersion')->willReturn('');
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);
        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $session,
            storePreviousUrl: $enabled,
        );

        $this->assertSame($response, $middleware->process($request, $handler));
    }

    public static function previousLocationCases(): iterable
    {
        $headers = [Header::Inertia->value => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        yield 'navigation' => [true, 'GET', $headers, null, true];
        yield 'disabled' => [false, 'GET', $headers, null, false];
        yield 'ordinary visit' => [true, 'GET', [], null, false];
        yield 'not AJAX' => [true, 'GET', [Header::Inertia->value => 'true'], null, false];
        yield 'post' => [true, 'POST', $headers, null, false];
        yield 'prefetch' => [true, 'GET', $headers + ['Purpose' => 'prefetch'], null, false];
        yield 'same component' => [true, 'GET', $headers + [Header::PartialComponent->value => 'Users'], 'Users', false];
        yield 'different component' => [true, 'GET', $headers + [Header::PartialComponent->value => 'Users'], 'Dashboard', true];
    }

    public function test_storing_previous_urls_requires_a_compatible_session(): void
    {
        $this->expectException(LogicException::class);

        new Middleware(
            $this->createStub(InertiaInterface::class),
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
            storePreviousUrl: true,
        );
    }

    #[DataProvider('versionChangeResponseCases')]
    public function test_process_returns_location_response_on_inertia_version_change(bool $redirect): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'old-version');

        if ($redirect) {
            $handledResponse = new Response(statusCode: 302)->withHeader('Location', '/users#row-1');
        } else {
            $handledResponse = $this->createMock(InertiaResponseInterface::class);
            $handledResponse->method('withHeader')->willReturnSelf();
            $handledResponse->method('getStatusCode')->willReturn(200);
            $handledResponse->expects($this->never())->method('getPageData');
            $handledResponse->expects($this->never())->method('getBody');
        }
        $locationResponse = new Response(statusCode: 409)->withHeader(Header::Location->value, '/users');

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
            ->expects($this->exactly(2))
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

        $this->assertSame(409, $result->getStatusCode());
        $this->assertSame('/users', $result->getHeaderLine(Header::Location->value));
        $this->assertSame('new-version', $result->getHeaderLine(Header::Version->value));
        $this->assertSame('', (string) $result->getBody());
        $this->assertFalse($result->hasHeader(Header::Redirect->value));
        $this->assertFalse($locationResponse->hasHeader(Header::Version->value));
    }

    public static function versionChangeResponseCases(): array
    {
        return [
            'page response' => [false],
            'redirect with fragment' => [true],
        ];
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
        $flash->expects($this->once())->method('set')
            ->with(SessionKey::FlashData->value, ['success' => 'Saved']);
        $inertia->expects($this->once())->method('getFlashed')
            ->willReturn(['success' => 'Saved']);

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

    #[DataProvider('nonEmptyBodyCases')]
    public function test_process_does_not_redirect_when_body_is_non_empty_or_its_size_is_unknown(?int $size): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/download')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'v1');

        $body = $this->createMock(StreamInterface::class);
        $body->expects($this->once())->method('getSize')->willReturn($size);
        $body->expects($this->never())->method('getContents');
        $body->expects($this->never())->method('read');

        $response = new Response(statusCode: 200)->withBody($body);
        $inertia = $this->createMock(InertiaInterface::class);
        $inertia->method('getVersion')->willReturn('v1');
        $inertia->expects($this->never())->method('back');
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame(200, $result->getStatusCode());
        $this->assertSame($body, $result->getBody());
    }

    public static function nonEmptyBodyCases(): iterable
    {
        yield 'unknown stream size' => [null];
        yield 'one-byte body' => [1];
        yield 'known file size' => [1024];
    }

    public function test_process_preserves_zero_as_response_content(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/count')
            ->withHeader(Header::Inertia->value, 'true');

        $response = new Response(statusCode: 200);
        $response->getBody()->write('0');

        $inertia = $this->createMock(InertiaInterface::class);
        $inertia->method('getVersion')->willReturn('');
        $inertia->expects($this->never())->method('back');
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $this->createStub(FlashInterface::class),
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame(200, $result->getStatusCode());
        $this->assertSame('0', (string) $result->getBody());
    }

    #[DataProvider('redirectMethodCases')]
    public function test_process_adjusts_redirect_status_based_on_request_method(
        string $method,
        int $expectedStatus,
        bool $inertiaRequest = true,
    ): void {
        $request = new ServerRequest(method: $method, uri: '/users/1');
        if ($inertiaRequest) {
            $request = $request->withHeader(Header::Inertia->value, 'true');
        }

        $response = new Response(statusCode: 302)->withHeader('Location', '/users');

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

        $this->assertSame($expectedStatus, $result->getStatusCode());
        $this->assertSame('/users', $result->getHeaderLine('Location'));
    }

    public static function redirectMethodCases(): iterable
    {
        yield 'PUT' => ['PUT', 303];
        yield 'PATCH' => ['PATCH', 303];
        yield 'DELETE' => ['DELETE', 303];
        yield 'QUERY' => ['QUERY', 303];
        yield 'GET' => ['GET', 302];
        yield 'HEAD' => ['HEAD', 302];
        yield 'POST' => ['POST', 302];
        yield 'non-Inertia QUERY' => ['QUERY', 302, false];
    }

    #[DataProvider('fragmentRedirectCases')]
    public function test_process_handles_fragment_redirects(
        string $method,
        int $status,
        string $location,
        bool $inertiaRequest,
        ?string $prefetchHeader,
        int $expectedStatus,
    ): void {
        $request = new ServerRequest(method: $method, uri: '/users');
        if ($inertiaRequest) {
            $request = $request->withHeader(Header::Inertia->value, 'true');
        }
        if ($prefetchHeader !== null) {
            $request = $request->withHeader($prefetchHeader, 'prefetch');
        }

        $response = new Response(statusCode: $status)->withHeader('Location', $location);

        $inertia = $this->createStub(InertiaInterface::class);
        $inertia->method('getFlashed')->willReturn(['success' => 'Saved']);
        $inertia->method('getVersion')->willReturn('');
        $flash = $this->createMock(FlashInterface::class);
        $flash->expects($this->once())
            ->method('set')
            ->with(SessionKey::FlashData->value, ['success' => 'Saved']);

        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $middleware = new Middleware(
            $inertia,
            new ResponseFactory(),
            $flash,
            $this->createStub(SessionInterface::class),
        );

        $result = $middleware->process($request, $handler);

        $this->assertSame($expectedStatus, $result->getStatusCode());

        if ($expectedStatus === 409) {
            $this->assertSame($location, $result->getHeaderLine(Header::Redirect->value));
            $this->assertFalse($result->hasHeader('Location'));
            $this->assertFalse($result->hasHeader(Header::Location->value));
            $this->assertSame('', (string) $result->getBody());
        } else {
            $this->assertSame($location, $result->getHeaderLine('Location'));
            $this->assertFalse($result->hasHeader(Header::Redirect->value));
        }
    }

    public static function fragmentRedirectCases(): array
    {
        return [
            'POST redirect with fragment' => ['POST', 302, '/users#row-1', true, null, 409],
            'PUT redirect with fragment' => ['PUT', 302, '/users?sort=name#row-1', true, null, 409],
            '303 redirect with fragment' => ['POST', 303, '/users#row-1', true, null, 409],
            'GET redirect with fragment' => ['GET', 307, '/users#row-1', true, null, 409],
            'redirect without fragment' => ['PUT', 302, '/users', true, null, 303],
            'encoded hash in URL' => ['GET', 302, '/users?query=%23test', true, null, 302],
            'non-Inertia redirect' => ['GET', 302, '/users#row-1', false, null, 302],
            'Purpose prefetch' => ['GET', 302, '/users#row-1', true, 'Purpose', 302],
            'Sec-Purpose prefetch' => ['GET', 302, '/users#row-1', true, 'Sec-Purpose', 302],
            'X-Moz prefetch' => ['GET', 302, '/users#row-1', true, 'X-Moz', 302],
        ];
    }

    public function test_on_version_change_reflashes_and_returns_location_response(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = new Response();
        $locationResponse = new Response(statusCode: 409)->withHeader(Header::Location->value, '/dashboard');

        $inertia = $this->createMock(InertiaInterface::class);
        $flash = $this->createMock(FlashInterface::class);

        $flash
            ->expects($this->once())
            ->method('reflash');
        $inertia->expects($this->once())->method('reflashPulled');

        $inertia
            ->expects($this->once())
            ->method('getVersion')
            ->willReturn('new-version');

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

        $result = $middleware->onVersionChange($request, $response);

        $this->assertSame(409, $result->getStatusCode());
        $this->assertSame('/dashboard', $result->getHeaderLine(Header::Location->value));
        $this->assertSame('new-version', $result->getHeaderLine(Header::Version->value));
        $this->assertFalse($locationResponse->hasHeader(Header::Version->value));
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
