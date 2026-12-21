<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PropsResolver;

use Closure;
use JsonSerializable;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\Property\PropertyContext;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertyInterface;
use MaskuLabs\InertiaPsr\Property\RenderContext;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferrableInterface;
use MaskuLabs\InertiaPsr\Props\IgnoreFirstLoadInterface;
use MaskuLabs\InertiaPsr\Props\MergeableInterface;
use MaskuLabs\InertiaPsr\Props\OnceableInterface;
use MaskuLabs\InertiaPsr\Props\RescuableInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Props\SupportsLiveUpdatesInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Yiisoft\Arrays\ArrayHelper;

use function error_log;
use function in_array;
use function is_array;
use function count;
use function is_string;

class PropsResolver implements PropsResolverInterface, BroadcastPropsResolverInterface
{
    /**
     * The current request instance.
     */
    protected ServerRequestInterface $request;

    /**
     * The component being rendered.
     */
    protected string $component;

    /**
     * Whether this is a partial request for the given component.
     */
    protected bool $isPartial;

    /**
     * Whether this is an Inertia request.
     */
    protected bool $isInertia;

    /**
     * The props to include in the partial response.
     *
     * @var array<int, string>|null
     */
    protected ?array $only;

    /**
     * The props to exclude from the partial response.
     *
     * @var array<int, string>|null
     */
    protected ?array $except;

    /**
     * The props that should have their merge state reset.
     *
     * @var array<int, string>
     */
    protected array $resetProps;

    /**
     * The once-props that the client has already loaded.
     *
     * @var array<int, string>
     */
    protected array $loadedOnceProps;

    /**
     * The deferred props grouped by their defer group.
     *
     * @var array<string, array<int, string>>
     */
    protected array $deferredProps = [];

    /**
     * Property paths whose resolution errors were rescued.
     * @var list<string>
     */
    protected array $rescuedProps = [];

    /**
     * The props that should be appended to existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $mergeProps = [];

    /**
     * The props that should be prepended to existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $prependProps = [];

    /**
     * The props that should be deep merged with existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $deepMergeProps = [];

    /**
     * The key matching strategies for mergeable props.
     *
     * @var array<int, string>
     */
    protected array $matchPropsOn = [];

    /**
     * The scroll pagination metadata for each scroll prop.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $scrollProps = [];

    /**
     * The once-prop metadata for each once prop.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $onceProps = [];

    /**
     * Live listeners keyed by property path.
     *
     * @var array<string, array{listeners: list<array{channel: array{name: string, type: string}, events: list<string>}>, throttle?: int}>
     */
    protected array $liveProps = [];

    /**
     * The top-level keys of shared props.
     *
     * @var array<int, string>
     */
    protected array $sharedPropKeys = [];

    /**
     * Create a new props resolver instance.
     * @param (Closure(Throwable): void)|null $exceptionReporter Reporter for rescued exceptions. Defaults to the PHP error log.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        protected CustomPropResolverInterface $valueResolver,
        protected bool $exposeSharedPropKeys = true,
        protected ?Closure $exceptionReporter = null,
        protected ?RequestRecorderInterface $recorder = null,
    ) {}

    /**
     * @inheritDoc
     */
    public function resolve(ServerRequestInterface $request, string $component, array $shared, array $props): array
    {
        $this->request = $request;
        $this->component = $component;
        $this->init();

        $props = array_merge($this->resolveSharedProps($shared), $props);

        return [
            $this->resolveProps($this->unpackDotProps($props)),
            $this->buildMetadata(),
        ];
    }

    /**
     * @inheritDoc
     */
    public function resolveBroadcastProps(ServerRequestInterface $request, array $props): array
    {
        // A broadcast can occur inside page prop resolution. Keep its context,
        // rescued props and diagnostics independent of the page being rendered.
        $resolver = clone $this;
        $resolver->request = $request;
        $resolver->component = '';
        $resolver->rescuedProps = [];
        $resolver->recorder = null;

        return $resolver->resolveBroadcastValues($props);
    }

