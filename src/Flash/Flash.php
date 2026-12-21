<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Flash;

use BackedEnum;
use MaskuLabs\InertiaPsr\Support\SessionKey;
use UnitEnum;

use function is_string;
use function is_array;
use function array_key_exists;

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

        if (!is_array($flashed)) {
            return [];
        }

        /** @var array<string, mixed> $flashed */
        return $flashed;
    }

    /**
     * Consume flash data for a page without losing it if the page is discarded.
     *
     * @return array<string, mixed>
     */
    public function pullFlashedForPage(): array
    {
        $flashed = $this->pullFlashed();

        if ($flashed !== []) {
            $this->flash->rememberPulled(SessionKey::FlashData->value, $flashed);
        }

        return $flashed;
    }

    /**
     * Restore data consumed by page resolution when that page is discarded.
     * Values subsequently flashed during the same request take precedence.
     */
    public function reflashPulled(): void
    {
        $pulled = $this->flash->pullRemembered(SessionKey::FlashData->value);

        if ($pulled === []) {
            return;
        }

        $this->flash->set(SessionKey::FlashData->value, [
            ...$pulled,
            ...$this->getFlashed(),
        ]);
    }

    /**
     * Remove the given keys without extending the life of the remaining flash data.
     *
     * @param BackedEnum|UnitEnum|string|array<int, BackedEnum|UnitEnum|string> $keys
     */
    public function forgetFlashed(BackedEnum|UnitEnum|string|array $keys): self
    {
        $flashed = $this->getFlashed();

        if ($flashed === []) {
            return $this;
        }

        foreach (is_array($keys) ? $keys : [$keys] as $key) {
            $key = match (true) {
                $key instanceof BackedEnum => $key->value,
                $key instanceof UnitEnum => $key->name,
                default => $key,
            };

            $this->forgetKey($flashed, $key);
        }

        $this->flash->replace(SessionKey::FlashData->value, $flashed);

        return $this;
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

    /**
     * An exact key takes precedence over dot notation, as in Laravel.
     *
     * @param array<array-key, mixed> $data
     */
    private function forgetKey(array &$data, string|int $key): void
    {
        if (array_key_exists($key, $data)) {
            unset($data[$key]);
            return;
        }

        $segments = explode('.', (string) $key);
        $last = array_pop($segments);
        $current = &$data;

        foreach ($segments as $segment) {
            if (!is_array($current[$segment] ?? null)) {
                return;
            }

            $current = &$current[$segment];
        }

        unset($current[$last]);
    }
}
