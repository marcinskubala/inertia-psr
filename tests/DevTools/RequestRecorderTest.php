<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\DevTools;

use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Inertia;
use MaskuLabs\InertiaPsr\Middleware\Middleware;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Response\ResponseFactory;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;
use Yiisoft\Arrays\ArrayableInterface;

final class RequestRecorderTest extends TestCase
{
    public function test_observes_page_lifecycle_with_props_resolved_by_middleware(): void
    {
        $request = new ServerRequest(uri: '/dashboard');
        $recorder = $this->createMock(RequestRecorderInterface::class);
        $sharedKeys = [];
        $resolvedPaths = [];
        $renderedPage = null;

        $recorder->expects($this->exactly(4))
            ->method('propsShared')
            ->willReturnCallback(static function (array $keys) use (&$sharedKeys): void {
                $sharedKeys[] = $keys;
            });

        $recorder->expects($this->once())
            ->method('sharedPropsResolved')
            ->with(
                $this->isInstanceOf(Middleware::class),
                $this->callback(static fn(array $shared): bool => ($shared['errors'] ?? null) instanceof AlwaysProp),
            );

        $recorder->expects($this->once())
            ->method('pageRendering')
            ->with($this->callback(static fn(Page $page): bool => $page->component === 'Dashboard'
                && ($page->props['stats'] ?? null) instanceof DeferProp));

        $recorder->expects($this->exactly(5))
            ->method('propResolved')
            ->willReturnCallback(static function (string $path) use (&$resolvedPaths): void {
                $resolvedPaths[] = $path;
            });

        $recorder->expects($this->never())->method('propRescued');
        $recorder->expects($this->once())
            ->method('pageRendered')
            ->willReturnCallback(static function (ServerRequestInterface $resolvedRequest, array $page) use (&$renderedPage, $request): void {
                self::assertSame($request, $resolvedRequest);
                $renderedPage = $page;
            });

        $callableResolver = new CallableResolver();
        $propsResolver = new PropsResolver(
            $callableResolver,
            new CustomPropResolver($callableResolver),
            recorder: $recorder,
        );
        $flashAdapter = $this->createStub(FlashInterface::class);
        $flash = new Flash($flashAdapter);
        $pageResolver = new PageResolver($propsResolver, new FlashResolver($flash), $recorder);
        $psrResponseFactory = new PsrResponseFactory();
        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $streamFactory->expects($this->never())->method('createStream');
        $session = $this->createStub(SessionInterface::class);
        $inertia = new Inertia(
            $request,
            $psrResponseFactory,
            new ResponseFactory(
                $psrResponseFactory,
                $streamFactory,
                $pageResolver,
                $flash,
            ),
            $session,
            $callableResolver,
            $flash,
            recorder: $recorder,
        );

        $arrayable = $this->createMock(ArrayableInterface::class);
        $arrayable->expects($this->once())->method('toArray')->willReturn(['locale' => 'pl']);
        $inertia->share($arrayable);
        $inertia->share('theme', 'light');
        $inertia->share(['title' => 'Dashboard']);

        $evaluations = 0;
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturnCallback(
            static function () use ($inertia, &$evaluations, &$resolvedPaths, &$renderedPage): ResponseInterface {
                $response = $inertia->render('Dashboard', [
                    'name' => static function () use (&$evaluations): string {
                        ++$evaluations;
                        return 'Jonathan';
                    },
                    'stats' => $inertia->defer(static fn(): never => throw new RuntimeException('Must not resolve')),
                ]);

                self::assertSame(0, $evaluations);
                self::assertSame([], $resolvedPaths);
                self::assertNull($renderedPage);

                return $response;
            },
        );

        $response = new Middleware($inertia, $psrResponseFactory, $flashAdapter, $session, $recorder)
            ->process($request, $handler);

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame([['locale'], ['theme'], ['title'], ['errors']], $sharedKeys);
        $this->assertSame(1, $evaluations);
        $this->assertSame(['locale', 'theme', 'title', 'errors', 'name'], $resolvedPaths);
        $this->assertNotNull($renderedPage);

        $page = $response->getPageData();

        $this->assertSame(1, $evaluations);
        $this->assertSame('Jonathan', $page['props']['name']);
        $this->assertArrayNotHasKey('stats', $page['props']);
        $this->assertSame(['default' => ['stats']], $page['deferredProps']);
        $this->assertSame($page, $renderedPage);
        $this->assertSame($page, $response->getPageData());
        $this->assertSame(1, $evaluations);
    }

    public function test_observes_rescued_props_and_only_resolved_partial_props(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true')
            ->withHeader(Header::PartialComponent->value, 'Dashboard')
            ->withHeader(Header::PartialOnly->value, 'stats,wrapped,name');

        $callableResolver = new CallableResolver();
        $exception = new RuntimeException('Unavailable');
        $deferred = new DeferProp(
            $callableResolver,
            static fn(): never => throw $exception,
            rescue: true,
        );

        $recorder = $this->createMock(RequestRecorderInterface::class);
        $rescued = [];
        $recorder->expects($this->exactly(2))->method('propRescued')
            ->willReturnCallback(static function (string $path, mixed $prop) use (&$rescued): void {
                $rescued[$path] = $prop;
            });
        $recorder->expects($this->once())->method('propResolved')->with('name', 'Jonathan');

        $reported = [];
        $resolver = new PropsResolver(
            $callableResolver,
            new CustomPropResolver($callableResolver),
            exceptionReporter: static function (Throwable $exception) use (&$reported): void {
                $reported[] = $exception;
            },
            recorder: $recorder,
        );

        [$props, $metadata] = $resolver->resolve($request, 'Dashboard', [], [
            'stats' => $deferred,
            'wrapped' => static fn(): DeferProp => $deferred,
            'name' => 'Jonathan',
            'excluded' => static fn(): never => throw new RuntimeException('Must not resolve'),
        ]);

        $this->assertSame(['name' => 'Jonathan'], $props);
        $this->assertSame(['stats', 'wrapped'], $metadata['rescuedProps']);
        $this->assertSame(['stats' => $deferred, 'wrapped' => $deferred], $rescued);
        $this->assertSame([$exception, $exception], $reported);
    }
}
