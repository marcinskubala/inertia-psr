<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Response;

use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Response\ResponseFactory;
use MaskuLabs\InertiaPsr\Response\StreamFactory;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface as PsrStreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

use const JSON_THROW_ON_ERROR;

final class ResponseFactoryTest extends TestCase
{
    public function test_create_response_returns_html_response_for_non_inertia_request(): void
    {
        $request = new ServerRequest();

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $pageResolver = $this->createMock(PageResolverInterface::class);
        $flash = new Flash($this->createMock(FlashInterface::class));

        $factory = new ResponseFactory(
            new PsrResponseFactory(),
            $streamFactory,
            $pageResolver,
            $flash,
        );

        $page = new Page(
            component: 'Dashboard',
            shared: ['auth' => ['user' => 'Jonathan']],
            props: ['stats' => ['visits' => 10]],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
        );

        $response = $factory->createResponse($request, $page, '/tmp/app.php');

        $this->assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertFalse($response->hasHeader(Header::Inertia->value));
        $this->assertSame($page, $response->getPage());
    }

    public function test_create_response_returns_inertia_json_response_for_inertia_request(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true');

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $pageResolver = $this->createMock(PageResolverInterface::class);
        $flash = new Flash($this->createMock(FlashInterface::class));

        $factory = new ResponseFactory(
            new PsrResponseFactory(),
            $streamFactory,
            $pageResolver,
            $flash,
        );

        $page = new Page(
            component: 'Users/Index',
            shared: [],
            props: ['users' => []],
            url: '/users',
            version: 'v2',
            clearHistory: false,
            encryptHistory: false,
        );

        $response = $factory->createResponse($request, $page, '/tmp/app.php');

        $this->assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('true', $response->getHeaderLine(Header::Inertia->value));
        $this->assertSame($page, $response->getPage());
    }

    #[DataProvider('bigIntegerResponseCases')]
    public function test_big_integer_protocol_in_json_and_initial_html(bool $inertiaRequest, bool $preserve): void
    {
        $request = new ServerRequest();
        if ($inertiaRequest) {
            $request = $request->withHeader(Header::Inertia->value, 'true');
        }

        $id = 900719925474099987;
        $propsResolver = $this->createStub(PropsResolverInterface::class);
        $propsResolver->method('resolve')->willReturn([['id' => $id], []]);
        $flashResolver = $this->createStub(FlashResolverInterface::class);
        $flashResolver->method('resolveFlashData')->willReturn(['flash' => ['id' => $id]]);

        $stream = $this->createStub(StreamInterface::class);
        $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
        $psrStreamFactory->expects($this->once())
            ->method('createStream')
            ->with($this->callback(function (string $body) use ($inertiaRequest, $preserve, $id): bool {
                if (!$inertiaRequest) {
                    $this->assertSame(1, preg_match('~<script type="application/json" data-page="app">(.*?)</script>~s', $body, $matches));
                    $body = $matches[1];
                }
                $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
                $expectedId = $preserve ? ['$bigint' => (string) $id] : $id;
                $this->assertSame(['id' => $expectedId], $data['props']);
                $this->assertSame(['id' => $expectedId], $data['flash']);

                if ($preserve) {
                    $this->assertTrue($data['preserveBigIntegers']);
                } else {
                    $this->assertArrayNotHasKey('preserveBigIntegers', $data);
                }

                return true;
            }))
            ->willReturn($stream);

        $factory = new ResponseFactory(
            new PsrResponseFactory(),
            new StreamFactory($psrStreamFactory),
            new PageResolver($propsResolver, $flashResolver),
            new Flash($this->createStub(FlashInterface::class)),
        );
        $page = new Page(
            component: 'Dashboard',
            shared: [],
            props: [],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
            preserveBigIntegers: !$preserve,
        );

        $response = $factory->createResponse($request, $page, __DIR__ . '/../../src/resources/app.php')
            ->preserveBigIntegers($preserve);

        $this->assertSame($stream, $response->getBody());
    }

    public static function bigIntegerResponseCases(): iterable
    {
        yield 'JSON opt in' => [true, true];
        yield 'JSON opt out' => [true, false];
        yield 'initial HTML opt in' => [false, true];
        yield 'initial HTML opt out' => [false, false];
    }
}
