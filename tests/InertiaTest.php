<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests;

use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Inertia;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Arrays\ArrayableTrait;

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
    ): Inertia {
        return new Inertia(
            request: $request ?? new ServerRequest(method: 'GET', uri: '/dashboard'),
            psrResponseFactory: new PsrResponseFactory(),
            responseFactory: $responseFactory ?? $this->createMock(ResponseFactoryInterface::class),
            session: $session ?? $this->createStub(SessionInterface::class),
            callableResolver: $callableResolver ?? $this->createMock(CallableResolverInterface::class),
            flash: $flash ?? new Flash($this->createMock(FlashInterface::class)),
        );
    }
}
