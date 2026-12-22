<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Property\PropertyContext;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertyInterface;
use MaskuLabs\InertiaPsr\Property\RenderContext;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class BroadcastPropsResolverTest extends TestCase
{
    public function test_resolves_all_values_ignoring_partial_and_once_filters_and_preserving_dot_keys(): void
    {
        $callableResolver = new CallableResolver();
        $resolver = new PropsResolver($callableResolver, new CustomPropResolver($callableResolver));
        $request = new ServerRequest(uri: '/orders/42')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'Orders')
            ->withHeader('X-Inertia-Partial-Data', 'other')
            ->withHeader('X-Inertia-Except-Once-Props', 'once');

        $result = $resolver->resolveBroadcastProps($request, [
            'order.total' => static fn(): int => 125,
            'optional' => new OptionalProp($callableResolver, static fn(): string => 'optional'),
            'deferred' => static fn(): DeferProp => new DeferProp($callableResolver, static fn(): array => ['count' => 1]),
            'once' => new OnceProp($callableResolver, static fn(): string => 'once'),
            'always' => new AlwaysProp($callableResolver, 'always'),
            'nested' => ['name' => static fn(): string => 'Jonathan'],
            new class implements ProvidesInertiaPropertiesInterface {
                public function toInertiaProperties(RenderContext $context): array
                {
                    return ['provider' => $context->request->getUri()->getPath()];
                }
            },
            'path' => new class implements ProvidesInertiaPropertyInterface {
                public function toInertiaProperty(PropertyContext $prop): mixed
                {
                    return $prop->request->getUri()->getPath();
                }
            },
        ]);

        $this->assertSame([
            'order.total' => 125,
            'optional' => 'optional',
            'deferred' => ['count' => 1],
            'once' => 'once',
            'always' => 'always',
            'nested' => ['name' => 'Jonathan'],
            'provider' => '/orders/42',
            'path' => '/orders/42',
        ], $result);
    }

    public function test_omits_rescued_props_including_wrappers_returned_by_closures(): void
    {
        $callableResolver = new CallableResolver();
        $exception = new RuntimeException('Failure');
        $reported = [];
        $resolver = new PropsResolver(
            $callableResolver,
            new CustomPropResolver($callableResolver),
            exceptionReporter: static function (Throwable $exception) use (&$reported): void {
                $reported[] = $exception;
            },
        );
        $callback = static function () use ($exception): never {
            throw $exception;
        };
        $data = $resolver->resolveBroadcastProps(new ServerRequest(), [
            'first' => new DeferProp($callableResolver, $callback, rescue: true),
            'second' => static fn(): DeferProp => new DeferProp($callableResolver, $callback, rescue: true),
            'null' => null,
        ]);

        $this->assertSame(['null' => null], $data);
        $this->assertSame([$exception, $exception], $reported);
    }

    public function test_nested_broadcast_does_not_change_page_context_or_record_broadcast_props(): void
    {
        $callableResolver = new CallableResolver();
        $recorder = $this->createMock(RequestRecorderInterface::class);
        $recorded = [];
        $recorder->expects($this->exactly(2))->method('propResolved')
            ->willReturnCallback(static function (string $path, mixed $prop) use (&$recorded): void {
                $recorded[] = $path;
            });
        $resolver = new PropsResolver($callableResolver, new CustomPropResolver($callableResolver), recorder: $recorder);
        $request = new ServerRequest(uri: '/page')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'Page')
            ->withHeader('X-Inertia-Partial-Data', 'broadcast,after');
        $broadcastRequest = new ServerRequest(uri: '/broadcast');

        [$props, $metadata] = $resolver->resolve($request, 'Page', [], [
            'broadcast' => function () use ($resolver, $broadcastRequest): string {
                $this->assertSame(['other' => 2], $resolver->resolveBroadcastProps($broadcastRequest, ['other' => 2]));
                return 'done';
            },
            'ignored' => 'not included',
            'after' => new class implements ProvidesInertiaPropertyInterface {
                public function toInertiaProperty(PropertyContext $prop): mixed
                {
                    return $prop->request->getUri()->getPath();
                }
            },
        ]);

        $this->assertSame(['broadcast' => 'done', 'after' => '/page'], $props);
        $this->assertSame([], $metadata);
        $this->assertSame(['broadcast', 'after'], $recorded);
    }
}
