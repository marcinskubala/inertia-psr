<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Ssr;

use Closure;
use CurlHandle;
use MaskuLabs\InertiaPsr\Ssr\Exception;
use MaskuLabs\InertiaPsr\Ssr\HttpGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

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
            ->setConstructorArgs([$enabled])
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
            ->setConstructorArgs([true])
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
