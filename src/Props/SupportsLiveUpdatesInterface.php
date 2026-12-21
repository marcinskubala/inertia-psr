<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props;

use MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface;
use MaskuLabs\InertiaPsr\Broadcasting\Channel;

interface SupportsLiveUpdatesInterface
{
    /**
     * Mark the property as live, refreshing it when any of the events are received.
     *
     * @param string|BroadcastEventInterface|array<int, string|BroadcastEventInterface>|null $on
     * @param string|Channel|array<int, string|Channel>|null $channel
     */
    public function live(string|BroadcastEventInterface|array|null $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): static;

    public function isLive(): bool;

    /**
     * @return list<array{channel: array{name: string, type: string}, events: list<string>}>
     */
    public function liveListeners(): array;

    public function liveThrottle(): ?int;
}