    /**
     * @param array<array-key, mixed> $props
     * @return array<array-key, mixed>
     */
    protected function resolveBroadcastValues(array $props, string $prefix = ''): array
    {
        $props = $this->resolvePropertyProviders($props);
        $result = [];

        foreach ($props as $key => $prop) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            $value = $this->resolveValue($prop, $path, $props);

            if ($value !== $prop && $this->isPropType($value)) {
                $value = $this->resolveValue($value, $path, $props);
            }

            if (in_array($path, $this->rescuedProps, true)) {
                continue;
            }

            $result[$key] = is_array($value)
                ? $this->resolveBroadcastValues($value, $path)
                : $value;
        }

        return $result;
    }

    protected function init(): void
    {
        $this->resetMetadata();

        $this->isPartial = RequestHelper::isPartial($this->request, $this->component);
        $this->isInertia = RequestHelper::isInertia($this->request);
        $this->only = RequestHelper::parsePropsFromHeader($this->request, Header::PartialOnly);
        $this->except = RequestHelper::parsePropsFromHeader($this->request, Header::PartialExcept);
        $this->resetProps = RequestHelper::parsePropsFromHeader($this->request, Header::Reset) ?? [];
        $this->loadedOnceProps = RequestHelper::parsePropsFromHeader($this->request, Header::ExceptOnceProps) ?? [];
    }

    protected function resetMetadata(): void
    {
        $this->deferredProps = [];
        $this->rescuedProps = [];
        $this->mergeProps = [];
        $this->prependProps = [];
        $this->deepMergeProps = [];
        $this->matchPropsOn = [];
        $this->scrollProps = [];
        $this->onceProps = [];
        $this->liveProps = [];
        $this->sharedPropKeys = [];
    }

    /**
     * Resolve shared property providers and collect shared prop keys.
     *
     * @param  array<array-key, mixed|ProvidesInertiaPropertiesInterface>  $shared
     * @return array<string, mixed>
     */
    protected function resolveSharedProps(array $shared): array
    {
        $resolved = $this->resolvePropertyProviders($shared);

        if (!$this->exposeSharedPropKeys) {
            return $resolved;
        }

        foreach (array_keys($resolved) as $key) {
            $this->sharedPropKeys[] = str_contains((string) $key, '.')
                ? strstr((string) $key, '.', true)
                : (string) $key;
        }

        $this->sharedPropKeys = array_values(array_unique($this->sharedPropKeys));

        return $resolved;
    }

    /**
     * Resolve ProvidesInertiaProperties instances into keyed props.
     *
     * @param  array<array-key, mixed>  $props
     * @return array<string, mixed>
     */
    protected function resolvePropertyProviders(array $props): array
    {
        $result = [];

        $context = new RenderContext($this->component, $this->request);

        foreach ($props as $key => $value) {
            if (is_numeric($key) && $value instanceof ProvidesInertiaPropertiesInterface) {
                foreach ($value->toInertiaProperties($context) as $propKey => $propValue) {
                    $result[$propKey] = $propValue;
                }
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Build the non-empty metadata arrays for the page response.
     *
     * @return array<string, mixed>
     */
    protected function buildMetadata(): array
    {
        return array_filter([
            'sharedProps' => $this->sharedPropKeys,
            'mergeProps' => $this->mergeProps,
            'prependProps' => $this->prependProps,
            'deepMergeProps' => $this->deepMergeProps,
            'matchPropsOn' => $this->matchPropsOn,
            'deferredProps' => $this->deferredProps,
            'rescuedProps' => $this->rescuedProps,
            'scrollProps' => $this->scrollProps,
            'onceProps' => $this->onceProps,
            'liveProps' => $this->liveProps,
        ], fn($value) => count($value) > 0);
    }

    /**
     * Recursively resolve the props tree, collecting metadata along the way.
     *
     * @param  array<array-key, mixed>  $props
     * @return array<string, mixed>
     */
    protected function resolveProps(array $props, string $prefix = '', bool $parentWasResolved = false): array
    {
        $props = $this->resolvePropertyProviders($props);
        $result = [];

        foreach ($props as $key => $value) {
            $path = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            $prop = $value;

            // On partial requests, we only include props that match the paths
            // specified in the request headers. AlwaysProp instances and the
            // children of already-resolved values bypass this filter.
            if (! $this->shouldIncludeInPartialResponse($prop, $path, $parentWasResolved)) {
                continue;
            }

            // On initial page loads, certain prop types (e.g. DeferProp,
            // OptionalProp) are excluded before resolution to avoid
            // executing their closures unnecessarily.
            if (! $this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                continue;
            }

            $value = $this->resolveValue($prop, $path, $props);

            // A closure may return a prop type instead of a plain value. When
            // this happens, we unwrap it one more level so the prop type can
            // participate in filtering and metadata collection below.
            if ($value !== $prop && $this->isPropType($value)) {
                $prop = $value;

                // Check again after unwrapping: the resolved prop type may
                // itself need to be excluded from the initial response.
                if (! $this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                    continue;
                }

                $value = $this->resolveValue($prop, $path, $props);
            }

            if (in_array($path, $this->rescuedProps, true)) {
                $this->recorder?->propRescued((string) $path, $prop);
                continue;
            }

            $this->collectMetadata($prop, $path);
            if ($prop instanceof SupportsLiveUpdatesInterface && $prop->isLive()) {
                $this->collectLiveMetadata($path, $prop, $parentWasResolved);
            }
            $this->recorder?->propResolved((string) $path, $prop);

            // When the resolved value is an array, we recurse into it. If the
            // original prop was not already an array (e.g. a closure that
            // returned one), its children bypass partial filtering.
            $result[$key] = is_array($value)
                ? $this->resolveProps($value, $path, $parentWasResolved || ! is_array($prop))
                : $value;
        }

        return $result;
    }

    /**
     * Determine if a prop should be included in a partial response. AlwaysProp
     * and children of already-resolved values bypass partial filtering.
     */
    protected function shouldIncludeInPartialResponse(mixed $prop, string $path, bool $parentWasResolved): bool
    {
        if (! $this->isPartial || $this->bypassesPartialFiltering($prop, $parentWasResolved)) {
            return true;
        }

        return $this->pathMatchesPartialRequest($path);
    }

    /**
     * Determine whether a prop resolves independently of partial filters.
     */
    protected function bypassesPartialFiltering(mixed $prop, bool $parentWasResolved): bool
    {
        return $prop instanceof AlwaysProp || $parentWasResolved;
    }

    /**
     * Determine if the given path matches the current partial request using
     * bidirectional prefix matching on the only/except headers.
     */
    protected function pathMatchesPartialRequest(string $path): bool
    {
        if ($this->only !== null && ! $this->matchesOnly($path) && ! $this->leadsToOnly($path)) {
            return false;
        }

        if ($this->except !== null && $this->matchesExcept($path)) {
            return false;
        }

        return true;
    }

    /**
     * Determine if a prop should be excluded from the initial page response.
     * Each exclusion type collects its metadata before the prop is removed.
     */
    protected function excludeFromInitialResponse(mixed $prop, string $path): bool
    {
        if ($prop instanceof SupportsLiveUpdatesInterface && $prop->isLive()) {
            $this->collectLiveMetadata($path, $prop, false);
        }

        // OptionalProp and DeferProp implement IgnoreFirstLoad and are never
        // sent on the initial page load. They still contribute deferred,
        // merge, and once metadata for the client to act on.
        if ($prop instanceof IgnoreFirstLoadInterface) {
            return $this->excludeIgnoredProp($prop, $path);
        }

        // ScrollProp and other Deferrable types may be configured to defer
        // their initial load. They contribute deferred-group and merge
        // metadata so the client knows to request them separately.
        if ($prop instanceof DeferrableInterface && $prop->shouldDefer()) {
            return $this->excludeDeferredProp($prop, $path);
        }

        // Once-props that the client has already loaded are excluded on
        // subsequent Inertia visits to avoid sending duplicate data.
        // The client tracks loaded once-props via the except-once header.
        if ($this->isInertia && $this->wasAlreadyLoadedByClient($prop, $path)) {
            return $this->excludeAlreadyLoadedProp($prop, $path);
        }

        return false;
    }

    /**
     * Exclude an IgnoreFirstLoad prop from the initial response while
     * collecting its deferred, merge, and once metadata.
     */
    protected function excludeIgnoredProp(mixed $prop, string $path): bool
    {
        if ($prop instanceof DeferrableInterface && $prop->shouldDefer()
            && ! $this->wasAlreadyLoadedByClient($prop, $path)) {
            $this->collectDeferredPropMetadata($path, $prop);
        }

        if ($prop instanceof MergeableInterface && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        if ($prop instanceof OnceableInterface && $prop->shouldResolveOnce()) {
            $this->collectOnceMetadata($path, $prop);
        }

        return true;
    }

    /**
     * Exclude a deferred prop from the initial response while
     * collecting its deferred-group and merge metadata.
     */
    protected function excludeDeferredProp(DeferrableInterface $prop, string $path): bool
    {
        $this->collectDeferredPropMetadata($path, $prop);

        if ($prop instanceof MergeableInterface && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        return true;
    }

    /**
     * Exclude a once-prop that the client has already loaded while
     * preserving its once metadata for the client.
     */
    protected function excludeAlreadyLoadedProp(mixed $prop, string $path): bool
    {
        $this->collectOnceMetadata($path, $prop);

        return true;
    }

    /**
     * Determine if a once-prop has already been loaded by the client.
     */
    protected function wasAlreadyLoadedByClient(mixed $prop, string $path): bool
    {
        return $prop instanceof OnceableInterface
            && $prop->shouldResolveOnce()
            && ! $prop->shouldBeRefreshed()
            && in_array($prop->getKey() ?? $path, $this->loadedOnceProps);
    }

    /**
     * Resolve a single prop value through the resolution pipeline.
     *
     * @param  array<string, mixed>  $siblings
     */
    protected function resolveValue(mixed $value, string $path, array $siblings): mixed
    {
        if ($value instanceof ScrollProp) {
            $value->configureMergeIntent($this->request);
        }

        $shouldRescue = $value instanceof RescuableInterface && $value->shouldRescue();

        try {
            $value = $this->callableResolver->resolve($value);

            if ($value instanceof ProvidesInertiaPropertyInterface) {
                $value = $value->toInertiaProperty(new PropertyContext($path, $siblings, $this->request));
            }

            $value = $this->valueResolver->resolve($value);

            return $value instanceof JsonSerializable ? $value->jsonSerialize() : $value;
        } catch (Throwable $exception) {
            if (!$shouldRescue) {
                throw $exception;
            }

            $this->reportRescuedException($exception);
            $this->rescuedProps[] = $path;

            return null;
        }
    }

    /**
     * Report a rescued exception without exposing it in the page response.
     */
    protected function reportRescuedException(Throwable $exception): void
    {
        if ($this->exceptionReporter !== null) {
            ($this->exceptionReporter)($exception);
            return;
        }

        error_log((string) $exception);
    }

    /**
     * Determine if the value is a prop type that requires
     * further filtering or metadata collection.
     */
    protected function isPropType(mixed $value): bool
    {
        return $value instanceof AlwaysProp
            || $value instanceof DeferrableInterface
            || $value instanceof IgnoreFirstLoadInterface
            || $value instanceof MergeableInterface
            || $value instanceof OnceableInterface
            || $value instanceof SupportsLiveUpdatesInterface;
    }

    /**
     * Collect metadata for a prop that will be included in the response.
     */
    protected function collectMetadata(mixed $prop, string $path): void
    {
        if ($prop instanceof MergeableInterface && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        if ($prop instanceof ScrollProp) {
            $this->collectScrollMetadata($path, $prop);
        }

        if ($prop instanceof OnceableInterface && $prop->shouldResolveOnce()) {
            $this->collectOnceMetadata($path, $prop);
        }
    }

    /**
     * Collect the deferred prop and its group.
     */
    protected function collectDeferredPropMetadata(string $path, DeferrableInterface $prop): void
    {
        $this->deferredProps[$prop->group()][] = $path;
    }

    /**
     * Collect the merge strategy for a mergeable prop.
     */
    protected function collectMergeableMetadata(string $path, MergeableInterface $prop): void
    {
        if (in_array($path, $this->resetProps)) {
            return;
        }

        if ($this->isPartial && ! $this->isIncludedInPartialMetadata($path)) {
            return;
        }

        if ($prop->shouldDeepMerge()) {
            $this->deepMergeProps[] = $path;
        } elseif ($prop->appendsAtRoot()) {
            $this->mergeProps[] = $path;
        } elseif ($prop->prependsAtRoot()) {
            $this->prependProps[] = $path;
        } else {
            foreach ($prop->appendsAtPaths() as $appendPath) {
                $this->mergeProps[] = "{$path}.{$appendPath}";
            }
            foreach ($prop->prependsAtPaths() as $prependPath) {
                $this->prependProps[] = "{$path}.{$prependPath}";
            }
        }

        foreach ($prop->matchesOn() as $strategy) {
            $this->matchPropsOn[] = "{$path}.{$strategy}";
        }
    }

    /**
     * Collect scroll pagination metadata.
     *
     * @param  ScrollProp<mixed>  $prop
     */
    protected function collectScrollMetadata(string $path, ScrollProp $prop): void
    {
        $this->scrollProps[$path] = [
            ...$prop->metadata(),
            'reset' => in_array($path, $this->resetProps),
        ];
    }

    /**
     * Collect once-prop metadata.
     */
    protected function collectOnceMetadata(string $path, mixed $prop): void
    {
        if (! $prop instanceof OnceableInterface || ! $prop->shouldResolveOnce()) {
            return;
        }

        if ($this->isPartial && ! $this->isIncludedInPartialMetadata($path)) {
            return;
        }

        $this->onceProps[$prop->getKey() ?? $path] = [
            'prop' => $path,
            'expiresAt' => $prop->expiresAt(),
        ];
    }

    /**
     * Include listeners for live props, including those that bypass partial filters.
     */
    protected function collectLiveMetadata(string $path, SupportsLiveUpdatesInterface $prop, bool $parentWasResolved): void
    {
        if ($this->isPartial
            && !$this->bypassesPartialFiltering($prop, $parentWasResolved)
            && !$this->isIncludedInPartialMetadata($path)) {
            return;
        }

        $this->liveProps[$path] = ['listeners' => $prop->liveListeners()];

        if (($throttle = $prop->liveThrottle()) !== null) {
            $this->liveProps[$path]['throttle'] = $throttle;
        }
    }

    /**
     * Determine if the path should contribute metadata during a partial request.
     */
    protected function isIncludedInPartialMetadata(string $path): bool
    {
        if ($this->only !== null && ! $this->matchesOnly($path)) {
            return false;
        }

        if ($this->except !== null && $this->matchesExcept($path)) {
            return false;
        }

        return true;
    }

    /**
     * Determine if the path matches or is a descendant of an "only" filter path.
     */
    protected function matchesOnly(string $path): bool
    {
        foreach ($this->only as $onlyPath) {
            if ($path === $onlyPath || str_starts_with($path, "{$onlyPath}.")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the path is an ancestor of an "only" filter path.
     */
    protected function leadsToOnly(string $path): bool
    {
        foreach ($this->only as $onlyPath) {
            if (str_starts_with($onlyPath, "{$path}.")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the path matches or is a descendant of an "except" filter path.
     */
    protected function matchesExcept(string $path): bool
    {
        foreach ($this->except as $exceptPath) {
            if ($path === $exceptPath || str_starts_with($path, "{$exceptPath}.")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Unpack top-level dot-notation keys into nested arrays.
     *
     * @param  array<array-key, mixed>  $props
     * @return array<array-key, mixed>
     */
    protected function unpackDotProps(array $props): array
    {
        foreach ($props as $key => $value) {
            if (! is_string($key) || ! str_contains($key, '.')) {
                continue;
            }

            $value = $this->valueResolver->resolve($value);
            //            if ($value instanceof Closure) {
            //                $value = App::call($value);
            //            }
            //            if ($value instanceof Arrayable) {
            //                $value = $value->toArray();
            //            }

            $this->ensurePathIsTraversable($props, $key);
            ArrayHelper::setValueByPath($props, $key, $value);
            unset($props[$key]);
        }

        return $props;
    }

    /**
     * Resolve closures and Arrayable values along the intermediate segments
     * of a dot-notation path so that ArrayHelper::setValueByPath can nest into them.
     *
     * @param  array<array-key, mixed>  $props
     */
    protected function ensurePathIsTraversable(array &$props, string $dotKey): void
    {
        $segments = explode('.', $dotKey);
        array_pop($segments);

        $current = &$props;

        foreach ($segments as $segment) {
            if (! isset($current[$segment])) {
                return;
            }

            $current[$segment] = $this->valueResolver->resolve($current[$segment]);
            //            if ($current[$segment] instanceof Closure) {
            //                $current[$segment] = App::call($current[$segment]);
            //            }
            //            if ($current[$segment] instanceof Arrayable) {
            //                $current[$segment] = $current[$segment]->toArray();
            //            }

            if (! is_array($current[$segment])) {
                return;
            }

            $current = &$current[$segment];
        }
    }
}
