<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Flash;

use MaskuLabs\InertiaPsr\Flash\FlashInterface;

use function array_key_exists;

/**
 * Test adapter with separate session values and request-local bookkeeping.
 * Session expiration is intentionally not simulated.
 */
final class ArrayFlash implements FlashInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $pulled = [];

    /**
     * @param array<string, mixed> $values
     */
    public function __construct(
        private array $values = [],
    ) {}

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function pull(string $key): mixed
    {
        $value = $this->get($key);
        unset($this->values[$key]);

        return $value;
    }

    public function rememberPulled(string $key, array $data): void
    {
        $this->pulled[$key] = [
            ...($this->pulled[$key] ?? []),
            ...$data,
        ];
    }

    public function pullRemembered(string $key): array
    {
        $data = $this->pulled[$key] ?? [];
        unset($this->pulled[$key]);

        return $data;
    }

    public function set(string $key, mixed $value = true): void
    {
        $this->values[$key] = $value;
    }

    public function replace(string $key, mixed $value): void
    {
        if (array_key_exists($key, $this->values)) {
            $this->values[$key] = $value;
        }
    }

    public function reflash(): void {}

    public function reset(): void
    {
        $this->pulled = [];
    }
}
