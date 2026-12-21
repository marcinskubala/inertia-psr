<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Helper;

use BackedEnum;
use JsonSerializable;
use ReflectionClass;
use SplObjectStorage;
use stdClass;
use UnitEnum;

use function is_array;
use function is_int;
use function is_object;

final readonly class BigIntegerEncoder
{
    private const int MAX_SAFE_INTEGER = 9007199254740991;
    private const string BIG_INTEGER_KEY = '$bigint';

    /**
     * Encode integers that cannot be represented safely as JavaScript numbers.
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $values
     * @return array<TKey, mixed>
     */
    public static function encode(array $values): array
    {
        return self::encodeArray($values, new SplObjectStorage());
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, mixed> $values
     * @param SplObjectStorage<object, mixed> $ancestors
     * @return array<TKey, mixed>
     */
    private static function encodeArray(array $values, SplObjectStorage $ancestors): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = self::encodeValue($value, $ancestors);
        }

        return $values;
    }

    /**
     * @param SplObjectStorage<object, mixed> $ancestors
     */
    private static function encodeValue(mixed $value, SplObjectStorage $ancestors): mixed
    {
        if (is_int($value)) {
            return $value > self::MAX_SAFE_INTEGER || $value < -self::MAX_SAFE_INTEGER
                ? [self::BIG_INTEGER_KEY => (string) $value]
                : $value;
        }

        if (is_array($value)) {
            return self::encodeArray($value, $ancestors);
        }

        if (!is_object($value) || $ancestors->offsetExists($value)) {
            return $value;
        }

        // Track the current branch only; shared objects must be encoded in each branch.
        $ancestors->offsetSet($value);

        try {
            return self::encodeObject($value, $ancestors);
        } finally {
            $ancestors->offsetUnset($value);
        }
    }

    /**
     * @param SplObjectStorage<object, mixed> $ancestors
     */
    private static function encodeObject(object $value, SplObjectStorage $ancestors): mixed
    {
        if ($value instanceof BackedEnum) {
            return self::encodeValue($value->value, $ancestors);
        }

        // Leave non-backed enums to the JSON encoder, which cannot serialize them.
        if ($value instanceof UnitEnum) {
            return $value;
        }

        if ($value instanceof JsonSerializable) {
            return self::encodeValue($value->jsonSerialize(), $ancestors);
        }

        // Preserve the native JSON format of internal classes, such as DateTime.
        if (!self::hasPlainJsonRepresentation($value)) {
            return $value;
        }

        return (object) self::encodeArray(get_object_vars($value), $ancestors);
    }

    private static function hasPlainJsonRepresentation(object $value): bool
    {
        if ($value instanceof stdClass) {
            return true;
        }

        $class = new ReflectionClass($value);

        do {
            if ($class->isInternal()) {
                return false;
            }

            $class = $class->getParentClass();
        } while ($class !== false);

        return true;
    }
}
