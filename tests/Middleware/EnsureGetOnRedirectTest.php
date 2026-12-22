<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Middleware;

use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Middleware\EnsureGetOnRedirect;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;

final class EnsureGetOnRedirectTest extends TestCase
{
    #[DataProvider('redirectCases')]
    public function test_process_handles_redirects_without_the_main_inertia_middleware(
        string $method,
        int $status,
        bool $inertiaRequest,
        int $expectedStatus,
    ): void {
        $request = new ServerRequest(method: $method, uri: '/users/1');
        if ($inertiaRequest) {
            $request = $request->withHeader(Header::Inertia->value, 'true');
        }

        $response = new Response(statusCode: $status)->withHeader('Location', '/login');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler
            ->expects($this->once())
            ->method('handle')
            ->with($request)
            ->willReturn($response);

        $result = new EnsureGetOnRedirect()->process($request, $handler);

        $this->assertSame($expectedStatus, $result->getStatusCode());
        $this->assertSame('/login', $result->getHeaderLine('Location'));
        $this->assertSame($status, $response->getStatusCode());

        if ($status === $expectedStatus) {
            $this->assertSame($response, $result);
        }
    }

    public static function redirectCases(): array
    {
        return [
            'PUT' => ['PUT', 302, true, 303],
            'PATCH' => ['PATCH', 302, true, 303],
            'DELETE' => ['DELETE', 302, true, 303],
            'GET' => ['GET', 302, true, 302],
            'POST' => ['POST', 302, true, 302],
            'non-Inertia PUT' => ['PUT', 302, false, 302],
            'already 303' => ['PUT', 303, true, 303],
            '307 redirect' => ['DELETE', 307, true, 307],
            '308 redirect' => ['PATCH', 308, true, 308],
            'success' => ['PUT', 200, true, 200],
            'conflict' => ['PATCH', 409, true, 409],
        ];
    }
}
