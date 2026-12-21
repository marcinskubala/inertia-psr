<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Broadcasting;

final readonly class Channel
{
    public function __construct(
        public string $name,
        public ChannelType $type = ChannelType::Public,
    ) {}
}
