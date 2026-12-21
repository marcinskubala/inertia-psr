<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class DeferProp implements DeferrableInterface, IgnoreFirstLoadInterface, MergeableInterface, OnceableInterface, RescuableInterface, SupportsLiveUpdatesInterface
{
    use DefersPropsTrait;
    use MergesPropsTrait;
    use HasLiveUpdatesTrait;
    use ResolvesOnceTrait;

    protected mixed $callback;

    /**
     * Create a new deferred property instance. Deferred properties are excluded
     * from the initial page load and only evaluated when requested by the
     * frontend, improving initial page performance.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        callable $callback,
        protected ?string $group = null,
        protected bool $rescue = false,
    ) {
        $this->callback = $callback;
        $this->defer($this->group);
    }

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->callback);
    }

    /**
     * @inheritDoc
     */
    public function shouldRescue(): bool
    {
        return $this->rescue;
    }
}
