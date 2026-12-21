<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;

class LiveProp implements SupportsLiveUpdatesInterface
{
    use HasLiveUpdatesTrait;

    /**
     * @param string|BroadcastEventInterface|array<int, string|BroadcastEventInterface>|null $on
     * @param string|Channel|array<int, string|Channel>|null $channel
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        protected mixed $value,
        string|BroadcastEventInterface|array|null $on = null,
        string|Channel|array|null $channel = null,
        ?int $throttle = null,
    ) {
        $this->live($on, $channel, $throttle);
    }

    /**
     * Resolve the property value.
     */
    public function __invoke(): mixed
    {
        return $this->callableResolver->resolve($this->value);
    }
}
