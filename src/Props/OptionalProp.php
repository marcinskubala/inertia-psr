<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class OptionalProp implements IgnoreFirstLoadInterface, OnceableInterface, SupportsLiveUpdatesInterface
{
    use HasLiveUpdatesTrait;
    use ResolvesOnceTrait;

    protected mixed $callback;

    /**
     * Create a new optional property instance. Optional properties are only
     * included when explicitly requested via partial reloads, reducing
     * initial payload size and improving performance.
     *
     * @param CallableResolverInterface $callableResolver Resolver used to evaluate callable props.
     * @param callable $callback The callback to resolve the property.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        callable $callback,
    ) {
        $this->callback = $callback;
    }

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->callback);
    }
}
