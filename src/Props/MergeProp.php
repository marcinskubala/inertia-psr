<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class MergeProp implements MergeableInterface, OnceableInterface
{
    use MergesPropsTrait;
    use ResolvesOnceTrait;

    /**
     * @param CallableResolverInterface $callableResolver Resolver used to evaluate callable props.
     * @param mixed $value The property value. Merged with existing client-side data during partial reloads.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        protected mixed $value,
    ) {
        $this->merge = true;
    }

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->value);
    }
}
