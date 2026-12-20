<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Flash;

interface FlashInterface
{
    /**
     * Returns a flash message.
     *
     * @param string $key The key identifying the flash message.
     *
     * @return mixed The flash message or an array of messages.
     */
    public function get(string $key): mixed;

    /**
     * Retrieves a flash message and immediately removes it from storage.
     * Returns null if the key does not exist.
     */
    public function pull(string $key): mixed;

    /**
     * Sets a flash message.
     * A flash message will be automatically deleted after it is accessed in a request and the deletion will happen
     * in the next request.
     * If there is already an existing flash message with the same key, it will be overwritten by the new one.
     *
     * @param string $key The key identifying the flash message.
     * @param mixed $value Flash message.
     */
    public function set(string $key, mixed $value = true): void;

    /**
     * Re-flash all flash session data.
     *
     * Moves existing flash messages back to the "new" flash state so they will
     * be available during the next request instead of being discarded.
     */
    public function reflash(): void;
}
