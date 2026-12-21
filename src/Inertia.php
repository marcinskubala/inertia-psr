<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use LogicException;
use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Helper\UrlHelper;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Props\AlwaysProp;
use MaskuLabs\InertiaPsr\Props\DeferProp;
use MaskuLabs\InertiaPsr\Props\LiveProp;
use MaskuLabs\InertiaPsr\Props\MergeProp;
use MaskuLabs\InertiaPsr\Props\OnceProp;
use MaskuLabs\InertiaPsr\Props\OptionalProp;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ProvidesScrollMetadataInterface;
use MaskuLabs\InertiaPsr\Props\ScrollProp\ScrollProp;
use MaskuLabs\InertiaPsr\Response\ResponseFactoryInterface;
use MaskuLabs\InertiaPsr\Response\ResponseInterface;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Service\CustomPropResolver\CustomPropResolver;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PropsResolver\BroadcastPropsResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolver;
use MaskuLabs\InertiaPsr\Session\PreviousLocationInterface;
use MaskuLabs\InertiaPsr\Session\SessionInterface;
use MaskuLabs\InertiaPsr\Ssr\ConfiguresSsrRequestsInterface;
use MaskuLabs\InertiaPsr\Ssr\DisablesSsrInterface;
use MaskuLabs\InertiaPsr\Ssr\GatewayInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use Psr\Http\Message\ResponseFactoryInterface as PsrResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;
use Yiisoft\Arrays\ArrayHelper;

use function is_array;
use function is_string;

/** @psalm-suppress ClassMustBeFinal */
class Inertia implements InertiaInterface
{
    protected string $rootView = __DIR__ . '/resources/app.php';
    protected array $sharedProps = [];
    protected Closure|string|null $version = null;
    protected bool $encryptHistory = false;
    protected ?Closure $urlResolver = null;
    protected ?Closure $componentTransformer = null;

    public function __construct(
        protected ServerRequestInterface $request,
        protected PsrResponseFactoryInterface $psrResponseFactory,
        protected ResponseFactoryInterface $responseFactory,
        protected SessionInterface $session,
        protected CallableResolverInterface $callableResolver,
        protected Flash $flash,
        protected ?GatewayInterface $gateway = null,
        protected ?RequestRecorderInterface $recorder = null,
        protected bool $preserveBigIntegers = false,
        protected ?BroadcastPropsResolverInterface $broadcastPropsResolver = null,
    ) {}

