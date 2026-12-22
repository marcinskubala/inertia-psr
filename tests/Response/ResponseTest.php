<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Response;

use HttpSoft\Message\Response as PsrResponse;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Response\Response;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Arrays\ArrayableTrait;

final class ResponseTest extends TestCase
{
    public function test_get_page_data_is_resolved_only_once_and_then_cached(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $this->assertSame($resolvedPageData, $response->getPageData());
        $this->assertSame($resolvedPageData, $response->getPageData());
    }

    public function test_get_body_creates_stream_only_once_and_then_reuses_it(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $stream = $this->createMock(StreamInterface::class);

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with($request, $resolvedPageData, '/tmp/app.php', [])
            ->willReturn($stream);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $this->assertSame($stream, $response->getBody());
        $this->assertSame($stream, $response->getBody());
    }

    public function test_root_view_returns_new_instance_and_resets_stream(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $firstStream = $this->createMock(StreamInterface::class);
        $secondStream = $this->createMock(StreamInterface::class);

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->exactly(2))
            ->method('createStream')
            ->willReturnOnConsecutiveCalls($firstStream, $secondStream);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/first.php',
        );

        $this->assertSame($firstStream, $response->getBody());

        $newResponse = $response->rootView('/tmp/second.php');

        $this->assertNotSame($response, $newResponse);
        $this->assertSame($secondStream, $newResponse->getBody());
    }

    public function test_with_adds_single_prop_and_resets_cached_page_data(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));
        $streamFactory = $this->createMock(StreamFactoryInterface::class);

        $firstPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $secondPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan', 'role' => 'admin'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->exactly(2))
            ->method('resolve')
            ->willReturnOnConsecutiveCalls($firstPageData, $secondPageData);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $this->assertSame($firstPageData, $response->getPageData());

        $newResponse = $response->with('role', 'admin');

        $this->assertSame(
            [
                'name' => 'Jonathan',
                'role' => 'admin',
            ],
            $newResponse->getPage()->props,
        );
        $this->assertSame($secondPageData, $newResponse->getPageData());
    }

    public function test_preserve_big_integers_returns_new_response_and_keeps_setting_when_adding_props(): void
    {
        $response = $this->createResponse();
        $enabled = $response->preserveBigIntegers();
        $withProps = $enabled->with('id', 900719925474099987);
        $disabled = $withProps->preserveBigIntegers(false);

        $this->assertNotSame($response, $enabled);
        $this->assertFalse($response->getPage()->preserveBigIntegers);
        $this->assertTrue($enabled->getPage()->preserveBigIntegers);
        $this->assertTrue($withProps->getPage()->preserveBigIntegers);
        $this->assertFalse($disabled->getPage()->preserveBigIntegers);
        $this->assertSame(900719925474099987, $disabled->getPage()->props['id']);
    }

    public function test_preserve_big_integers_invalidates_cached_page_and_stream(): void
    {
        $page = $this->createPage();
        $plainData = ['props' => ['id' => 900719925474099987]];
        $encodedData = [
            'props' => ['id' => ['$bigint' => '900719925474099987']],
            'preserveBigIntegers' => true,
        ];

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->exactly(2))
            ->method('resolve')
            ->willReturnCallback(static fn(ServerRequest $request, Page $page): array => $page->preserveBigIntegers
                ? $encodedData
                : $plainData);

        $firstStream = $this->createStub(StreamInterface::class);
        $secondStream = $this->createStub(StreamInterface::class);
        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->exactly(2))
            ->method('createStream')
            ->willReturnOnConsecutiveCalls($firstStream, $secondStream);

        $response = $this->createResponse($streamFactory, $pageResolver, page: $page);
        $this->assertSame($plainData, $response->getPageData());
        $this->assertSame($firstStream, $response->getBody());

        $enabled = $response->preserveBigIntegers();

        $this->assertSame($encodedData, $enabled->getPageData());
        $this->assertSame($secondStream, $enabled->getBody());
        $this->assertSame($plainData, $response->getPageData());
        $this->assertSame($firstStream, $response->getBody());
    }

    public function test_with_merges_array_props_into_page(): void
    {
        $response = $this->createResponse();

        $newResponse = $response->with([
            'role' => 'admin',
            'team' => 'Inertia',
        ]);

        $this->assertSame(
            [
                'name' => 'Jonathan',
                'role' => 'admin',
                'team' => 'Inertia',
            ],
            $newResponse->getPage()->props,
        );
    }

    public function test_with_view_data_adds_single_value(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $stream = $this->createMock(StreamInterface::class);

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with($request, $resolvedPageData, '/tmp/app.php', ['title' => 'Dashboard'])
            ->willReturn($stream);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $newResponse = $response->withViewData('title', 'Dashboard');

        $this->assertSame($stream, $newResponse->getBody());
    }

    public function test_with_view_data_merges_array_values(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $stream = $this->createMock(StreamInterface::class);

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with(
                $request,
                $resolvedPageData,
                '/tmp/app.php',
                [
                    'title' => 'Dashboard',
                    'section' => 'Users',
                ],
            )
            ->willReturn($stream);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $newResponse = $response->withViewData([
            'title' => 'Dashboard',
            'section' => 'Users',
        ]);

        $this->assertSame($stream, $newResponse->getBody());
    }

    public function test_with_view_data_merges_arrayable_values(): void
    {
        $request = new ServerRequest();
        $page = $this->createPage();
        $flash = new Flash($this->createMock(FlashInterface::class));

        $resolvedPageData = [
            'component' => 'Dashboard',
            'props' => ['name' => 'Jonathan'],
            'url' => '/dashboard',
            'version' => 'v1',
        ];

        $stream = $this->createMock(StreamInterface::class);

        $pageResolver = $this->createMock(PageResolverInterface::class);
        $pageResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $page)
            ->willReturn($resolvedPageData);

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with(
                $request,
                $resolvedPageData,
                '/tmp/app.php',
                [
                    'title' => 'Dashboard',
                    'section' => 'Users',
                ],
            )
            ->willReturn($stream);

        $response = new Response(
            request: $request,
            response: new PsrResponse(),
            streamFactory: $streamFactory,
            pageResolver: $pageResolver,
            flash: $flash,
            page: $page,
            rootView: '/tmp/app.php',
        );

        $arrayable = new class implements ArrayableInterface {
            use ArrayableTrait;

            /**
             * @return array<string, string>
             */
            public function toArray(array $fields = [], array $expand = [], bool $recursive = true): array
            {
                return [
                    'title' => 'Dashboard',
                    'section' => 'Users',
                ];
            }
        };

        $newResponse = $response->withViewData($arrayable);

        $this->assertSame($stream, $newResponse->getBody());
    }

    public function test_with_body_returns_new_instance_with_replaced_stream(): void
    {
        $response = $this->createResponse();
        $stream = $this->createMock(StreamInterface::class);

        $newResponse = $response->withBody($stream);

        $this->assertNotSame($response, $newResponse);
        $this->assertSame($stream, $newResponse->getBody());
    }

    public function test_flash_delegates_to_flash_service_and_returns_same_instance(): void
    {
        $flashStorage = $this->createMock(FlashInterface::class);
        $flashStorage
            ->expects($this->once())
            ->method('get')
            ->willReturn([]);

        $flashStorage
            ->expects($this->once())
            ->method('set')
            ->with('inertia.flash_data', ['success' => 'Saved successfully']);

        $response = $this->createResponse(flash: new Flash($flashStorage));

        $result = $response->flash('success', 'Saved successfully');

        $this->assertSame($response, $result);
    }

    public function test_with_header_returns_new_instance_with_updated_header(): void
    {
        $response = $this->createResponse();

        $newResponse = $response->withHeader('X-Test', 'value');

        $this->assertNotSame($response, $newResponse);
        $this->assertSame('value', $newResponse->getHeaderLine('X-Test'));
        $this->assertSame('', $response->getHeaderLine('X-Test'));
    }

    public function test_with_added_header_returns_new_instance_with_appended_header_value(): void
    {
        $response = $this->createResponse()->withHeader('X-Test', 'first');

        $newResponse = $response->withAddedHeader('X-Test', 'second');

        $this->assertNotSame($response, $newResponse);
        $this->assertSame('first', $response->getHeaderLine('X-Test'));
        $this->assertSame('first,second', $newResponse->getHeaderLine('X-Test'));
    }

    public function test_without_header_returns_new_instance_without_header(): void
    {
        $response = $this->createResponse()->withHeader('X-Test', 'value');

        $newResponse = $response->withoutHeader('X-Test');

        $this->assertNotSame($response, $newResponse);
        $this->assertSame('value', $response->getHeaderLine('X-Test'));
        $this->assertSame('', $newResponse->getHeaderLine('X-Test'));
    }

    public function test_with_status_returns_new_instance_with_updated_status(): void
    {
        $response = $this->createResponse();

        $newResponse = $response->withStatus(201);

        $this->assertNotSame($response, $newResponse);
        $this->assertSame(201, $newResponse->getStatusCode());
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_with_protocol_version_returns_new_instance_with_updated_protocol_version(): void
    {
        $response = $this->createResponse();

        $newResponse = $response->withProtocolVersion('2.0');

        $this->assertNotSame($response, $newResponse);
        $this->assertSame('2.0', $newResponse->getProtocolVersion());
        $this->assertSame('1.1', $response->getProtocolVersion());
    }

    private function createResponse(
        ?StreamFactoryInterface $streamFactory = null,
        ?PageResolverInterface $pageResolver = null,
        ?Flash $flash = null,
        ?Page $page = null,
    ): Response {
        return new Response(
            request: new ServerRequest(),
            response: new PsrResponse(),
            streamFactory: $streamFactory ?? $this->createMock(StreamFactoryInterface::class),
            pageResolver: $pageResolver ?? $this->createMock(PageResolverInterface::class),
            flash: $flash ?? new Flash($this->createMock(FlashInterface::class)),
            page: $page ?? $this->createPage(),
            rootView: '/tmp/app.php',
        );
    }

    private function createPage(): Page
    {
        return new Page(
            component: 'Dashboard',
            shared: ['auth' => ['user' => 'Jonathan']],
            props: ['name' => 'Jonathan'],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
        );
    }
}
