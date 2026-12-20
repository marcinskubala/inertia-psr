<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Flash;

use BackedEnum;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use UnitEnum;

use function is_string;
use function is_array;

final readonly class Flash
{
    public function __construct(
        private FlashInterface $flash,
    ) {}

    /**
     * Retrieve the flashed data from the session.
     *
     * @return array<string, mixed>
     */
    public function getFlashed(): array
    {
        $flashed = $this->flash->get(SessionKey::FlashData->value);

        if (! is_array($flashed)) {
            return [];
        }

        /** @var array<string, mixed> $flashed */
        return $flashed;
    }

    /**
     * Retrieve and remove the flashed data from the session.
     * @return array<string, mixed>
     */
    public function pullFlashed(): array
    {
        $flashed = $this->flash->pull(SessionKey::FlashData->value);

        if (! is_array($flashed)) {
            return [];
        }

        /** @var array<string, mixed> $flashed */
        return $flashed;
    }

    /**
     * Flash data to be included with the next response. Unlike regular props,
     * flash data is not persisted in the browser's history state, making it
     * ideal for one-time notifications like toasts or highlights.
     *
     * @param BackedEnum|UnitEnum|string|array<string, mixed> $key
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null): self
    {
        $flash = match (true) {
            $key instanceof BackedEnum => [$key->value => $value],
            $key instanceof UnitEnum => [$key->name => $value],
            is_string($key) => [$key => $value],
            default => $key,
        };

        $this->flash->set(
            SessionKey::FlashData->value,
            [
                ...$this->getFlashed(),
                ...$flash,
            ],
        );

        return $this;
    }
}
