<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Broadcasting;

/**
 * An optional contract for events that expose their broadcast name and channels.
 */
interface BroadcastEventInterface
{
    public function broadcastAs(): string;

    /**
     * @return string|Channel|list<string|Channel>
     */
    public function broadcastOn(): string|Channel|array;
}
