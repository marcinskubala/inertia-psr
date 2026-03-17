<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Session;

interface SessionInterface
{
    /**
     * Write value into session.
     *
     * @param string $key Key to write value to.
     * @param mixed $value Value to write.
     */
    public function set(string $key, mixed $value): void;

    /**
     * Read value and remove it afterwards.
     *
     * @param string $key The key to pull value from.
     * @param mixed $default Default value in case there is no value with the key specified. Null by default.
     */
    public function pull(string $key, mixed $default = null): mixed;
}