    /**
     * @inheritDoc
     */
    public function setRootView(string $name): InertiaInterface
    {
        $this->rootView = $name;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function share(ProvidesInertiaPropertiesInterface|ArrayableInterface|array|string $key, mixed $value = null): InertiaInterface
    {
        if (is_array($key)) {
            $this->sharedProps = array_merge($this->sharedProps, $key);
            $this->recorder?->propsShared(array_keys($key));
        } elseif ($key instanceof ArrayableInterface) {
            $resolved = $key->toArray();
            $this->sharedProps = array_merge($this->sharedProps, $resolved);
            $this->recorder?->propsShared(array_keys($resolved));
        } elseif ($key instanceof ProvidesInertiaPropertiesInterface) {
            $this->sharedProps = array_merge($this->sharedProps, [$key]);
        } else {
            ArrayHelper::setValueByPath($this->sharedProps, $key, $value);
            $this->recorder?->propsShared([$key]);
        }
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getShared(?string $key = null, mixed $default = null): mixed
    {
        if ($key !== null) {
            return ArrayHelper::getValueByPath($this->sharedProps, $key, $default);
        }
        return $this->sharedProps;
    }

    /**
     * @inheritDoc
     */
    public function flushShared(): InertiaInterface
    {
        $this->sharedProps = [];
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function version(Closure|string|null $version): InertiaInterface
    {
        $this->version = $version;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getVersion(): string
    {
        $version = $this->version instanceof Closure
            ? ($this->version)()
            : $this->version;
        return (string) $version;
    }

    /**
     * @inheritDoc
     */
    public function resolveUrlUsing(?Closure $urlResolver = null): InertiaInterface
    {
        $this->urlResolver = $urlResolver;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function transformComponentUsing(?Closure $componentTransformer = null): InertiaInterface
    {
        $this->componentTransformer = $componentTransformer;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function clearHistory(): InertiaInterface
    {
        $this->session->set(SessionKey::ClearHistory->value, true);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function preserveFragment(): InertiaInterface
    {
        $this->session->set(SessionKey::PreserveFragment->value, true);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function encryptHistory(bool $encrypt = true): InertiaInterface
    {
        $this->encryptHistory = $encrypt;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function disableSsr(Closure|bool $condition = true): InertiaInterface
    {
        if (!$this->gateway instanceof DisablesSsrInterface) {
            throw new LogicException('The configured SSR gateway does not support disabling server-side rendering conditionally.');
        }

        $this->gateway->disable($condition);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function configureSsrRequestUsing(?Closure $callback = null): InertiaInterface
    {
        if (!$this->gateway instanceof ConfiguresSsrRequestsInterface) {
            throw new LogicException('The configured SSR gateway does not support configuring SSR requests.');
        }

        $this->gateway->configureRequestUsing($callback);
        return $this;
    }

    /**
     * Exclude the given paths from server-side rendering.
     *
     * @param  array<int, string>|string  $paths
     */
    //    public function withoutSsr(array|string $paths): void
    //    {
    //        $gateway = app(Gateway::class);
    //
    //        if (! $gateway instanceof ExcludesSsrPaths) {
    //            throw new LogicException('The configured SSR gateway does not support excluding paths from server-side rendering.');
    //        }
    //
    //        $gateway->except($paths);
    //    }

    /**
     * @inheritDoc
     */
    public function optional(Closure $callback): OptionalProp
    {
        return new OptionalProp($this->callableResolver, $callback);
    }

    /**
     * @inheritDoc
     */
    public function defer(Closure $callback, string $group = 'default', bool $rescue = false): DeferProp
    {
        return new DeferProp($this->callableResolver, $callback, $group, $rescue);
    }

    /**
     * @inheritDoc
     */
    public function merge(mixed $value): MergeProp
    {
        return new MergeProp($this->callableResolver, $value);
    }

    /**
     * @inheritDoc
     */
    public function deepMerge(mixed $value): MergeProp
    {
        return new MergeProp($this->callableResolver, $value)->deepMerge();
    }

    /**
     * @inheritDoc
     */
    public function always(mixed $value): AlwaysProp
    {
        return new AlwaysProp($this->callableResolver, $value);
    }

    /**
     * @inheritDoc
     */
    public function scroll(mixed $value, ProvidesScrollMetadataInterface|Closure $metadata, string $wrapper = 'data'): ScrollProp
    {
        return new ScrollProp($this->callableResolver, $value, $metadata, $wrapper);
    }

    /**
     * @inheritDoc
     */
    public function live(mixed $value, string|BroadcastEventInterface|array|null $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): LiveProp
    {
        return new LiveProp($this->callableResolver, $value, $on, $channel, $throttle);
    }

    /**
     * @inheritDoc
     */
    public function broadcastProps(array $props): array
    {
        $resolver = $this->broadcastPropsResolver ?? new PropsResolver(
            $this->callableResolver,
            new CustomPropResolver($this->callableResolver),
        );

        return [
            '__inertia' => [
                'props' => $resolver->resolveBroadcastProps($this->request, $props),
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function once(Closure $value): OnceProp
    {
        return new OnceProp($this->callableResolver, $value);
    }

    /**
     * @inheritDoc
     */
    public function shareOnce(string $key, Closure $callback): OnceProp
    {
        $prop = new OnceProp($this->callableResolver, $callback);
        $this->share($key, $prop);
        return $prop;
    }

    /**
     * @inheritDoc
     */
    public function render(BackedEnum|UnitEnum|string $component, ProvidesInertiaPropertiesInterface|ArrayableInterface|array $props = []): ResponseInterface
    {
        $component = $this->transformComponent($component);
        $component = $this->componentToString($component);
        $props = $this->propsToArray($props);

        $page = new Page(
            component: $component,
            shared: $this->sharedProps,
            props: $props,
            url: $this->getUrl(),
            version: $this->getVersion(),
            clearHistory: (bool) $this->session->pull(SessionKey::ClearHistory->value, false),
            encryptHistory: $this->encryptHistory,
            preserveFragment: (bool) $this->session->pull(SessionKey::PreserveFragment->value, false),
            preserveBigIntegers: $this->preserveBigIntegers,
        );
        $this->recorder?->pageRendering($page);

        return $this->responseFactory->createResponse(
            request: $this->request,
            page: $page,
            rootView: $this->rootView,
        );
    }

    /**
     * @inheritDoc
     */
    public function location(string $url): PsrResponseInterface
    {
        if ($this->request->hasHeader(Header::Inertia->value)) {
            return $this->psrResponseFactory
                ->createResponse(409)
                ->withHeader(Header::Location->value, $url);
        }
        return $this->psrResponseFactory
            ->createResponse(302)
            ->withHeader('Location', $url);
    }

    /**
     * @inheritDoc
     */
    public function flash(BackedEnum|UnitEnum|array|string $key, mixed $value = null): InertiaInterface
    {
        $this->flash->flash($key, $value);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function back(int $status = 302, array $headers = [], string|false $fallback = false): PsrResponseInterface
    {
        $requestUri = $this->request->getUri();
        $url = count($this->request->getHeader('Referer')) === 1
            ? UrlHelper::resolveLocalUrl($this->request->getHeaderLine('Referer'), $requestUri)
            : null;

        if ($url === null && $this->session instanceof PreviousLocationInterface) {
            $url = UrlHelper::resolveLocalUrl($this->session->getPreviousUrl(), $requestUri);
        }

        $url ??= $fallback !== false ? (UrlHelper::resolveLocalUrl($fallback, $requestUri) ?? '/') : '/';

        $response = $this->psrResponseFactory->createResponse($status);

        foreach ($headers as $name => $value) {
            if (strcasecmp($name, 'Location') !== 0) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response->withHeader('Location', $url);
    }

    /**
     * @inheritDoc
     */
    public function getFlashed(): array
    {
        return $this->flash->getFlashed();
    }

    /**
     * @inheritDoc
     */
    public function pullFlashed(): array
    {
        return $this->flash->pullFlashed();
    }

    /**
     * @inheritDoc
     */
    public function forgetFlashed(BackedEnum|UnitEnum|string|array $keys): InertiaInterface
    {
        $this->flash->forgetFlashed($keys);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function reflashPulled(): void
    {
        $this->flash->reflashPulled();
    }

    /**
     * @inheritDoc
     */
    public function redirect(string $url): PsrResponseInterface
    {
        return $this->psrResponseFactory
            ->createResponse(303)
            ->withHeader('Location', $url);
    }

    protected function getUrl(): string
    {
        if ($this->urlResolver === null) {
            return $this->request->getRequestTarget();
        }

        $url = ($this->urlResolver)($this->request);
        return (string) $url;
    }

    protected function transformComponent(BackedEnum|UnitEnum|string $component): BackedEnum|UnitEnum|string
    {
        if ($this->componentTransformer === null) {
            return $component;
        }

        $transformed = ($this->componentTransformer)($component) ?? $component;

        if (!is_string($transformed) && !$transformed instanceof UnitEnum) {
            throw new InvalidArgumentException('The component transformer must return a string, an enum, or null.');
        }

        return $transformed;
    }

    protected function componentToString(BackedEnum|UnitEnum|string $component): string
    {
        return match (true) {
            $component instanceof BackedEnum => (string) $component->value,
            $component instanceof UnitEnum => $component->name,
            default => $component,
        };
    }

    protected function propsToArray(ProvidesInertiaPropertiesInterface|ArrayableInterface|array $props): array
    {
        return match (true) {
            $props instanceof ProvidesInertiaPropertiesInterface => [$props],
            $props instanceof ArrayableInterface => $props->toArray(),
            default => $props,
        };
    }
}
