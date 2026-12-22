<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Broadcasting;

enum ChannelType: string
{
    case Public = 'public';
    case Private = 'private';
    case Presence = 'presence';
    case EncryptedPrivate = 'encrypted-private';
}
