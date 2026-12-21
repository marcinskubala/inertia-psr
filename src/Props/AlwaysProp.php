<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class AlwaysProp implements SupportsLiveUpdatesInterface
{
    use HasLiveUpdatesTrait;

    /**
     * Create a new always property instance. Always properties are included
     * in every Inertia response, even during partial reloads when only
     * specific props are requested.
     *
     * @param CallableResolverInterface $callableResolver Resolver used to evaluate callable props.
     * @param mixed $value The property value. Always included in Inertia responses, bypassing partial reload filtering.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        protected mixed $value,
    ) {}

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->value);
    }
}
