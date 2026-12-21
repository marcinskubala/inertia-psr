<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Helper;

use DateTimeImmutable;
use JsonSerializable;
use MaskuLabs\InertiaPsr\Helper\BigIntegerEncoder;
use PHPUnit\Framework\TestCase;
use stdClass;

use const JSON_ERROR_RECURSION;
use const JSON_THROW_ON_ERROR;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

final class BigIntegerEncoderTest extends TestCase
{
    public function test_only_unsafe_integers_are_wrapped(): void
    {
        $values = [
            'safe' => 42,
            'maximumSafe' => 9007199254740991,
            'minimumSafe' => -9007199254740991,
            'unsafe' => 9007199254740992,
            'negativeUnsafe' => -9007199254740992,
            'maximum' => PHP_INT_MAX,
            'minimum' => PHP_INT_MIN,
            'nested' => [900719925474099987, null, true],
            'string' => '900719925474099987',
            'float' => 9007199254740992.0,
        ];

        $this->assertSame([
            'safe' => 42,
            'maximumSafe' => 9007199254740991,
            'minimumSafe' => -9007199254740991,
            'unsafe' => ['$bigint' => '9007199254740992'],
            'negativeUnsafe' => ['$bigint' => '-9007199254740992'],
            'maximum' => ['$bigint' => (string) PHP_INT_MAX],
            'minimum' => ['$bigint' => (string) PHP_INT_MIN],
            'nested' => [['$bigint' => '900719925474099987'], null, true],
            'string' => '900719925474099987',
            'float' => 9007199254740992.0,
        ], BigIntegerEncoder::encode($values));
    }

    public function test_objects_keep_their_json_representation(): void
    {
        $id = 900719925474099987;
        $plain = new readonly class ($id) {
            public function __construct(public int $id) {}
        };
        $serializable = new readonly class ($id) implements JsonSerializable {
            public function __construct(private int $id) {}

            public function jsonSerialize(): array
            {
                return ['id' => $this->id];
            }
        };
        $date = new DateTimeImmutable('2026-10-01T10:00:00+00:00');
        $derivedDate = new class ('2026-10-01T10:00:00+00:00') extends DateTimeImmutable {};

        $result = BigIntegerEncoder::encode([
            'plain' => $plain,
            'serializable' => $serializable,
            'object' => (object) [0 => $id, 1 => 'safe'],
            'date' => $date,
            'derivedDate' => $derivedDate,
            'backedEnum' => BigIntegerTestEnum::Large,
            'unitEnum' => BigIntegerTestUnitEnum::Value,
        ]);

        $marker = ['$bigint' => (string) $id];
        $this->assertInstanceOf(stdClass::class, $result['plain']);
        $this->assertSame($marker, $result['plain']->id);
        $this->assertSame($id, $plain->id);
        $this->assertSame(['id' => $marker], $result['serializable']);
        $this->assertSame('{"0":{"$bigint":"900719925474099987"},"1":"safe"}', json_encode($result['object'], JSON_THROW_ON_ERROR));
        $this->assertSame($date, $result['date']);
        $this->assertSame($derivedDate, $result['derivedDate']);
        $this->assertSame($marker, $result['backedEnum']);
        $this->assertSame(BigIntegerTestUnitEnum::Value, $result['unitEnum']);
    }

    public function test_shared_objects_are_encoded_in_every_branch_without_mutation(): void
    {
        $object = (object) ['id' => 900719925474099987];
        $result = BigIntegerEncoder::encode(['first' => $object, 'second' => $object]);

        $marker = ['$bigint' => '900719925474099987'];
        $this->assertSame($marker, $result['first']->id);
        $this->assertSame($marker, $result['second']->id);
        $this->assertSame(900719925474099987, $object->id);
    }

    public function test_recursive_object_is_left_for_the_json_encoder_to_reject(): void
    {
        $object = new stdClass();
        $object->id = 900719925474099987;
        $object->self = $object;

        $result = BigIntegerEncoder::encode(['object' => $object]);

        $this->assertSame(['$bigint' => '900719925474099987'], $result['object']->id);
        $this->assertSame($object, $result['object']->self);
        $this->assertFalse(json_encode($result));
        $this->assertSame(JSON_ERROR_RECURSION, json_last_error());
    }
}

enum BigIntegerTestEnum: int
{
    case Large = 900719925474099987;
}

enum BigIntegerTestUnitEnum
{
    case Value;
}
