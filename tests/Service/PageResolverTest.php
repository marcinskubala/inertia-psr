<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

final class PageResolverTest extends TestCase
{
    public function test_resolve_returns_basic_page_data(): void
    {
        $request = new ServerRequest();

        $propsResolver = $this->createMock(PropsResolverInterface::class);
        $propsResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, 'Dashboard', ['shared' => 'value'], ['name' => 'Jonathan'])
            ->willReturn([
                ['name' => 'Jonathan'],
                [],
            ]);

        $flashResolver = $this->createMock(FlashResolverInterface::class);
        $flashResolver
            ->expects($this->once())
            ->method('resolveFlashData')
            ->willReturn([]);

        $resolver = new PageResolver($propsResolver, $flashResolver);

        $page = new Page(
            component: 'Dashboard',
            shared: ['shared' => 'value'],
            props: ['name' => 'Jonathan'],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
        );

        $this->assertSame(
            [
                'component' => 'Dashboard',
                'props' => ['name' => 'Jonathan'],
                'url' => '/dashboard',
                'version' => 'v1',
            ],
            $resolver->resolve($request, $page),
        );
    }

    public function test_resolve_merges_metadata_and_flash_data(): void
    {
        $request = new ServerRequest();

        $propsResolver = $this->createMock(PropsResolverInterface::class);
        $propsResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, 'Users/Index', ['auth' => ['user' => 'Jonathan']], ['users' => []])
            ->willReturn([
                ['users' => [['id' => 1]]],
                [
                    'mergeProps' => ['users'],
                    'onceProps' => ['locale' => ['prop' => 'locale', 'expiresAt' => null]],
                ],
            ]);

        $flashResolver = $this->createMock(FlashResolverInterface::class);
        $flashResolver
            ->expects($this->once())
            ->method('resolveFlashData')
            ->willReturn([
                'flash' => [
                    'success' => 'Saved successfully',
                ],
            ]);

        $resolver = new PageResolver($propsResolver, $flashResolver);

        $page = new Page(
            component: 'Users/Index',
            shared: ['auth' => ['user' => 'Jonathan']],
            props: ['users' => []],
            url: '/users',
            version: 'v2',
            clearHistory: false,
            encryptHistory: false,
        );

        $this->assertSame(
            [
                'component' => 'Users/Index',
                'props' => ['users' => [['id' => 1]]],
                'url' => '/users',
                'version' => 'v2',
                'mergeProps' => ['users'],
                'onceProps' => ['locale' => ['prop' => 'locale', 'expiresAt' => null]],
                'flash' => [
                    'success' => 'Saved successfully',
                ],
            ],
            $resolver->resolve($request, $page),
        );
    }

    public function test_resolve_includes_clear_history_when_enabled(): void
    {
        $request = new ServerRequest();

        $propsResolver = $this->createPropsResolverStub(
            $request,
            'Profile',
            [],
            ['name' => 'Jonathan'],
            ['name' => 'Jonathan'],
        );
        $flashResolver = $this->createFlashResolverStub();

        $resolver = new PageResolver($propsResolver, $flashResolver);

        $page = new Page(
            component: 'Profile',
            shared: [],
            props: ['name' => 'Jonathan'],
            url: '/profile',
            version: 'v1',
            clearHistory: true,
            encryptHistory: false,
        );

        $this->assertSame(
            [
                'component' => 'Profile',
                'props' => ['name' => 'Jonathan'],
                'url' => '/profile',
                'version' => 'v1',
                'clearHistory' => true,
            ],
            $resolver->resolve($request, $page),
        );
    }

    public function test_resolve_includes_encrypt_history_when_enabled(): void
    {
        $request = new ServerRequest();

        $propsResolver = $this->createPropsResolverStub(
            $request,
            'Profile',
            [],
            ['name' => 'Jonathan'],
            ['name' => 'Jonathan'],
        );
        $flashResolver = $this->createFlashResolverStub();

        $resolver = new PageResolver($propsResolver, $flashResolver);

        $page = new Page(
            component: 'Profile',
            shared: [],
            props: ['name' => 'Jonathan'],
            url: '/profile',
            version: 'v1',
            clearHistory: false,
            encryptHistory: true,
        );

        $this->assertSame(
            [
                'component' => 'Profile',
                'props' => ['name' => 'Jonathan'],
                'url' => '/profile',
                'version' => 'v1',
                'encryptHistory' => true,
            ],
            $resolver->resolve($request, $page),
        );
    }

    public function test_resolve_includes_both_history_flags_when_enabled(): void
    {
        $request = new ServerRequest();

        $propsResolver = $this->createPropsResolverStub(
            $request,
            'Profile',
            [],
            ['name' => 'Jonathan'],
            ['name' => 'Jonathan'],
        );
        $flashResolver = $this->createFlashResolverStub();

        $resolver = new PageResolver($propsResolver, $flashResolver);

        $page = new Page(
            component: 'Profile',
            shared: [],
            props: ['name' => 'Jonathan'],
            url: '/profile',
            version: 'v1',
            clearHistory: true,
            encryptHistory: true,
        );

        $this->assertSame(
            [
                'component' => 'Profile',
                'props' => ['name' => 'Jonathan'],
                'url' => '/profile',
                'version' => 'v1',
                'clearHistory' => true,
                'encryptHistory' => true,
            ],
            $resolver->resolve($request, $page),
        );
    }

    public function test_resolve_includes_preserve_fragment_when_enabled(): void
    {
        $request = new ServerRequest();
        $resolver = new PageResolver(
            $this->createPropsResolverStub($request, 'Profile', [], [], []),
            $this->createFlashResolverStub(),
        );

        $page = new Page(
            component: 'Profile',
            shared: [],
            props: [],
            url: '/profile',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
            preserveFragment: true,
        );

        $this->assertSame(
            [
                'component' => 'Profile',
                'props' => [],
                'url' => '/profile',
                'version' => 'v1',
                'preserveFragment' => true,
            ],
            $resolver->resolve($request, $page),
        );
    }

    #[DataProvider('bigIntegerCases')]
    public function test_resolve_preserves_big_integers_in_props_and_flash_when_enabled(bool $preserve): void
    {
        $request = new ServerRequest();
        $id = 900719925474099987;
        $propsResolver = $this->createStub(PropsResolverInterface::class);
        $propsResolver->method('resolve')->willReturn([
            ['id' => $id, 'nested' => ['id' => -$id, 'safe' => 42]],
            ['mergeProps' => ['nested']],
        ]);
        $flashResolver = $this->createMock(FlashResolverInterface::class);
        $flashResolver->expects($this->once())->method('resolveFlashData')->willReturn([
            'flash' => ['id' => $id, 'safe' => 42],
        ]);

        $resolver = new PageResolver($propsResolver, $flashResolver);
        $page = new Page(
            component: 'Dashboard',
            shared: [],
            props: [],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
            preserveBigIntegers: $preserve,
        );

        $data = $resolver->resolve($request, $page);
        $expectedId = $preserve ? ['$bigint' => (string) $id] : $id;
        $expectedNegative = $preserve ? ['$bigint' => (string) -$id] : -$id;
        $this->assertSame(['id' => $expectedId, 'nested' => ['id' => $expectedNegative, 'safe' => 42]], $data['props']);
        $this->assertSame(['id' => $expectedId, 'safe' => 42], $data['flash']);
        $this->assertSame(['nested'], $data['mergeProps']);

        if ($preserve) {
            $this->assertTrue($data['preserveBigIntegers']);
        } else {
            $this->assertArrayNotHasKey('preserveBigIntegers', $data);
        }
    }

    public static function bigIntegerCases(): iterable
    {
        yield 'enabled' => [true];
        yield 'disabled' => [false];
    }

    public function test_preserve_big_integers_flag_is_present_even_without_large_integers_or_flash(): void
    {
        $request = new ServerRequest();
        $resolver = new PageResolver(
            $this->createPropsResolverStub($request, 'Profile', [], [], ['safe' => 42]),
            $this->createFlashResolverStub(),
        );
        $page = new Page(
            component: 'Profile',
            shared: [],
            props: [],
            url: '/profile',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
            preserveBigIntegers: true,
        );

        $data = $resolver->resolve($request, $page);

        $this->assertTrue($data['preserveBigIntegers']);
        $this->assertArrayNotHasKey('flash', $data);
        $this->assertSame(['safe' => 42], $data['props']);
    }

    private function createPropsResolverStub(
        ServerRequestInterface $request,
        string $component,
        array $shared,
        array $props,
        array $resolvedProps,
    ): PropsResolverInterface {
        $propsResolver = $this->createMock(PropsResolverInterface::class);
        $propsResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($request, $component, $shared, $props)
            ->willReturn([$resolvedProps, []]);

        return $propsResolver;
    }

    private function createFlashResolverStub(): FlashResolverInterface
    {
        $flashResolver = $this->createMock(FlashResolverInterface::class);
        $flashResolver
            ->expects($this->once())
            ->method('resolveFlashData')
            ->willReturn([]);

        return $flashResolver;
    }
}
