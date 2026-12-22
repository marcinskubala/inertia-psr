<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Ssr;

use Closure;
use CurlHandle;
use JsonException;
use MaskuLabs\InertiaPsr\Ssr\ErrorType;
use MaskuLabs\InertiaPsr\Ssr\Exception;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use MaskuLabs\InertiaPsr\Ssr\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use const CURLOPT_TIMEOUT;

final class HttpGatewayTest extends TestCase
{
    #[DataProvider('disabledCases')]
    public function test_disabled_gateway_does_not_make_http_request(Closure|bool $enabled, Closure|bool|null $condition): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([$enabled])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway->expects($this->never())->method('createCurlHandle');

        if ($condition !== null) {
            $gateway->disable($condition);
        }

        $this->assertNull($gateway->dispatch(['component' => 'Dashboard']));
    }

    public static function disabledCases(): iterable
    {
        yield 'disabled by config' => [false, null];
        yield 'disabled by config closure' => [static fn(): bool => false, null];
        yield 'disabled by boolean' => [true, true];
        yield 'disabled by closure' => [true, static fn(): bool => true];
    }

    #[DataProvider('enabledCases')]
    public function test_enabled_gateway_attempts_http_request(Closure|bool $enabled, Closure|bool|null $condition): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs(['enabled' => $enabled, 'throwOnError' => true])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway
            ->expects($this->once())
            ->method('createCurlHandle')
            ->willThrowException(new Exception('SSR dispatch attempted'));

        if ($condition !== null) {
            $gateway->disable($condition);
        }

        // Verify that dispatch proceeds without making an actual HTTP request.
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('SSR dispatch attempted');

        $gateway->dispatch(['component' => 'Dashboard']);
    }

    public static function enabledCases(): iterable
    {
        yield 'enabled by config' => [true, null];
        yield 'enabled by config closure' => [static fn(): bool => true, null];
        yield 'enabled by boolean' => [true, false];
        yield 'enabled by closure' => [true, static fn(): bool => false];
        yield 'boolean overrides disabled config' => [false, false];
        yield 'closure overrides disabled config' => [false, static fn(): bool => false];
    }

    public function test_condition_is_evaluated_when_dispatching(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway->expects($this->never())->method('createCurlHandle');

        $calls = 0;
        $gateway->disable(static function () use (&$calls): bool {
            $calls++;
            return true;
        });

        $this->assertSame(0, $calls);
        $this->assertNull($gateway->dispatch(['component' => 'Dashboard']));
        $this->assertSame(1, $calls);
    }

    public function test_disabling_ssr_replaces_previous_condition(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs(['enabled' => true, 'throwOnError' => true])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway
            ->expects($this->once())
            ->method('createCurlHandle')
            ->willThrowException(new Exception('SSR dispatch attempted'));

        $gateway->disable(true);
        $this->assertNull($gateway->dispatch(['component' => 'Dashboard']));

        $gateway->disable(static fn(): bool => false);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('SSR dispatch attempted');

        $gateway->dispatch(['component' => 'Dashboard']);
    }

    public function test_transport_failure_falls_back_to_client_side_rendering(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['createCurlHandle'])
            ->getMock();
        $gateway->expects($this->once())
            ->method('createCurlHandle')
            ->willThrowException(new Exception('SSR server unavailable'));

        $this->assertNull($gateway->dispatch(['component' => 'Dashboard']));
    }

    #[DataProvider('unsuccessfulResponses')]
    public function test_unsuccessful_ssr_response_falls_back_to_client_side_rendering(int $status, string $body): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['requestPage'])
            ->getMock();
        $gateway->expects($this->once())
            ->method('requestPage')
            ->willReturn([$status, $body]);

        $this->assertNull($gateway->dispatch(['component' => 'Dashboard']));
    }

    public static function unsuccessfulResponses(): iterable
    {
        yield 'render error' => [500, '{"error":"Cannot render","type":"render"}'];
        yield 'plain-text HTTP error' => [502, 'Bad gateway'];
        yield 'unexpected error fields' => [500, '{"error":["invalid"],"type":123}'];
        yield 'invalid JSON' => [200, 'Invalid JSON'];
        yield 'empty response' => [200, ''];
        yield 'null response' => [200, 'null'];
        yield 'empty JSON object' => [200, '{}'];
    }

    public function test_render_failure_throws_detailed_exception_when_configured(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs(['enabled' => true, 'throwOnError' => true])
            ->onlyMethods(['requestPage'])
            ->getMock();
        $gateway->expects($this->once())
            ->method('requestPage')
            ->willReturn([500, '{"error":"Cannot render","type":"render","hint":"Check component","sourceLocation":"Dashboard.vue:1"}']);

        try {
            $gateway->dispatch(['component' => 'Dashboard']);
            $this->fail('Expected an SSR exception.');
        } catch (Exception $exception) {
            $this->assertSame('Dashboard', $exception->component());
            $this->assertSame(ErrorType::Render, $exception->type());
            $this->assertSame('Check component', $exception->hint());
            $this->assertSame('Dashboard.vue:1', $exception->sourceLocation());
        }
    }

    public function test_invalid_ssr_json_throws_when_configured(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs(['enabled' => true, 'throwOnError' => true])
            ->onlyMethods(['requestPage'])
            ->getMock();
        $gateway->expects($this->once())
            ->method('requestPage')
            ->willReturn([200, 'Invalid JSON']);

        $this->expectException(JsonException::class);

        $gateway->dispatch(['component' => 'Dashboard']);
    }

    public function test_successful_ssr_response_is_returned(): void
    {
        $gateway = $this->getMockBuilder(HttpGateway::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['requestPage'])
            ->getMock();
        $gateway->expects($this->once())
            ->method('requestPage')
            ->willReturn([200, '{"head":["<title>Dashboard</title>"],"body":"<div>Dashboard</div>"}']);

        $this->assertEquals(
            new Response('<title>Dashboard</title>', '<div>Dashboard</div>'),
            $gateway->dispatch(['component' => 'Dashboard']),
        );
    }

    #[DataProvider('requestTypes')]
    public function test_request_configurator_runs_before_sending_request(bool $healthCheck): void
    {
        $gateway = new HttpGateway(enabled: true, timeout: 2.5);
        $gateway->configureRequestUsing(static function (CurlHandle $handle): void {
            curl_setopt($handle, CURLOPT_TIMEOUT, 3);

            // Stop before performing an actual network request.
            throw new RuntimeException('Request configured');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Request configured');

        if ($healthCheck) {
            $gateway->isHealthy();
        } else {
            $gateway->dispatch(['component' => 'Dashboard']);
        }
    }

    public static function requestTypes(): iterable
    {
        yield 'render' => [false];
        yield 'health' => [true];
    }

    public function test_request_configurator_can_be_replaced_and_reset(): void
    {
        $gateway = new class extends HttpGateway {
            public function configure(CurlHandle $handle): void
            {
                $this->configureRequest($handle);
            }
        };
        $handle = curl_init();
        $this->assertInstanceOf(CurlHandle::class, $handle);

        $calls = [];
        $gateway->configureRequestUsing(static function (CurlHandle $handle) use (&$calls): void {
            $calls[] = 'first';
        });
        $gateway->configure($handle);

        $gateway->configureRequestUsing(static function (CurlHandle $handle) use (&$calls): void {
            $calls[] = 'second';
        });
        $gateway->configure($handle);

        $gateway->configureRequestUsing();
        $gateway->configure($handle);

        $this->assertSame(['first', 'second'], $calls);
    }
}
