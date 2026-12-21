<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests;

use Closure;
use CurlHandle;
use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use InvalidArgumentException;
use LogicException;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Inertia;
use MaskuLabs\InertiaPsr\Middleware\Middleware;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\LiveProp;
use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Response\ResponseFactory as InertiaResponseFactory;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Session\PreviousLocationInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use MaskuLabs\InertiaPsr\Ssr\Middleware as SsrMiddleware;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use MaskuLabs\InertiaPsr\Tests\Flash\ArrayFlash;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Arrays\ArrayableTrait;

use const PHP_INT_MAX;

enum TestUnitEnum
{
    case Dashboard;
}

enum TestBackedEnum: string
{
    case Users = 'Users/Index';
}

final class InertiaTest extends TestCase
{
    public function test_share_sets_and_returns_shared_data(): void
    {
        $inertia = $this->createInertia();

        $result = $inertia->share('auth.user', 'Jonathan');

        $this->assertSame($inertia, $result);
        $this->assertSame('Jonathan', $inertia->getShared('auth.user'));
        $this->assertSame(
            [
                'auth' => [
                    'user' => 'Jonathan',
                ],
            ],
            $inertia->getShared(),
        );
    }

    public function test_share_merges_arrayable_data(): void
    {
        $inertia = $this->createInertia();

        $arrayable = new class implements ArrayableInterface {
            use ArrayableTrait;

            /**
             * @return array<string, mixed>
             */
            public function toArray(array $fields = [], array $expand = [], bool $recursive = true): array
            {
                return [
                    'auth' => [
                        'user' => 'Jonathan',
                    ],
                    'locale' => 'pl',
                ];
            }
        };

        $inertia->share($arrayable);

        $this->assertSame(
            [
                'auth' => [
                    'user' => 'Jonathan',
                ],
                'locale' => 'pl',
            ],
            $inertia->getShared(),
        );
    }

    public function test_flush_shared_clears_shared_data(): void
    {
        $inertia = $this->createInertia();

        $inertia->share('auth.user', 'Jonathan');

        $result = $inertia->flushShared();

        $this->assertSame($inertia, $result);
        $this->assertSame([], $inertia->getShared());
    }

    public function test_version_returns_string_value(): void
    {
        $inertia = $this->createInertia();

        $result = $inertia->version('v1');

        $this->assertSame($inertia, $result);
        $this->assertSame('v1', $inertia->getVersion());
    }

    public function test_version_resolves_closure(): void
    {
        $inertia = $this->createInertia();

        $inertia->version(static fn(): string => 'v2');

        $this->assertSame('v2', $inertia->getVersion());
    }

    public function test_clear_history_sets_session_flag(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->once())
            ->method('set')
            ->with(SessionKey::ClearHistory->value, true);

        $inertia = $this->createInertia(session: $session);

