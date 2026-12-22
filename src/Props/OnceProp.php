<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class OnceProp implements OnceableInterface, SupportsLiveUpdatesInterface
{
    use HasLiveUpdatesTrait;
    use ResolvesOnceTrait;

    protected mixed $callback;

    /**
     * Create a new once property instance.
     *
     * @param CallableResolverInterface $callableResolver Resolver used to evaluate callable props.
     * @param callable $callback The callback to resolve the property.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        callable $callback,
    ) {
        $this->callback = $callback;
        $this->once = true;
    }

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->callback);
    }
}
