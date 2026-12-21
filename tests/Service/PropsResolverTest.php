<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Service;

use Closure;
use DateTimeImmutable;
use HttpSoft\Message\ServerRequest;
use JsonSerializable;
use MaskuLabs\InertiaPsr\Property\PropertyContext;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertyInterface;
use MaskuLabs\InertiaPsr\Property\RenderContext;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\LiveProp;
use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolver;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

final class PropsResolverTest extends TestCase
{
    public function test_nested_closure_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => ['user' => 'Jonathan'],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
    }

    public function test_nested_closure_inside_array_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => fn() => 'Jonathan',
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
    }

    public function test_nested_props_in_json_serializable_objects_are_resolved(): void
    {
        $dto = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['profile' => ['name' => static fn(): string => 'Jonathan']];
            }
        };

        $page = $this->makePage(new ServerRequest(), ['dto' => $dto]);

        $this->assertSame(['profile' => ['name' => 'Jonathan']], $page['props']['dto']);
    }

    public function test_json_serializable_props_include_deferred_metadata_and_resolve_on_partial_requests(): void
    {
        $dto = new class implements JsonSerializable {
            public function jsonSerialize(): array
            {
                return [
                    'name' => 'Jonathan',
                    'stats' => new DeferProp(new CallableResolver(), static fn(): array => ['visits' => 10]),
                    'filters' => new OptionalProp(new CallableResolver(), static fn(): array => ['active']),
                ];
            }
        };

        $page = $this->makePage(new ServerRequest(), ['dto' => $dto]);

        $this->assertSame(['name' => 'Jonathan'], $page['props']['dto']);
        $this->assertSame(['default' => ['dto.stats']], $page['deferredProps']);

        $page = $this->makePage($this->makePartialRequest('dto.stats'), ['dto' => $dto]);

        $this->assertSame(['visits' => 10], $page['props']['dto']['stats']);
    }

    public function test_json_serializable_object_returned_by_closure_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'dto' => static fn(): JsonSerializable => new class implements JsonSerializable {
                public function jsonSerialize(): string
                {
                    return 'serialized-value';
                }
            },
        ]);

        $this->assertSame('serialized-value', $page['props']['dto']);
    }

    public function test_deferred_prop_can_rescue_json_serialization_failure(): void
    {
        $exception = new RuntimeException('Failed to serialize stats');
        $reported = [];

        $page = $this->makePage($this->makePartialRequest('stats'), [
            'stats' => new DeferProp(
                new CallableResolver(),
                static fn(): JsonSerializable => new readonly class ($exception) implements JsonSerializable {
                    public function __construct(private RuntimeException $exception) {}

                    public function jsonSerialize(): never
                    {
                        throw $this->exception;
                    }
                },
                rescue: true,
            ),
        ], exceptionReporter: static function (Throwable $exception) use (&$reported): void {
            $reported[] = $exception;
        });

        $this->assertArrayNotHasKey('stats', $page['props']);
        $this->assertSame(['stats'], $page['rescuedProps']);
        $this->assertSame([$exception], $reported);
    }

    public function test_nested_provides_inertia_properties_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                new class implements ProvidesInertiaPropertiesInterface {
                    public function toInertiaProperties(RenderContext $context): iterable
                    {
                        return ['user' => 'Jonathan', 'role' => 'admin'];
                    }
                },
                'team' => 'Inertia',
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertSame('admin', $page['props']['auth']['role']);
        $this->assertSame('Inertia', $page['props']['auth']['team']);
    }

    public function test_nested_provides_inertia_properties_with_prop_types(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                new class implements ProvidesInertiaPropertiesInterface {
                    public function toInertiaProperties(RenderContext $context): iterable
                    {
                        return [
                            'user' => 'Jonathan',
                            'permissions' => new OptionalProp(new CallableResolver(), fn() => ['manage-users']),
                        ];
                    }
                },
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
    }

    public function test_nested_provides_inertia_properties_with_prop_types_on_partial_request(): void
    {
        $page = $this->makePage(
            $this->makePartialRequest('auth.permissions'),
            [
                'auth' => [
                    new class implements ProvidesInertiaPropertiesInterface {
                        public function toInertiaProperties(RenderContext $context): iterable
                        {
                            return [
                                'user' => 'Jonathan',
                                'permissions' => new OptionalProp(new CallableResolver(), fn() => ['manage-users']),
                            ];
                        }
                    },
                ],
            ],
        );

        $this->assertArrayNotHasKey('user', $page['props']['auth']);
        $this->assertSame(['manage-users'], $page['props']['auth']['permissions']);
    }

    public function test_nested_always_prop_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => new AlwaysProp(new CallableResolver(), fn() => 'Jonathan'),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
    }

    public function test_nested_merge_prop_is_resolved(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
    }

    public function test_nested_once_prop_is_resolved_on_initial_load(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
    }

    public function test_nested_optional_prop_is_excluded_from_initial_load(): void
    {
        $resolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => 'Jonathan',
                'permissions' => new OptionalProp(new CallableResolver(), function () use (&$resolved) {
                    $resolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
        $this->assertFalse($resolved, 'OptionalProp closure should not be resolved on initial load');
    }

    public function test_nested_defer_prop_is_excluded_from_initial_load(): void
    {
        $resolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => 'Jonathan',
                'notifications' => new DeferProp(new CallableResolver(), function () use (&$resolved) {
                    $resolved = true;

                    return [];
                }),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertFalse($resolved, 'DeferProp closure should not be resolved on initial load');
    }

    public function test_rescuable_defer_prop_is_not_resolved_on_initial_load(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'notifications' => new DeferProp(
                new CallableResolver(),
                static fn(): never => throw new RuntimeException('Unexpected resolution'),
                rescue: true,
            ),
        ], exceptionReporter: fn(Throwable $exception) => $this->fail($exception->getMessage()));

        $this->assertArrayNotHasKey('notifications', $page['props']);
        $this->assertArrayNotHasKey('rescuedProps', $page);
        $this->assertSame(['default' => ['notifications']], $page['deferredProps']);
    }

    public function test_rescued_defer_prop_is_omitted_and_reported_on_partial_request(): void
    {
        $exception = new RuntimeException('Failed to load notifications');
        $reported = [];

        $page = $this->makePage($this->makePartialRequest('auth.notifications,auth.permissions,auth.message'), [
            'auth' => [
                'notifications' => new DeferProp(
                    new CallableResolver(),
                    static fn(): never => throw $exception,
                    rescue: true,
                )->merge()->once(),
                'permissions' => new DeferProp(new CallableResolver(), static fn(): array => ['admin'], rescue: true),
                'message' => new DeferProp(new CallableResolver(), static fn(): null => null, rescue: true),
            ],
        ], exceptionReporter: static function (Throwable $exception) use (&$reported): void {
            $reported[] = $exception;
        });

        $this->assertSame(['permissions' => ['admin'], 'message' => null], $page['props']['auth']);
        $this->assertSame(['auth.notifications'], $page['rescuedProps']);
        $this->assertSame([$exception], $reported);
        $this->assertArrayNotHasKey('mergeProps', $page);
        $this->assertArrayNotHasKey('onceProps', $page);
    }

    public function test_rescued_defer_prop_is_omitted_when_property_provider_throws(): void
    {
        $exception = new RuntimeException('Failed to resolve stats');
        $reported = [];

        $page = $this->makePage($this->makePartialRequest('stats'), [
            'stats' => new DeferProp(
                new CallableResolver(),
                static fn(): ProvidesInertiaPropertyInterface => new readonly class ($exception) implements ProvidesInertiaPropertyInterface {
                    public function __construct(private RuntimeException $exception) {}

                    public function toInertiaProperty(PropertyContext $prop): mixed
                    {
                        throw $this->exception;
                    }
                },
                rescue: true,
            ),
        ], exceptionReporter: static function (Throwable $exception) use (&$reported): void {
            $reported[] = $exception;
        });

        $this->assertArrayNotHasKey('stats', $page['props']);
        $this->assertSame(['stats'], $page['rescuedProps']);
        $this->assertSame([$exception], $reported);
    }

    public function test_defer_prop_without_rescue_rethrows_exception(): void
    {
        $exception = new RuntimeException('Failed to load notifications');

        $this->expectExceptionObject($exception);

        $this->makePage($this->makePartialRequest('notifications'), [
            'notifications' => new DeferProp(
                new CallableResolver(),
                static fn(): never => throw $exception,
            ),
        ], exceptionReporter: fn(Throwable $exception) => $this->fail('Non-rescued exception must propagate'));
    }

    public function test_rescued_defer_prop_returned_by_closure_is_also_omitted(): void
    {
        $exception = new RuntimeException('Failed to load notifications');
        $reported = [];

        $page = $this->makePage($this->makePartialRequest('notifications'), [
            'notifications' => static fn(): DeferProp => new DeferProp(
                new CallableResolver(),
                static fn(): never => throw $exception,
                rescue: true,
            ),
        ], exceptionReporter: static function (Throwable $exception) use (&$reported): void {
            $reported[] = $exception;
        });

        $this->assertArrayNotHasKey('notifications', $page['props']);
        $this->assertSame(['notifications'], $page['rescuedProps']);
        $this->assertSame([$exception], $reported);
    }

    public function test_rescued_props_are_reset_between_resolutions(): void
    {
        $callableResolver = new CallableResolver();
        $reported = [];
        $propsResolver = new PropsResolver(
            $callableResolver,
            new CustomPropResolver($callableResolver),
            exceptionReporter: static function (Throwable $exception) use (&$reported): void {
                $reported[] = $exception;
            },
        );

        $request = $this->makePartialRequest('notifications');
        $exception = new RuntimeException('Failed to load notifications');

        [$failedProps, $failedMetadata] = $propsResolver->resolve($request, 'TestComponent', [], [
            'notifications' => new DeferProp(
                $callableResolver,
                static fn(): never => throw $exception,
                rescue: true,
            ),
        ]);

        $this->assertSame([], $failedProps);
        $this->assertSame(['notifications'], $failedMetadata['rescuedProps']);

        [$props, $metadata] = $propsResolver->resolve($request, 'TestComponent', [], [
            'notifications' => new DeferProp($callableResolver, static fn(): array => ['message'], rescue: true),
        ]);

        $this->assertSame(['notifications' => ['message']], $props);
        $this->assertArrayNotHasKey('rescuedProps', $metadata);
        $this->assertSame([$exception], $reported);
    }

    public function test_excluded_props_are_not_resolved_on_initial_load(): void
    {
        $optionalResolved = false;
        $deferResolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'name' => 'Jonathan',
            'permissions' => new OptionalProp(new CallableResolver(), function () use (&$optionalResolved) {
                $optionalResolved = true;

                return ['admin'];
            }),
            'notifications' => new DeferProp(new CallableResolver(), function () use (&$deferResolved) {
                $deferResolved = true;

                return ['You have a new follower'];
            }),
        ]);

        $this->assertSame('Jonathan', $page['props']['name']);
        $this->assertArrayNotHasKey('permissions', $page['props']);
        $this->assertArrayNotHasKey('notifications', $page['props']);
        $this->assertFalse($optionalResolved, 'OptionalProp closure should not be resolved on initial load');
        $this->assertFalse($deferResolved, 'DeferProp closure should not be resolved on initial load');
    }

    public function test_closure_returning_optional_prop_is_excluded_from_initial_load(): void
    {
        $resolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => [
                'user' => 'Jonathan',
                'permissions' => new OptionalProp(new CallableResolver(), function () use (&$resolved) {
                    $resolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']);
        $this->assertFalse($resolved, 'OptionalProp closure should not be resolved on initial load'); // @phpstan-ignore method.impossibleType
    }

    public function test_closure_returning_defer_prop_is_excluded_from_initial_load(): void
    {
        $resolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => [
                'user' => 'Jonathan',
                'notifications' => new DeferProp(new CallableResolver(), function () use (&$resolved) {
                    $resolved = true;

                    return [];
                }),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertFalse($resolved, 'DeferProp closure should not be resolved on initial load'); // @phpstan-ignore method.impossibleType
    }

    public function test_closure_returning_merge_prop_resolves_with_metadata(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'posts' => fn() => new MergeProp(new CallableResolver(), [['id' => 1]]),
        ]);

        $this->assertSame([['id' => 1]], $page['props']['posts']);
        $this->assertSame(['posts'], $page['mergeProps']);
    }

    public function test_closure_returning_once_prop_resolves_with_metadata(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'locale' => fn() => new OnceProp(new CallableResolver(), fn() => 'en'),
        ]);

        $this->assertSame('en', $page['props']['locale']);
        $this->assertSame(['locale' => ['prop' => 'locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_closure_returning_defer_prop_collects_deferred_and_merge_metadata(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'posts' => fn() => new DeferProp(new CallableResolver(), fn() => [['id' => 1]])->merge(),
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']);
        $this->assertSame(['default' => ['posts']], $page['deferredProps']);
        $this->assertSame(['posts'], $page['mergeProps']);
    }

    public function test_nested_optional_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.permissions'), [
            'auth' => [
                'user' => 'Jonathan',
                'permissions' => new OptionalProp(new CallableResolver(), fn() => ['admin']),
            ],
        ]);

        $this->assertSame(['admin'], $page['props']['auth']['permissions']);
    }

    public function test_nested_defer_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.notifications'), [
            'auth' => [
                'user' => 'Jonathan',
                'notifications' => new DeferProp(new CallableResolver(), fn() => ['new message']),
            ],
        ]);

        $this->assertSame(['new message'], $page['props']['auth']['notifications']);
    }

    public function test_nested_always_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.user'), [
            'auth' => [
                'user' => 'Jonathan',
                'errors' => new AlwaysProp(new CallableResolver(), fn() => ['name' => 'required']),
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertSame(['name' => 'required'], $page['props']['auth']['errors']);
    }

    public function test_top_level_always_prop_is_included_when_not_requested(): void
    {
        $page = $this->makePage($this->makePartialRequest('other'), [
            'other' => 'value',
            'errors' => new AlwaysProp(new CallableResolver(), fn() => ['name' => 'required']),
        ]);

        $this->assertSame('value', $page['props']['other']);
        $this->assertSame(['name' => 'required'], $page['props']['errors']);
    }

    public function test_nested_merge_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
    }

    public function test_nested_prop_is_excluded_via_except_header(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'TestComponent')
            ->withHeader('X-Inertia-Partial-Data', 'auth')
            ->withHeader('X-Inertia-Partial-Except', 'auth.token');

        $page = $this->makePage($request, [
            'auth' => [
                'user' => 'Jonathan',
                'token' => 'secret',
            ],
        ]);

        $this->assertSame('Jonathan', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('token', $page['props']['auth']);
    }

    public function test_partial_request_for_parent_resolves_all_nested_prop_types(): void
    {
        $page = $this->makePage($this->makePartialRequest('dashboard'), [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp(new CallableResolver(), [['id' => 1]]),
                'notifications' => new DeferProp(new CallableResolver(), fn() => ['msg']),
                'settings' => new OptionalProp(new CallableResolver(), fn() => ['theme' => 'dark']),
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertSame(['msg'], $page['props']['dashboard']['notifications']);
        $this->assertSame(['theme' => 'dark'], $page['props']['dashboard']['settings']);
        $this->assertSame('en', $page['props']['dashboard']['locale']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['dashboard.locale' => ['prop' => 'dashboard.locale', 'expiresAt' => null]], $page['onceProps']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    public function test_nested_defer_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => 'Jonathan',
                'notifications' => new DeferProp(new CallableResolver(), fn() => []),
            ],
        ]);

        $this->assertSame(['default' => ['auth.notifications']], $page['deferredProps']);
    }

    public function test_nested_defer_prop_metadata_preserves_group(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'notifications' => new DeferProp(new CallableResolver(), fn() => [], 'sidebar'),
                'messages' => new DeferProp(new CallableResolver(), fn() => [], 'sidebar'),
            ],
        ]);

        $this->assertSame(['sidebar' => ['auth.notifications', 'auth.messages']], $page['deferredProps']);
    }

    public function test_closure_returning_defer_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => [
                'user' => 'Jonathan',
                'notifications' => new DeferProp(new CallableResolver(), fn() => [], 'alerts'),
            ],
        ]);

        $this->assertSame(['alerts' => ['auth.notifications']], $page['deferredProps']);
    }

    public function test_nested_merge_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    public function test_nested_prepend_merge_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]])->prepend(),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['prependProps']);
    }

    public function test_nested_deep_merge_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'settings' => [
                'preferences' => new MergeProp(new CallableResolver(), ['theme' => 'dark'])->deepMerge(),
            ],
        ]);

        $this->assertSame(['settings.preferences'], $page['deepMergeProps']);
    }

    public function test_nested_merge_prop_with_nested_path_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), ['data' => [['id' => 1]]])->append('data'),
            ],
        ]);

        $this->assertSame(['feed.posts.data'], $page['mergeProps']);
    }

    public function test_nested_merge_prop_with_match_on_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]])->matchOn('id')->deepMerge(),
            ],
        ]);

        $this->assertSame(['feed.posts'], $page['deepMergeProps']);
        $this->assertSame(['feed.posts.id'], $page['matchPropsOn']);
    }

    public function test_nested_defer_with_merge_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new DeferProp(new CallableResolver(), fn() => [['id' => 1]])->merge(),
            ],
        ]);

        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    public function test_nested_merge_metadata_is_collected_on_exact_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    public function test_nested_merge_metadata_is_collected_when_parent_is_requested(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed'), [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertSame(['feed.posts'], $page['mergeProps']);
    }

    public function test_nested_merge_prop_metadata_is_suppressed_by_reset_header(): void
    {
        $request = $this->makePartialRequest('feed.posts')
            ->withHeader('X-Inertia-Reset', 'feed.posts');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
        ]);

        $this->assertSame([['id' => 1]], $page['props']['feed']['posts']);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    public function test_nested_once_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_once_prop_with_custom_key_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en')->as('app-locale'),
            ],
        ]);

        $this->assertSame(['app-locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_once_prop_is_excluded_when_already_loaded(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Except-Once-Props', 'config.locale');

        $page = $this->makePage($request, [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
                'timezone' => 'UTC',
            ],
        ]);

        $this->assertSame('UTC', $page['props']['config']['timezone']);
        $this->assertArrayNotHasKey('locale', $page['props']['config']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_once_metadata_is_collected_on_exact_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('config.locale'), [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_once_metadata_is_collected_when_parent_is_requested(): void
    {
        $page = $this->makePage($this->makePartialRequest('config'), [
            'config' => [
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame('en', $page['props']['config']['locale']);
        $this->assertSame(['config.locale' => ['prop' => 'config.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_scroll_prop_metadata_is_collected(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new ScrollProp(
                    new CallableResolver(),
                    ['data' => [['id' => 1]]],
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertSame([
            'feed.posts' => [
                'pageName' => 'page',
                'previousPage' => null,
                'nextPage' => 2,
                'currentPage' => 1,
                'reset' => false,
            ],
        ], $page['scrollProps']);
    }

    public function test_nested_deferred_scroll_prop_is_excluded_from_initial_load(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new ScrollProp(
                    new CallableResolver(),
                    ['data' => [['id' => 1]]],
                    $this->makeScrollMetadata(),
                )->defer(),
            ],
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']['feed'] ?? []);
        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
    }

    public function test_nested_scroll_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('feed.posts'), [
            'feed' => [
                'posts' => new ScrollProp(
                    new CallableResolver(),
                    ['data' => [['id' => 1]]],
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertSame(['data' => [['id' => 1]]], $page['props']['feed']['posts']);
        $this->assertSame([
            'feed.posts' => [
                'pageName' => 'page',
                'previousPage' => null,
                'nextPage' => 2,
                'currentPage' => 1,
                'reset' => false,
            ],
        ], $page['scrollProps']);
    }

    public function test_nested_scroll_prop_reset_flag_is_set_by_reset_header(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia-Reset', 'feed.posts');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new ScrollProp(
                    new CallableResolver(),
                    ['data' => [['id' => 1]]],
                    $this->makeScrollMetadata(),
                ),
            ],
        ]);

        $this->assertTrue($page['scrollProps']['feed.posts']['reset']);
    }

    public function test_nested_defer_once_prop_suppresses_deferred_metadata_when_already_loaded(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia-Except-Once-Props', 'feed.posts');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new DeferProp(new CallableResolver(), fn() => [])->once(),
            ],
        ]);

        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    public function test_nested_defer_once_prop_includes_deferred_metadata_on_first_load(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'feed' => [
                'posts' => new DeferProp(new CallableResolver(), fn() => [])->once(),
            ],
        ]);

        $this->assertSame(['default' => ['feed.posts']], $page['deferredProps']);
        $this->assertSame(['feed.posts' => ['prop' => 'feed.posts', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_nested_props_on_non_partial_inertia_request_behave_like_initial_load(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true');

        $page = $this->makePage($request, [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp(new CallableResolver(), [['id' => 1]]),
                'notifications' => new DeferProp(new CallableResolver(), fn() => []),
                'settings' => new OptionalProp(new CallableResolver(), fn() => []),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertArrayNotHasKey('notifications', $page['props']['dashboard']);
        $this->assertArrayNotHasKey('settings', $page['props']['dashboard']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['default' => ['dashboard.notifications']], $page['deferredProps']);
    }

    public function test_except_header_suppresses_nested_merge_metadata(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'TestComponent')
            ->withHeader('X-Inertia-Partial-Data', 'feed.posts,feed.comments')
            ->withHeader('X-Inertia-Partial-Except', 'feed.posts');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
                'comments' => new MergeProp(new CallableResolver(), [['id' => 2]]),
            ],
        ]);

        $this->assertArrayNotHasKey('posts', $page['props']['feed']);
        $this->assertSame([['id' => 2]], $page['props']['feed']['comments']);
        $this->assertSame(['feed.comments'], $page['mergeProps']);
    }

    public function test_except_header_for_parent_suppresses_all_nested_metadata(): void
    {
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'TestComponent')
            ->withHeader('X-Inertia-Partial-Data', 'feed,other')
            ->withHeader('X-Inertia-Partial-Except', 'feed');

        $page = $this->makePage($request, [
            'feed' => [
                'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
            ],
            'other' => 'value',
        ]);

        $this->assertArrayNotHasKey('feed', $page['props']);
        $this->assertSame('value', $page['props']['other']);
        $this->assertArrayNotHasKey('mergeProps', $page);
    }

    public function test_deeply_nested_defer_prop_is_excluded_with_metadata(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'app' => [
                'auth' => [
                    'notifications' => new DeferProp(new CallableResolver(), fn() => [], 'alerts'),
                ],
            ],
        ]);

        $this->assertArrayNotHasKey('notifications', $page['props']['app']['auth']);
        $this->assertSame(['alerts' => ['app.auth.notifications']], $page['deferredProps']);
    }

    public function test_deeply_nested_merge_prop_metadata_uses_full_path(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'app' => [
                'feed' => [
                    'posts' => new MergeProp(new CallableResolver(), [['id' => 1]]),
                ],
            ],
        ]);

        $this->assertSame(['app.feed.posts'], $page['mergeProps']);
    }

    public function test_deeply_nested_optional_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('app.auth.permissions'), [
            'app' => [
                'auth' => [
                    'permissions' => new OptionalProp(new CallableResolver(), fn() => ['admin']),
                ],
            ],
        ]);

        $this->assertSame(['admin'], $page['props']['app']['auth']['permissions']);
    }

    public function test_multiple_nested_prop_types_are_handled_together(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'dashboard' => [
                'stats' => 'visible',
                'feed' => new MergeProp(new CallableResolver(), [['id' => 1]]),
                'notifications' => new DeferProp(new CallableResolver(), fn() => []),
                'settings' => new OptionalProp(new CallableResolver(), fn() => []),
                'locale' => new OnceProp(new CallableResolver(), fn() => 'en'),
            ],
        ]);

        $this->assertSame('visible', $page['props']['dashboard']['stats']);
        $this->assertSame([['id' => 1]], $page['props']['dashboard']['feed']);
        $this->assertSame('en', $page['props']['dashboard']['locale']);
        $this->assertArrayNotHasKey('notifications', $page['props']['dashboard']);
        $this->assertArrayNotHasKey('settings', $page['props']['dashboard']);
        $this->assertSame(['dashboard.feed'], $page['mergeProps']);
        $this->assertSame(['default' => ['dashboard.notifications']], $page['deferredProps']);
        $this->assertSame(['dashboard.locale' => ['prop' => 'dashboard.locale', 'expiresAt' => null]], $page['onceProps']);
    }

    public function test_deferred_props_at_mixed_depths_collect_correct_metadata(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'foo' => new DeferProp(new CallableResolver(), fn() => 'bar'),
            'nested' => [
                'a' => 'b',
                'c' => new DeferProp(new CallableResolver(), fn() => 'd'),
            ],
        ]);

        $this->assertSame('b', $page['props']['nested']['a']);
        $this->assertArrayNotHasKey('foo', $page['props']);
        $this->assertArrayNotHasKey('c', $page['props']['nested']);
        $this->assertSame(['default' => ['foo', 'nested.c']], $page['deferredProps']);
    }

    public function test_deferred_props_at_mixed_depths_resolve_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('foo,nested.c'), [
            'foo' => new DeferProp(new CallableResolver(), fn() => 'bar'),
            'nested' => [
                'a' => 'b',
                'c' => new DeferProp(new CallableResolver(), fn() => 'd'),
            ],
        ]);

        $this->assertSame('bar', $page['props']['foo']);
        $this->assertSame('d', $page['props']['nested']['c']);
        $this->assertArrayNotHasKey('a', $page['props']['nested']);
        $this->assertArrayNotHasKey('deferredProps', $page);
    }

    public function test_dot_notation_prop_merges_into_existing_nested_structure(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
            ],
            'auth.user.permissions' => fn() => ['edit-posts', 'delete-posts'],
        ]);

        $this->assertSame('Jonathan Reinink', $page['props']['auth']['user']['name']);
        $this->assertSame('jonathan@example.com', $page['props']['auth']['user']['email']);
        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    public function test_dot_notation_prop_merges_when_parent_is_a_closure(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
            ],
            'auth.user.permissions' => fn() => ['edit-posts', 'delete-posts'],
        ]);

        $this->assertSame('Jonathan Reinink', $page['props']['auth']['user']['name']);
        $this->assertSame('jonathan@example.com', $page['props']['auth']['user']['email']);
        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
    }

    public function test_dot_notation_optional_prop_is_excluded_from_initial_load(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'auth' => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
            ],
            'auth.user.permissions' => new OptionalProp(new CallableResolver(), fn() => ['edit-posts', 'delete-posts']),
        ]);

        $this->assertSame('Jonathan Reinink', $page['props']['auth']['user']['name']);
        $this->assertSame('jonathan@example.com', $page['props']['auth']['user']['email']);
        $this->assertArrayNotHasKey('permissions', $page['props']['auth']['user']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    public function test_dot_notation_optional_prop_is_included_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.user.permissions'), [
            'auth' => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
            ],
            'auth.user.permissions' => new OptionalProp(new CallableResolver(), fn() => ['edit-posts', 'delete-posts']),
        ]);

        $this->assertSame(['edit-posts', 'delete-posts'], $page['props']['auth']['user']['permissions']);
        $this->assertArrayNotHasKey('auth.user.permissions', $page['props']);
    }

    public function test_optional_props_inside_indexed_arrays_are_resolved_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('foos'), [
            'foos' => [
                [
                    'name' => 'First',
                    'bar' => new OptionalProp(new CallableResolver(), fn() => 'expensive-data-1'),
                ],
                [
                    'name' => 'Second',
                    'bar' => new OptionalProp(new CallableResolver(), fn() => 'expensive-data-2'),
                ],
            ],
        ]);

        $this->assertSame('First', $page['props']['foos'][0]['name']);
        $this->assertSame('expensive-data-1', $page['props']['foos'][0]['bar']);
        $this->assertSame('Second', $page['props']['foos'][1]['name']);
        $this->assertSame('expensive-data-2', $page['props']['foos'][1]['bar']);
    }

    public function test_optional_props_inside_indexed_arrays_are_excluded_from_initial_load(): void
    {
        $resolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'foos' => [
                [
                    'name' => 'First',
                    'bar' => new OptionalProp(new CallableResolver(), function () use (&$resolved) {
                        $resolved = true;

                        return 'expensive-data';
                    }),
                ],
            ],
        ]);

        $this->assertSame('First', $page['props']['foos'][0]['name']);
        $this->assertArrayNotHasKey('bar', $page['props']['foos'][0]);
        $this->assertFalse($resolved, 'OptionalProp closure should not be resolved on initial load');
    }

    public function test_deferred_props_inside_closure_are_excluded_from_initial_load(): void
    {
        $notificationsResolved = false;
        $rolesResolved = false;

        $page = $this->makePage(new ServerRequest(), [
            'auth' => fn() => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
                'notifications' => new DeferProp(new CallableResolver(), function () use (&$notificationsResolved) {
                    $notificationsResolved = true;

                    return ['You have a new follower'];
                }),
                'roles' => new DeferProp(new CallableResolver(), function () use (&$rolesResolved) {
                    $rolesResolved = true;

                    return ['admin'];
                }),
            ],
        ]);

        $this->assertSame('Jonathan Reinink', $page['props']['auth']['user']['name']);
        $this->assertArrayNotHasKey('notifications', $page['props']['auth']);
        $this->assertArrayNotHasKey('roles', $page['props']['auth']);
        $this->assertSame(['default' => ['auth.notifications', 'auth.roles']], $page['deferredProps']);
        $this->assertFalse($notificationsResolved, 'DeferProp closure should not be resolved on initial load'); // @phpstan-ignore method.impossibleType
        $this->assertFalse($rolesResolved, 'DeferProp closure should not be resolved on initial load'); // @phpstan-ignore method.impossibleType
    }

    public function test_deferred_props_inside_closure_are_resolved_on_partial_request(): void
    {
        $page = $this->makePage($this->makePartialRequest('auth.notifications,auth.roles'), [
            'auth' => fn() => [
                'user' => [
                    'name' => 'Jonathan Reinink',
                    'email' => 'jonathan@example.com',
                ],
                'notifications' => new DeferProp(new CallableResolver(), fn() => ['You have a new follower']),
                'roles' => new DeferProp(new CallableResolver(), fn() => ['admin']),
            ],
        ]);

        $this->assertSame(['You have a new follower'], $page['props']['auth']['notifications']);
        $this->assertSame(['admin'], $page['props']['auth']['roles']);
    }

    public function test_arrays_matching_callable_syntax_are_not_invoked(): void
    {
        $value = [DateTimeImmutable::class, 'getLastErrors'];

        $this->assertIsCallable($value);

        $page = $this->makePage(new ServerRequest(), [
            'config' => [
                'fields' => $value,
            ],
        ]);

        $this->assertSame($value, $page['props']['config']['fields']);
    }

    public function test_live_prop_resolves_and_adds_metadata_for_nested_paths(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'orders.status' => new LiveProp(new CallableResolver(), 'paid', 'Updated', 'orders', 250),
            'plain' => 'value',
        ]);

        $this->assertSame(['plain' => 'value', 'orders' => ['status' => 'paid']], $page['props']);
        $this->assertSame([
            'orders.status' => [
                'listeners' => [['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['Updated']]],
                'throttle' => 250,
            ],
        ], $page['liveProps']);
    }

    public function test_live_listeners_are_present_even_when_deferred_optional_or_once_props_are_omitted(): void
    {
        $callableResolver = new CallableResolver();
        $callback = static function (): never {
            throw new RuntimeException('An omitted prop must not be resolved.');
        };
        $request = new ServerRequest()
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Except-Once-Props', 'once');

        $page = $this->makePage($request, [
            'deferred' => new DeferProp($callableResolver, $callback)->live('Updated', 'orders'),
            'optional' => new OptionalProp($callableResolver, $callback)->live('Updated', 'orders'),
            'once' => new OnceProp($callableResolver, $callback)->live('Updated', 'orders'),
        ]);

        $metadata = [
            'listeners' => [['channel' => ['name' => 'orders', 'type' => 'public'], 'events' => ['Updated']]],
        ];
        $this->assertSame([], $page['props']);
        $this->assertSame(['deferred' => $metadata, 'optional' => $metadata, 'once' => $metadata], $page['liveProps']);
        $this->assertSame(['default' => ['deferred']], $page['deferredProps']);
        $this->assertArrayHasKey('once', $page['onceProps']);
    }

    public function test_partial_reload_updates_selected_listeners_and_always_props(): void
    {
        $callableResolver = new CallableResolver();
        $page = $this->makePage($this->makePartialRequest('selected'), [
            'selected' => new LiveProp($callableResolver, 1, 'SelectedChanged', 'example'),
            'ignored' => new LiveProp($callableResolver, 2, 'IgnoredChanged', 'example'),
            'always' => new AlwaysProp($callableResolver, 3)->live('AlwaysChanged', 'example'),
        ]);

        $this->assertSame(['selected' => 1, 'always' => 3], $page['props']);
        $this->assertSame(['selected', 'always'], array_keys($page['liveProps']));
        $this->assertSame(['SelectedChanged'], $page['liveProps']['selected']['listeners'][0]['events']);
        $this->assertSame(['AlwaysChanged'], $page['liveProps']['always']['listeners'][0]['events']);
    }

    public function test_children_of_resolved_parent_refresh_listeners_outside_partial_filters(): void
    {
        $page = $this->makePage($this->makePartialRequest('profile.name'), [
            'profile' => static fn(): array => [
                'name' => 'Jonathan',
                'status' => new LiveProp(new CallableResolver(), 'online', 'Updated', 'profile'),
            ],
        ]);

        $this->assertSame(['profile' => ['name' => 'Jonathan', 'status' => 'online']], $page['props']);
        $this->assertArrayHasKey('profile.status', $page['liveProps']);
    }

    public function test_live_prop_returned_by_closure_is_unwrapped(): void
    {
        $page = $this->makePage(new ServerRequest(), [
            'status' => static fn(): LiveProp => new LiveProp(new CallableResolver(), 'paid', 'Updated', 'orders'),
        ]);

        $this->assertSame('paid', $page['props']['status']);
        $this->assertArrayHasKey('status', $page['liveProps']);
    }

    public function test_live_metadata_does_not_leak_between_resolutions(): void
    {
        $callableResolver = new CallableResolver();
        $resolver = new PropsResolver($callableResolver, new CustomPropResolver($callableResolver));
        [, $metadata] = $resolver->resolve(new ServerRequest(), 'First', [], [
            'status' => new LiveProp($callableResolver, 'paid', 'Updated', 'orders'),
        ]);
        $this->assertArrayHasKey('liveProps', $metadata);

        [, $metadata] = $resolver->resolve(new ServerRequest(), 'Second', [], ['status' => 'paid']);
        $this->assertArrayNotHasKey('liveProps', $metadata);
    }

    public function test_all_prop_metadata_is_reset_between_resolutions(): void
    {
        $callableResolver = new CallableResolver();
        $resolver = new PropsResolver($callableResolver, new CustomPropResolver($callableResolver));

        [, $metadata] = $resolver->resolve(new ServerRequest(), 'First', ['auth' => ['user' => 'Ada']], [
            'deferred' => new DeferProp($callableResolver, static fn(): string => 'later'),
            'append' => new MergeProp($callableResolver, [['id' => 1]])->matchOn('id'),
            'prepend' => new MergeProp($callableResolver, [1])->prepend(),
            'deep' => new MergeProp($callableResolver, ['nested' => [1]])->deepMerge(),
            'scroll' => new ScrollProp($callableResolver, ['data' => [['id' => 1]]], $this->makeScrollMetadata()),
            'once' => new OnceProp($callableResolver, static fn(): string => 'once'),
            'live' => new LiveProp($callableResolver, 'paid', 'Updated', 'orders'),
        ]);

        foreach ([
            'sharedProps',
            'mergeProps',
            'prependProps',
            'deepMergeProps',
            'matchPropsOn',
            'deferredProps',
            'scrollProps',
            'onceProps',
            'liveProps',
        ] as $key) {
            $this->assertArrayHasKey($key, $metadata);
        }

        [$props, $metadata] = $resolver->resolve(new ServerRequest(), 'Second', [], ['plain' => 'value']);

        $this->assertSame(['plain' => 'value'], $props);
        $this->assertSame([], $metadata);
    }

    public function test_resolves_indexed_props_at_the_root(): void
    {
        $callableResolver = new CallableResolver();
        $resolver = new PropsResolver($callableResolver, new CustomPropResolver($callableResolver));

        [$props, $metadata] = $resolver->resolve(new ServerRequest(), 'Page', [], [
            new AlwaysProp($callableResolver, 'value'),
        ]);

        $this->assertSame(['value'], $props);
        $this->assertSame([], $metadata);
    }

    /**
     * Resolve the given props through the Inertia response and return the page data.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function makePage(ServerRequestInterface $request, array $props, ?Closure $exceptionReporter = null): array
    {
        $propsResolver = new PropsResolver(
            new CallableResolver(),
            new CustomPropResolver(new CallableResolver()),
            exceptionReporter: $exceptionReporter,
        );

        [$resolvedProps, $resolvedMetadata] = $propsResolver->resolve($request, 'TestComponent', [], $props);

        return array_merge(
            ['props' => $resolvedProps],
            $resolvedMetadata,
        );
    }

    /**
     * Create a partial Inertia request for the given props.
     */
    protected function makePartialRequest(string $only): ServerRequestInterface
    {
        return new ServerRequest(uri: '/')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Partial-Component', 'TestComponent')
            ->withHeader('X-Inertia-Partial-Data', $only);
    }

    /**
     * Create a scroll metadata provider for testing.
     */
    protected function makeScrollMetadata(): ProvidesScrollMetadataInterface
    {
        return new class implements ProvidesScrollMetadataInterface {
            public function getPageName(): string
            {
                return 'page';
            }

            public function getPreviousPage(): ?int
            {
                return null;
            }

            public function getNextPage(): int
            {
                return 2;
            }

            public function getCurrentPage(): int
            {
                return 1;
            }
        };
    }
}
