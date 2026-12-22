<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Ssr;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use MaskuLabs\InertiaPsr\Ssr\Middleware;
use MaskuLabs\InertiaPsr\Ssr\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class MiddlewareTest extends TestCase
{
    public function test_keeps_unrendered_response_when_gateway_returns_null(): void
    {
        $page = ['component' => 'Dashboard'];
        $gateway = $this->createMock(GatewayInterface::class);
        $gateway->expects($this->once())->method('dispatch')->with($page)->willReturn(null);

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getPageData')->willReturn($page);
        $response->expects($this->never())->method('withViewData');

        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        $this->assertSame($response, new Middleware($gateway)->process(new ServerRequest(), $handler));
    }

    public function test_reused_middleware_dispatches_each_page_separately(): void
    {
        $firstPage = ['component' => 'Page/A'];
        $secondPage = ['component' => 'Page/B'];
        $firstSsr = new Response('', '<div>Page A</div>');
        $secondSsr = new Response('', '<div>Page B</div>');

        $gateway = $this->createMock(GatewayInterface::class);
        $gateway->expects($this->exactly(2))
            ->method('dispatch')
            ->willReturnCallback(static fn(array $page): Response => match ($page) {
                $firstPage => $firstSsr,
                $secondPage => $secondSsr,
            });

        $firstResponse = $this->createMock(ResponseInterface::class);
        $firstResponse->method('getPageData')->willReturn($firstPage);
        $firstResponse->expects($this->once())->method('withViewData')
            ->with('ssrResponse', $firstSsr)
            ->willReturnSelf();

        $secondResponse = $this->createMock(ResponseInterface::class);
        $secondResponse->method('getPageData')->willReturn($secondPage);
        $secondResponse->expects($this->once())->method('withViewData')
            ->with('ssrResponse', $secondSsr)
            ->willReturnSelf();

        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturnOnConsecutiveCalls($firstResponse, $secondResponse);

        $middleware = new Middleware($gateway);

        $this->assertSame($firstResponse, $middleware->process(new ServerRequest(uri: '/page-a'), $handler));
        $this->assertSame($secondResponse, $middleware->process(new ServerRequest(uri: '/page-b'), $handler));
    }
}
