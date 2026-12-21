<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr;

use BackedEnum;
use Closure;
use CurlHandle;
use LogicException;
use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\LiveProp;
use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;

interface InertiaInterface
{
    /**
     * Set the root view template for Inertia responses. This template
     * serves as the HTML wrapper that contains the Inertia root element
     * where the frontend application will be mounted.
     */
    public function setRootView(string $name): InertiaInterface;

    /**
     * Share data across all Inertia responses. This data is automatically
     * included with every response, making it ideal for user authentication
     * state, flash messages, etc.
     *
     * @param string|array<array-key, mixed>|ArrayableInterface|ProvidesInertiaPropertiesInterface $key
     */
    public function share(string|array|ArrayableInterface|ProvidesInertiaPropertiesInterface $key, mixed $value = null): InertiaInterface;

    /**
     * Get the shared data for a given key. Returns all shared data if
     * no key is provided, or the value for a specific key with an
     * optional default fallback.
     */
    public function getShared(?string $key = null, mixed $default = null): mixed;

    /**
     * Flush all shared data.
     */
    public function flushShared(): InertiaInterface;

    /**
     * Set the asset version.
     */
    public function version(Closure|string|null $version): InertiaInterface;

    /**
     * Get the asset version.
     */
    public function getVersion(): string;

    /**
     * Set the URL resolver.
     */
    public function resolveUrlUsing(?Closure $urlResolver = null): InertiaInterface;

    /**
     * Set or reset the component transformer. The callback receives the original
     * component (string or enum) and may return a string, an enum, or null to
     * retain the original component.
     */
    public function transformComponentUsing(?Closure $componentTransformer = null): InertiaInterface;

    /**
     * Clear the browser history on the next visit.
     */
    public function clearHistory(): InertiaInterface;

    /**
     * Preserve the URL fragment across the next redirect.
     */
    public function preserveFragment(): InertiaInterface;

    /**
     * Encrypt the browser history.
     */
    public function encryptHistory(bool $encrypt = true): InertiaInterface;

    /**
     * Disable server-side rendering, optionally based on a condition.
     *
     * @throws LogicException If no compatible SSR gateway is configured.
     */
    public function disableSsr(Closure|bool $condition = true): InertiaInterface;

    /**
     * Customize outgoing SSR requests, or reset the customization with null.
     *
     * @param (Closure(CurlHandle): void)|null $callback
     * @throws LogicException If no compatible SSR gateway is configured.
     */
    public function configureSsrRequestUsing(?Closure $callback = null): InertiaInterface;

    /**
     * Create an optional property.
     */
    public function optional(Closure $callback): OptionalProp;

    /**
     * Create a deferred property.
     */
    public function defer(Closure $callback, string $group = 'default', bool $rescue = false): DeferProp;

    /**
     * Create a merge property.
     */
    public function merge(mixed $value): MergeProp;

    /**
     * Create a deep merge property.
     */
    public function deepMerge(mixed $value): MergeProp;

    /**
     * Create an always property.
     */
    public function always(mixed $value): AlwaysProp;

    /**
     * Create an scroll property.
     *
     * @template T
     *
     * @param T $value
     * @return ScrollProp<T>
     */
    public function scroll(mixed $value, ProvidesScrollMetadataInterface|Closure $metadata, string $wrapper = 'data'): ScrollProp;

    /**
     * Create a property that refreshes in response to broadcast events.
     *
     * @param string|BroadcastEventInterface|array<int, string|BroadcastEventInterface>|null $on
     * @param string|Channel|array<int, string|Channel>|null $channel
     */
    public function live(mixed $value, string|BroadcastEventInterface|array|null $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): LiveProp;

    /**
     * Resolve props to include in a broadcast payload.
     *
     * @param array<array-key, mixed> $props
     * @return array{__inertia: array{props: array<array-key, mixed>}}
     */
    public function broadcastProps(array $props): array;

    /**
     * Create an once property.
     */
    public function once(Closure $value): OnceProp;

    /**
     * Create and share an once property.
     */
    public function shareOnce(string $key, Closure $callback): OnceProp;

    /**
     * Create an Inertia response.
     *
     * @param array<array-key, mixed>|ArrayableInterface|ProvidesInertiaPropertiesInterface $props
     */
    public function render(BackedEnum|UnitEnum|string $component, array|ArrayableInterface|ProvidesInertiaPropertiesInterface $props = []): ResponseInterface;

    /**
     * Create an Inertia location response.
     */
    public function location(string $url): PsrResponseInterface;

    /**
     * Flash data to be included with the next response. Unlike regular props,
     * flash data is not persisted in the browser's history state, making it
     * ideal for one-time notifications like toasts or highlights.
     *
     * @param BackedEnum|UnitEnum|string|array<string, mixed> $key
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null): InertiaInterface;

    /**
     * Create a new redirect response to the previous local location.
     * Only root-relative URLs and absolute URLs on the request origin are accepted.
     *
     * @param  array<string, string>  $headers
     */
    public function back(int $status = 302, array $headers = [], string|false $fallback = false): PsrResponseInterface;

    /**
     * Retrieve the flashed data from the session.
     *
     * @return array<string, mixed>
     */
    public function getFlashed(): array;

    /**
     * Retrieve and remove the flashed data from the session.
     * @return array<string, mixed>
     */
    public function pullFlashed(): array;

    /**
     * Remove the given keys from the flashed data.
     * @param BackedEnum|UnitEnum|string|array<int, BackedEnum|UnitEnum|string> $keys
     */
    public function forgetFlashed(BackedEnum|UnitEnum|string|array $keys): InertiaInterface;

    /**
     * Restore flash data consumed by page resolution when the page is discarded.
     */
    public function reflashPulled(): void;

    /**
     * Redirect request inside inertia scope (internal 303 response for inertia)
     */
    public function redirect(string $url): PsrResponseInterface;
}
