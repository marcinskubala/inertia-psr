<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Props;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;

final class ScrollPropTest extends TestCase
{
    public function getFlash(): Flash
    {
        return new Flash(new class implements FlashInterface {
            public function get(string $key): mixed
            {
                return null;
            }

            public function pull(string $key): mixed
            {
                return null;
            }

            public function rememberPulled(string $key, array $data): void {}

            public function pullRemembered(string $key): array
            {
                return [];
            }

            public function set(string $key, mixed $value = true): void {}

            public function replace(string $key, mixed $value): void {}

            public function reflash(): void {}
        });
    }

    public function test_resolves_custom_meta_data(): void
    {
        $customMetaCallback = fn() => new class implements ProvidesScrollMetadataInterface {
            public function getPageName(): string
            {
                return 'usersPage';
            }

            public function getPreviousPage(): int
            {
                return 10;
            }

            public function getNextPage(): int
            {
                return 12;
            }

            public function getCurrentPage(): int
            {
                return 11;
            }
        };

        $scrollProp = new ScrollProp(new CallableResolver(), [], $customMetaCallback);

        $metadata = $scrollProp->metadata();

        $this->assertEquals([
            'pageName' => 'usersPage',
            'previousPage' => 10,
            'nextPage' => 12,
            'currentPage' => 11,
        ], $metadata);
    }

    public function test_can_set_the_merge_intent_based_on_the_merge_intent_header(): void
    {
        $data = [1,2,3];

        // Test append intent without header
        $appendProp = new ScrollProp(new CallableResolver(), $data, $this->getMetadata());
        $appendProp->configureMergeIntent();
        $this->assertContains('data', $appendProp->appendsAtPaths());
        $this->assertEmpty($appendProp->prependsAtPaths());

        // Test append intent with header set to 'down'
        $request = new ServerRequest()->withHeader(Header::InfiniteScrollMergeIntent->value, 'append');
        $appendProp = new ScrollProp(new CallableResolver(), $data, $this->getMetadata());
        $appendProp->configureMergeIntent($request);
        $this->assertContains('data', $appendProp->appendsAtPaths());
        $this->assertEmpty($appendProp->prependsAtPaths());

        // Test prepend intent
        $request = new ServerRequest()->withHeader(Header::InfiniteScrollMergeIntent->value, 'prepend');
        $prependProp = new ScrollProp(new CallableResolver(), $data, $this->getMetadata());
        $prependProp->configureMergeIntent($request);
        $this->assertContains('data', $prependProp->prependsAtPaths());
        $this->assertEmpty($prependProp->appendsAtPaths());

        // Test prepend intent with custom wrapper
        $request = new ServerRequest()->withHeader(Header::InfiniteScrollMergeIntent->value, 'prepend');
        $prependProp = new ScrollProp(new CallableResolver(), $data, $this->getMetadata(), 'items');
        $prependProp->configureMergeIntent($request);
        $this->assertContains('items', $prependProp->prependsAtPaths());
        $this->assertEmpty($prependProp->appendsAtPaths());
    }

    public function test_resolves_meta_data_with_callable_provider(): void
    {
        $callableMetadata = function () {
            return new class implements ProvidesScrollMetadataInterface {
                public function getPageName(): string
                {
                    return 'callablePage';
                }

                public function getPreviousPage(): int
                {
                    return 5;
                }

                public function getNextPage(): int
                {
                    return 7;
                }

                public function getCurrentPage(): int
                {
                    return 6;
                }
            };
        };

        $scrollProp = new ScrollProp(new CallableResolver(), [], $callableMetadata);

        $metadata = $scrollProp->metadata();

        $this->assertEquals([
            'pageName' => 'callablePage',
            'previousPage' => 5,
            'nextPage' => 7,
            'currentPage' => 6,
        ], $metadata);
    }

    public function test_scroll_prop_value_is_resolved_only_once(): void
    {
        $callCount = 0;

        $scrollProp = new ScrollProp(new CallableResolver(), function () use (&$callCount) {
            $callCount++;

            return ['item1', 'item2', 'item3'];
        }, $this->getMetadata());

        // Call the scroll prop multiple times
        $value1 = $scrollProp();
        $value2 = $scrollProp();
        $value3 = $scrollProp();

        // Verify the callback was only called once
        $this->assertEquals(1, $callCount, 'Scroll prop value callback should only be executed once');

        // Verify all calls return the same result
        $this->assertEquals($value1, $value2);
        $this->assertEquals($value2, $value3);
        $this->assertEquals(['item1', 'item2', 'item3'], $value1);
    }

    public function test_string_function_names_are_not_invoked(): void
    {
        $scrollProp = new ScrollProp(new CallableResolver(), 'date', $this->getMetadata());

        $this->assertSame('date', $scrollProp());
    }

    public function test_deferred_scroll_prop_is_excluded_from_initial_request(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users');
        $page = new Page(
            'Users/Index',
            [],
            [
                'users' => new ScrollProp(new CallableResolver(), fn() => [1,2,3], $this->getMetadata())->defer(),
            ],
            '',
            '',
            false,
            false,
        );
        $callableResolver = new CallableResolver();
        $pageResolver = new PageResolver(
            new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
            new FlashResolver($this->getFlash()),
        );
        $page = $pageResolver->resolve($request, $page);

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame(['default' => ['users']], $page['deferredProps']);
        $this->assertArrayNotHasKey('scrollProps', $page);
    }

    public function test_deferred_scroll_prop_is_resolved_on_partial_request(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'Users/Index')
            ->withHeader('X-Inertia-Partial-Data', 'users');

        $page = new Page(
            'Users/Index',
            [],
            [
                'users' => new ScrollProp(new CallableResolver(), fn() => ['data' => array_fill(0, 15, 'test')], $this->getMetadata())->defer(),
            ],
            '',
            '',
            false,
            false,
        );

        $callableResolver = new CallableResolver();
        $pageResolver = new PageResolver(
            new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
            new FlashResolver($this->getFlash()),
        );
        $page = $pageResolver->resolve($request, $page);
        $page = json_decode(json_encode($page), false);

        $this->assertObjectHasProperty('users', $page->props);
        $this->assertCount(15, $page->props->users->data);
        $this->assertObjectHasProperty('scrollProps', $page);
        $this->assertEquals('usersPage', $page->scrollProps->users->pageName);
        $this->assertContains('users.data', $page->mergeProps);
    }

    public function test_deferred_scroll_prop_can_have_custom_group(): void
    {
        $request = new ServerRequest(method: 'GET', uri: '/users');
        $page = new Page(
            'Users/Index',
            [],
            [
                'users' => new ScrollProp(new CallableResolver(), fn() => [1,2,3], $this->getMetadata())->defer('custom-group'),
            ],
            '',
            '',
            false,
            false,
        );

        $callableResolver = new CallableResolver();
        $pageResolver = new PageResolver(
            new PropsResolver($callableResolver, new CustomPropResolver($callableResolver)),
            new FlashResolver($this->getFlash()),
        );
        $page = $pageResolver->resolve($request, $page);

        $this->assertArrayNotHasKey('users', $page['props']);
        $this->assertSame(['custom-group' => ['users']], $page['deferredProps']);
    }

    private function getMetadata(): ProvidesScrollMetadataInterface
    {
        return new class implements ProvidesScrollMetadataInterface {
            public function getPageName(): string
            {
                return 'usersPage';
            }

            public function getPreviousPage(): int
            {
                return 5;
            }

            public function getNextPage(): int
            {
                return 7;
            }

            public function getCurrentPage(): int
            {
                return 6;
            }
        };
    }
}