        $this->assertSame($inertia, $inertia->clearHistory());
    }

    public function test_preserve_fragment_sets_session_flag(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->once())
            ->method('set')
            ->with(SessionKey::PreserveFragment->value, true);

        $inertia = $this->createInertia(session: $session);

        $this->assertSame($inertia, $inertia->preserveFragment());
    }

    public function test_render_creates_response_with_expected_page_data(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $response = $this->createMock(ResponseInterface::class);

        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->exactly(2))
            ->method('pull')
            ->willReturnMap([
                [SessionKey::ClearHistory->value, false, true],
                [SessionKey::PreserveFragment->value, false, false],
            ]);

        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $request,
                $this->callback(function (Page $page): bool {
                    $this->assertSame('Dashboard', $page->component);
                    $this->assertSame(
                        [
                            'auth' => [
                                'user' => 'Jonathan',
                            ],
                        ],
                        $page->shared,
                    );
                    $this->assertSame(
                        [
                            'name' => 'Jonathan',
                        ],
                        $page->props,
                    );
                    $this->assertSame('/dashboard', $page->url);
                    $this->assertSame('v1', $page->version);
                    $this->assertTrue($page->clearHistory);
                    $this->assertFalse($page->encryptHistory);
                    $this->assertFalse($page->preserveFragment);
                    $this->assertFalse($page->preserveBigIntegers);

                    return true;
                }),
                realpath(__DIR__ . '/../src/resources/app.php'),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(
            request: $request,
            responseFactory: $responseFactory,
            session: $session,
        );

        $inertia
            ->share('auth.user', 'Jonathan')
            ->version('v1');

        $this->assertSame($response, $inertia->render('Dashboard', ['name' => 'Jonathan']));
    }

    public function test_render_passes_global_big_integer_setting_to_page(): void
    {
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $this->anything(),
                $this->callback(static fn(Page $page): bool => $page->preserveBigIntegers),
                $this->anything(),
            )
            ->willReturn($this->createStub(ResponseInterface::class));

        $inertia = $this->createInertia(
            responseFactory: $responseFactory,
            preserveBigIntegers: true,
        );

        $inertia->render('Dashboard');
    }

    public function test_render_consumes_preserve_fragment_flag_once(): void
    {
        $session = new class implements SessionInterface {
            private array $data = [];

            public function set(string $key, mixed $value): void
            {
                $this->data[$key] = $value;
            }

            public function pull(string $key, mixed $default = null): mixed
            {
                $value = $this->data[$key] ?? $default;
                unset($this->data[$key]);
                return $value;
            }
        };

        $pages = [];
        $response = $this->createStub(ResponseInterface::class);
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->exactly(2))
            ->method('createResponse')
            ->willReturnCallback(static function (
                ServerRequestInterface $request,
                Page $page,
                string $rootView,
            ) use (&$pages, $response): ResponseInterface {
                $pages[] = $page;
                return $response;
            });

        $inertia = $this->createInertia(responseFactory: $responseFactory, session: $session);
        $inertia->preserveFragment();
        $inertia->render('Dashboard');
        $inertia->render('Dashboard');

        $this->assertTrue($pages[0]->preserveFragment);
        $this->assertTrue($pages[0]->withProps(['name' => 'Jonathan'])->preserveFragment);
        $this->assertFalse($pages[1]->preserveFragment);
    }

    public function test_render_uses_custom_url_resolver(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/ignored');
        $response = $this->createMock(ResponseInterface::class);

        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->exactly(2))
            ->method('pull')
            ->willReturnMap([
                [SessionKey::ClearHistory->value, false, false],
                [SessionKey::PreserveFragment->value, false, false],
            ]);

        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $request,
                $this->callback(function (Page $page): bool {
                    $this->assertSame('/resolved-url', $page->url);
                    return true;
                }),
                $this->anything(),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(
            request: $request,
            responseFactory: $responseFactory,
            session: $session,
        );

        $inertia->resolveUrlUsing(static fn(): string => '/resolved-url');

        $this->assertSame($response, $inertia->render('Dashboard'));
    }

    public function test_overridden_request_is_used_by_request_dependent_operations(): void
    {
        $firstRequest = new ServerRequest(
            method: 'GET',
            uri: 'https://first.example.com/first',
            headers: ['Referer' => 'https://first.example.com/previous'],
        );
        $secondRequest = new ServerRequest(
            method: 'GET',
            uri: 'https://second.example.com/second?page=2',
            headers: [
                Header::Inertia->value => 'true',
                'Referer' => 'https://second.example.com/previous',
            ],
        );

        $calls = [];
        $response = $this->createStub(ResponseInterface::class);
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory->expects($this->exactly(3))
            ->method('createResponse')
            ->willReturnCallback(static function (
                ServerRequestInterface $request,
                Page $page,
            ) use (&$calls, $response): ResponseInterface {
                $calls[] = [$request, $page->url];
                return $response;
            });

        $broadcastResolver = $this->createMock(BroadcastPropsResolverInterface::class);
        $broadcastResolver->expects($this->once())
            ->method('resolveBroadcastProps')
            ->with($secondRequest, ['status' => 'paid'])
            ->willReturn(['status' => 'resolved']);

        $inertia = new class (
            request: $firstRequest,
            psrResponseFactory: new PsrResponseFactory(),
            responseFactory: $responseFactory,
            session: $this->createStub(SessionInterface::class),
            callableResolver: new CallableResolver(),
            flash: new Flash($this->createStub(FlashInterface::class)),
            broadcastPropsResolver: $broadcastResolver,
        ) extends Inertia {
            public ServerRequestInterface $currentRequest;

            #[Override]
            protected function getRequest(): ServerRequestInterface
            {
                return $this->currentRequest;
            }
        };

        $inertia->currentRequest = $firstRequest;
        $inertia->render('Example');
        $this->assertSame(302, $inertia->location('/next')->getStatusCode());
        $this->assertSame('https://first.example.com/previous', $inertia->back()->getHeaderLine('Location'));

        $inertia->currentRequest = $secondRequest;
        $inertia->render('Example');
        $location = $inertia->location('/next');
        $this->assertSame(409, $location->getStatusCode());
        $this->assertSame('/next', $location->getHeaderLine(Header::Location->value));
        $this->assertSame('https://second.example.com/previous', $inertia->back()->getHeaderLine('Location'));
        $this->assertSame(
            ['__inertia' => ['props' => ['status' => 'resolved']]],
            $inertia->broadcastProps(['status' => 'paid']),
        );

        $inertia->resolveUrlUsing(static fn(ServerRequestInterface $request): string => '/resolved' . $request->getRequestTarget());
        $inertia->render('Example');

        $this->assertSame([
            [$firstRequest, '/first'],
            [$secondRequest, '/second?page=2'],
            [$secondRequest, '/resolved/second?page=2'],
        ], $calls);
    }

    public function test_render_uses_unit_enum_component_name(): void
    {
        $response = $this->createMock(ResponseInterface::class);

        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->exactly(2))
            ->method('pull')
            ->willReturn(false);

        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $this->isInstanceOf(ServerRequest::class),
                $this->callback(function (Page $page): bool {
                    $this->assertSame('Dashboard', $page->component);
                    return true;
                }),
                $this->anything(),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(
            responseFactory: $responseFactory,
            session: $session,
        );

        $this->assertSame($response, $inertia->render(TestUnitEnum::Dashboard));
    }

    #[DataProvider('componentTransformCases')]
    public function test_render_transforms_component(string|UnitEnum $component, string|UnitEnum|null $transformed, string $expected): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $this->anything(),
                $this->callback(static fn(Page $page): bool => $page->component === $expected),
                $this->anything(),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(responseFactory: $responseFactory);
        $calls = 0;
        $result = $inertia->transformComponentUsing(
            function (string|UnitEnum $name) use ($component, $transformed, &$calls): string|UnitEnum|null {
                $this->assertSame($component, $name);
                $calls++;
                return $transformed;
            },
        );

        $this->assertSame($inertia, $result);
        $this->assertSame(0, $calls);
        $this->assertSame($response, $inertia->render($component));
        $this->assertSame(1, $calls);
    }

    public static function componentTransformCases(): iterable
    {
        yield 'string to string' => ['Dashboard', 'Dashboard/Page', 'Dashboard/Page'];
        yield 'unit enum to string' => [TestUnitEnum::Dashboard, 'Dashboard/Page', 'Dashboard/Page'];
        yield 'backed enum to string' => [TestBackedEnum::Users, 'Users/Page', 'Users/Page'];
        yield 'string to backed enum' => ['Users', TestBackedEnum::Users, 'Users/Index'];
        yield 'string to unit enum' => ['Home', TestUnitEnum::Dashboard, 'Dashboard'];
        yield 'null retains original string' => ['Dashboard', null, 'Dashboard'];
        yield 'null retains original enum' => [TestBackedEnum::Users, null, 'Users/Index'];
    }

    public function test_component_transformer_can_be_reset(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $this->anything(),
                $this->callback(static fn(Page $page): bool => $page->component === 'Dashboard'),
                $this->anything(),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(responseFactory: $responseFactory);
        $inertia->transformComponentUsing(static fn(): string => 'OtherPage');
        $inertia->transformComponentUsing();

        $this->assertSame($response, $inertia->render('Dashboard'));
    }

    public function test_component_transformer_rejects_an_invalid_return_value(): void
    {
        $inertia = $this->createInertia();
        $inertia->transformComponentUsing(static fn(): array => []);

        $this->expectException(InvalidArgumentException::class);
        $inertia->render('Dashboard');
    }

    public function test_disable_ssr_delegates_to_gateway(): void
    {
        $gateway = $this->createMock(HttpGateway::class);
        $condition = static fn(): bool => true;
        $gateway
            ->expects($this->once())
            ->method('disable')
            ->with($condition);

        $inertia = $this->createInertia(gateway: $gateway);

        $this->assertSame($inertia, $inertia->disableSsr($condition));
    }

    public function test_disable_ssr_rejects_unsupported_gateway(): void
    {
        $inertia = $this->createInertia(gateway: $this->createStub(GatewayInterface::class));

        $this->expectException(LogicException::class);
        $inertia->disableSsr();
    }

    public function test_disable_ssr_requires_a_configured_gateway(): void
    {
        $inertia = $this->createInertia();

        $this->expectException(LogicException::class);
        $inertia->disableSsr();
    }

    public function test_configure_ssr_request_delegates_to_gateway(): void
    {
        $gateway = $this->createMock(HttpGateway::class);
        $configurator = static function (CurlHandle $handle): void {};
        $callbacks = [];
        $gateway
            ->expects($this->exactly(2))
            ->method('configureRequestUsing')
            ->willReturnCallback(static function (?Closure $callback) use (&$callbacks): void {
                $callbacks[] = $callback;
            });

        $inertia = $this->createInertia(gateway: $gateway);

        $this->assertSame($inertia, $inertia->configureSsrRequestUsing($configurator));
        $this->assertSame($inertia, $inertia->configureSsrRequestUsing());
        $this->assertSame([$configurator, null], $callbacks);
    }

    public function test_configure_ssr_request_rejects_unsupported_gateway(): void
    {
        $inertia = $this->createInertia(gateway: $this->createStub(GatewayInterface::class));

        $this->expectException(LogicException::class);
        $inertia->configureSsrRequestUsing();
    }

    public function test_configure_ssr_request_requires_a_configured_gateway(): void
    {
        $inertia = $this->createInertia();

        $this->expectException(LogicException::class);
        $inertia->configureSsrRequestUsing();
    }

    public function test_disable_ssr_skips_rendering_in_ssr_middleware(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard');
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway->expects($this->never())->method('createCurlHandle');

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getPageData')->willReturn(['component' => 'Dashboard']);
        $response->expects($this->never())->method('withViewData');

        $responseFactory = $this->createStub(ResponseFactoryInterface::class);
        $responseFactory->method('createResponse')->willReturn($response);

        $inertia = $this->createInertia(
            request: $request,
            responseFactory: $responseFactory,
            gateway: $gateway,
        );

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with($request)
            ->willReturnCallback(static function () use ($inertia): ResponseInterface {
                $inertia->disableSsr();
                return $inertia->render('Dashboard');
            });

        $this->assertSame($response, new SsrMiddleware($gateway)->process($request, $handler));
    }

    public function test_render_uses_backed_enum_component_value(): void
    {
        $response = $this->createMock(ResponseInterface::class);

        $session = $this->createMock(SessionInterface::class);
        $session
            ->expects($this->exactly(2))
            ->method('pull')
            ->willReturn(false);

        $responseFactory = $this->createMock(ResponseFactoryInterface::class);
        $responseFactory
            ->expects($this->once())
            ->method('createResponse')
            ->with(
                $this->isInstanceOf(ServerRequest::class),
                $this->callback(function (Page $page): bool {
                    $this->assertSame('Users/Index', $page->component);
                    return true;
                }),
                $this->anything(),
            )
            ->willReturn($response);

        $inertia = $this->createInertia(
            responseFactory: $responseFactory,
            session: $session,
        );

        $this->assertSame($response, $inertia->render(TestBackedEnum::Users));
    }

    public function test_location_returns_inertia_redirect_response_for_inertia_request(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true');

        $inertia = $this->createInertia(request: $request);

        $response = $inertia->location('/users');

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('/users', $response->getHeaderLine(Header::Location->value));
    }

    public function test_location_returns_standard_redirect_for_non_inertia_request(): void
    {
        $inertia = $this->createInertia();

        $response = $inertia->location('/users');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/users', $response->getHeaderLine('Location'));
    }

    public function test_back_redirects_to_referer(): void
    {
        $request = new ServerRequest()
            ->withHeader('Referer', '/previous');

        $inertia = $this->createInertia(request: $request);

        $response = $inertia->back();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/previous', $response->getHeaderLine('Location'));
    }

    public function test_back_uses_fallback_and_headers_when_referer_is_missing(): void
    {
        $inertia = $this->createInertia();

        $response = $inertia->back(303, ['X-Test' => 'value'], '/fallback');

        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/fallback', $response->getHeaderLine('Location'));
        $this->assertSame('value', $response->getHeaderLine('X-Test'));
    }

    public function test_back_uses_previous_url_when_referer_is_missing(): void
    {
        $session = $this->createMock(PreviousLocationInterface::class);
        $session->expects($this->once())
            ->method('getPreviousUrl')
            ->willReturn('https://example.com/users?page=2');

        $inertia = $this->createInertia(
            request: new ServerRequest(uri: 'https://example.com/dashboard'),
            session: $session,
        );

        $this->assertSame('https://example.com/users?page=2', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
    }

    public function test_back_prefers_referer_to_previous_url(): void
    {
        $session = $this->createMock(PreviousLocationInterface::class);
        $session->expects($this->never())->method('getPreviousUrl');

        $inertia = $this->createInertia(
            request: new ServerRequest()->withHeader('Referer', '/referer'),
            session: $session,
        );

        $this->assertSame('/referer', $inertia->back()->getHeaderLine('Location'));
    }

    public function test_back_uses_fallback_when_session_has_no_previous_url(): void
    {
        $session = $this->createStub(PreviousLocationInterface::class);
        $session->method('getPreviousUrl')->willReturn(null);

        $inertia = $this->createInertia(session: $session);

        $this->assertSame('/fallback', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back()->getHeaderLine('Location'));
    }

    public function test_back_accepts_same_origin_absolute_url(): void
    {
        $request = new ServerRequest(uri: 'https://app.example.com/dashboard')
            ->withHeader('Referer', 'https://APP.EXAMPLE.COM:443/users');

        $session = $this->createMock(PreviousLocationInterface::class);
        $session->expects($this->never())->method('getPreviousUrl');
        $inertia = $this->createInertia(request: $request, session: $session);

        $response = $inertia->back(fallback: '/fallback');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://app.example.com/users', $response->getHeaderLine('Location'));
    }

    public function test_back_rejects_non_local_referer_and_uses_previous_url(): void
    {
        $request = new ServerRequest(uri: 'https://app.example.com/dashboard')
            ->withHeader('Referer', 'https://example.org/users');
        $session = $this->createMock(PreviousLocationInterface::class);
        $session->expects($this->once())->method('getPreviousUrl')->willReturn('/previous');
        $inertia = $this->createInertia(request: $request, session: $session);

        $this->assertSame('/previous', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
    }

    public function test_back_rejects_multiple_referer_values(): void
    {
        $request = new ServerRequest(uri: 'https://app.example.com/dashboard')
            ->withHeader('Referer', ['/first', '/second']);

        $inertia = $this->createInertia(request: $request);

        $this->assertSame('/fallback', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
    }

    public function test_back_rejects_absolute_urls_without_a_request_origin(): void
    {
        $request = new ServerRequest(uri: '/dashboard')
            ->withHeader('Referer', 'https://app.example.com/users');
        $inertia = $this->createInertia(request: $request);

        $this->assertSame('/fallback', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
    }

    public function test_back_skips_non_local_previous_url_and_validates_fallback(): void
    {
        $request = new ServerRequest(uri: 'https://app.example.com/dashboard')
            ->withHeader('Referer', 'https://example.org');
        $session = $this->createStub(PreviousLocationInterface::class);
        $session->method('getPreviousUrl')->willReturn('https://other.example.org/users');
        $inertia = $this->createInertia(request: $request, session: $session);

        $this->assertSame('/fallback', $inertia->back(fallback: '/fallback')->getHeaderLine('Location'));
        $this->assertSame('https://app.example.com/fallback', $inertia->back(fallback: 'https://app.example.com/fallback')->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back(fallback: 'https://example.org/fallback')->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back(fallback: '//example.org/fallback')->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back(fallback: "/\n/example.org")->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back(fallback: ' /fallback')->getHeaderLine('Location'));
        $this->assertSame('/', $inertia->back()->getHeaderLine('Location'));
    }

    public function test_back_does_not_allow_custom_location_header_to_override_validated_url(): void
    {
        $inertia = $this->createInertia();

        $response = $inertia->back(
            status: 303,
            headers: ['location' => 'https://example.org', 'X-Test' => 'value'],
            fallback: '/fallback',
        );

        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/fallback', $response->getHeaderLine('Location'));
        $this->assertSame('value', $response->getHeaderLine('X-Test'));
    }

    public function test_location_still_supports_external_urls(): void
    {
        $request = new ServerRequest(uri: 'https://app.example.com/dashboard')
            ->withHeader(Header::Inertia->value, 'true');
        $inertia = $this->createInertia(request: $request);

        $response = $inertia->location('https://example.org/users');

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('https://example.org/users', $response->getHeaderLine(Header::Location->value));
    }

    public function test_redirect_returns_303_response_with_location_header(): void
    {
        $inertia = $this->createInertia();

        $response = $inertia->redirect('/users');

        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/users', $response->getHeaderLine('Location'));
    }

    public function test_flash_delegates_to_flash_service(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->willReturn([]);
        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with(SessionKey::FlashData->value, ['success' => 'Saved successfully']);

        $inertia = $this->createInertia(
            flash: new Flash($flashStorage),
        );

        $result = $inertia->flash('success', 'Saved successfully');

        $this->assertSame($inertia, $result);
    }

    public function test_get_flashed_returns_data_from_flash_service(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->with(SessionKey::FlashData->value)
            ->willReturn(['success' => 'Saved successfully']);

        $inertia = $this->createInertia(
            flash: new Flash($flashStorage),
        );

        $this->assertSame(['success' => 'Saved successfully'], $inertia->getFlashed());
    }

    public function test_pull_flashed_delegates_to_flash_service(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturn(['success' => 'Saved successfully']);

        $inertia = $this->createInertia(flash: new Flash($flashStorage));

        $this->assertSame(['success' => 'Saved successfully'], $inertia->pullFlashed());
    }

    public function test_forget_flashed_delegates_to_flash_service_and_is_chainable(): void
    {
        $storage = $this->createMock(FlashInterface::class);
        $storage->method('get')->willReturn(['toast' => 'Saved', 'keep' => 'Keep']);
        $storage->expects($this->once())->method('replace')
            ->with(SessionKey::FlashData->value, ['keep' => 'Keep']);

        $inertia = $this->createInertia(flash: new Flash($storage));

        $this->assertSame($inertia, $inertia->forgetFlashed('toast'));
    }

    #[DataProvider('assetVersionPageCases')]
    public function test_asset_version_change_preserves_flash_until_next_page(bool $resolvePage): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/dashboard')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'old');
        $data = ['success' => 'Saved', 'id' => PHP_INT_MAX];
        $storage = new ArrayFlash([SessionKey::FlashData->value => $data]);

        $flash = new Flash($storage);
        $flashResolver = new FlashResolver($flash);
        $callableResolver = new CallableResolver();
        $pageResolver = new PageResolver(
            new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
            $flashResolver,
        );
        $responseFactory = new InertiaResponseFactory(
            new PsrResponseFactory(),
            $this->createStub(StreamFactoryInterface::class),
            $pageResolver,
            $flash,
        );
        $session = $this->createStub(SessionInterface::class);
        $inertia = $this->createInertia(
            request: $request,
            responseFactory: $responseFactory,
            session: $session,
            flash: $flash,
            callableResolver: $callableResolver,
            preserveBigIntegers: true,
        );
        $inertia->version('new');

        $middleware = new Middleware($inertia, new PsrResponseFactory(), $storage, $session);
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturnCallback(function () use ($inertia, $resolvePage, $flash): ResponseInterface {
            $response = $inertia->render('Dashboard');

            if ($resolvePage) {
                $this->assertSame([
                    'success' => 'Saved',
                    'id' => ['$bigint' => (string) PHP_INT_MAX],
                ], $response->getPageData()['flash']);
                $this->assertSame([], $flash->getFlashed());
            }

            return $response;
        });

        $response = $middleware->process($request, $handler);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('/dashboard', $response->getHeaderLine(Header::Location->value));
        $this->assertSame('new', $response->getHeaderLine(Header::Version->value));
        $storage->reset();
        $this->assertSame(['flash' => $data], $flashResolver->resolveFlashData());
        $this->assertSame([], $flashResolver->resolveFlashData());
    }

    public static function assetVersionPageCases(): array
    {
        return [
            'already resolved page' => [true],
            'lazy page' => [false],
        ];
    }

    public function test_integration_can_reset_flash_state_between_worker_requests(): void
    {
        $previousFlash = ['previous' => 'First user'];
        $currentFlash = ['current' => 'Second user'];
        $storage = new ArrayFlash([SessionKey::FlashData->value => $previousFlash]);

        $flash = new Flash($storage);
        $callableResolver = new CallableResolver();
        $responseFactory = new InertiaResponseFactory(
            new PsrResponseFactory(),
            $this->createStub(StreamFactoryInterface::class),
            new PageResolver(
                new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
                new FlashResolver($flash),
            ),
            $flash,
        );
        $session = $this->createStub(SessionInterface::class);

        // A non-Inertia visit can resolve its page only after middleware returns.
        $firstRequest = new ServerRequest(method: 'GET', uri: '/dashboard');
        $firstInertia = $this->createInertia(
            request: $firstRequest,
            responseFactory: $responseFactory,
            session: $session,
            flash: $flash,
            callableResolver: $callableResolver,
        );
        $firstMiddleware = new Middleware($firstInertia, new PsrResponseFactory(), $storage, $session);
        $firstHandler = $this->createStub(RequestHandlerInterface::class);
        $firstHandler->method('handle')->willReturnCallback(
            static fn(): ResponseInterface => $firstInertia->render('Dashboard'),
        );

        $firstResponse = $firstMiddleware->process($firstRequest, $firstHandler);
        $this->assertInstanceOf(ResponseInterface::class, $firstResponse);
        $this->assertSame($previousFlash, $firstResponse->getPageData()['flash']);

        // Simulate the framework resetting its shared adapter before the next request.
        $storage->reset();
        $storage->set(SessionKey::FlashData->value, $currentFlash);

        $secondRequest = new ServerRequest(method: 'GET', uri: '/dashboard')
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::Version->value, 'old');
        $secondInertia = $this->createInertia(
            request: $secondRequest,
            responseFactory: $responseFactory,
            session: $session,
            flash: $flash,
            callableResolver: $callableResolver,
        );
        $secondInertia->version('new');

        $secondMiddleware = new Middleware($secondInertia, new PsrResponseFactory(), $storage, $session);
        $secondHandler = $this->createStub(RequestHandlerInterface::class);
        $secondHandler->method('handle')->willReturnCallback(function () use ($secondInertia, $currentFlash): ResponseInterface {
            $response = $secondInertia->render('Dashboard');

            $this->assertSame($currentFlash, $response->getPageData()['flash']);

            return $response;
        });

        $this->assertSame(409, $secondMiddleware->process($secondRequest, $secondHandler)->getStatusCode());
        $this->assertSame($currentFlash, $storage->get(SessionKey::FlashData->value));
    }

    public function test_flash_data_survives_two_redirects_and_is_consumed_once(): void
    {
        $messages = [];
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->method('get')
            ->willReturnCallback(static function (string $key) use (&$messages): mixed {
                return $messages[$key] ?? null;
            });
        $flashStorage
            ->expects($this->exactly(3))
            ->method('set')
            ->willReturnCallback(static function (string $key, mixed $value) use (&$messages): void {
                $messages[$key] = $value;
            });
        $flashStorage
            ->expects($this->exactly(2))
            ->method('pull')
            ->with(SessionKey::FlashData->value)
            ->willReturnCallback(static function (string $key) use (&$messages): mixed {
                $value = $messages[$key] ?? null;
                unset($messages[$key]);

                return $value;
            });

        $flash = new Flash($flashStorage);
        $session = $this->createStub(SessionInterface::class);

        foreach (['/action' => '/intermediate', '/intermediate' => '/dashboard'] as $uri => $target) {
            $request = new ServerRequest(method: 'GET', uri: $uri);
            $inertia = $this->createInertia(request: $request, session: $session, flash: $flash);

            if ($uri === '/action') {
                $inertia->flash('success', 'Saved successfully');
            }

            $middleware = new Middleware($inertia, new PsrResponseFactory(), $flashStorage, $session);
            $handler = $this->createStub(RequestHandlerInterface::class);
            $handler->method('handle')->willReturn($inertia->back(fallback: $target));

            $response = $middleware->process($request, $handler);

            $this->assertSame(302, $response->getStatusCode());
            $this->assertSame($target, $response->getHeaderLine('Location'));
        }

        $resolver = new FlashResolver($flash);

        $this->assertSame(['flash' => ['success' => 'Saved successfully']], $resolver->resolveFlashData());
        $this->assertSame([], $resolver->resolveFlashData());
        $this->assertSame([], $flash->getFlashed());
    }

    public function test_optional_returns_optional_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(
            OptionalProp::class,
            $inertia->optional(static fn(): string => 'value'),
        );
    }

    public function test_defer_returns_defer_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(
            DeferProp::class,
            $inertia->defer(static fn(): string => 'value', 'users'),
        );
    }

    public function test_defer_can_create_a_rescuable_prop(): void
    {
        $inertia = $this->createInertia();

        $prop = $inertia->defer(static fn(): string => 'value', 'notifications', rescue: true);

        $this->assertTrue($prop->shouldRescue());
        $this->assertSame('notifications', $prop->group());
    }

    public function test_merge_returns_merge_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(MergeProp::class, $inertia->merge(['users' => []]));
    }

    public function test_deep_merge_returns_merge_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(MergeProp::class, $inertia->deepMerge(['users' => []]));
    }

    public function test_always_returns_always_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(AlwaysProp::class, $inertia->always('value'));
    }

    public function test_scroll_returns_scroll_prop(): void
    {
        $inertia = $this->createInertia();
        $metadata = $this->createMock(ProvidesScrollMetadataInterface::class);

        $this->assertInstanceOf(
            ScrollProp::class,
            $inertia->scroll(['users' => []], $metadata, 'items'),
        );
    }

    public function test_live_returns_live_prop(): void
    {
        $inertia = $this->createInertia(callableResolver: new CallableResolver());

        $prop = $inertia->live(static fn(): int => 42, on: 'Updated', channel: 'orders', throttle: 500);

        $this->assertInstanceOf(LiveProp::class, $prop);
        $this->assertSame(42, $prop());
        $this->assertSame(500, $prop->liveThrottle());
        $this->assertSame([
            ['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['Updated']],
        ], $prop->liveListeners());
    }

    public function test_broadcast_props_returns_resolved_inertia_payload(): void
    {
        $inertia = $this->createInertia(callableResolver: new CallableResolver());

        $this->assertSame([
            '__inertia' => ['props' => ['order.status' => 'paid', 'total' => 42]],
        ], $inertia->broadcastProps([
            'order.status' => static fn(): string => 'paid',
            'total' => 42,
        ]));
    }

    public function test_broadcast_props_uses_configured_resolver(): void
    {
        $request = new ServerRequest(method: 'POST', uri: '/orders');
        $resolver = $this->createMock(BroadcastPropsResolverInterface::class);
        $resolver->expects($this->once())
            ->method('resolveBroadcastProps')
            ->with($request, ['order.status' => 'paid'])
            ->willReturn(['order.status' => 'resolved']);

        $inertia = $this->createInertia(request: $request, broadcastPropsResolver: $resolver);

        $this->assertSame([
            '__inertia' => ['props' => ['order.status' => 'resolved']],
        ], $inertia->broadcastProps(['order.status' => 'paid']));
    }

    public function test_once_returns_once_prop(): void
    {
        $inertia = $this->createInertia();

        $this->assertInstanceOf(OnceProp::class, $inertia->once(static fn(): string => 'value'));
    }

    public function test_share_once_returns_prop_and_shares_it(): void
    {
        $inertia = $this->createInertia();

        $prop = $inertia->shareOnce('stats', static fn(): array => ['users' => 10]);

        $this->assertInstanceOf(OnceProp::class, $prop);
        $this->assertSame($prop, $inertia->getShared('stats'));
    }

    private function createInertia(
        ?ServerRequest $request = null,
        ?ResponseFactoryInterface $responseFactory = null,
        ?SessionInterface $session = null,
        ?Flash $flash = null,
        ?CallableResolverInterface $callableResolver = null,
        ?GatewayInterface $gateway = null,
        bool $preserveBigIntegers = false,
        ?BroadcastPropsResolverInterface $broadcastPropsResolver = null,
    ): Inertia {
        return new Inertia(
            request: $request ?? new ServerRequest(method: 'GET', uri: '/dashboard'),
            psrResponseFactory: new PsrResponseFactory(),
            responseFactory: $responseFactory ?? $this->createMock(ResponseFactoryInterface::class),
            session: $session ?? $this->createStub(SessionInterface::class),
            callableResolver: $callableResolver ?? $this->createMock(CallableResolverInterface::class),
            flash: $flash ?? new Flash($this->createMock(FlashInterface::class)),
            gateway: $gateway,
            preserveBigIntegers: $preserveBigIntegers,
            broadcastPropsResolver: $broadcastPropsResolver,
        );
    }
}
