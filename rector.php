<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\CodeQuality\Rector\Isset_\IssetOnPropertyObjectToPropertyExistsRector;
use Rector\Config\RectorConfig;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    ->withPhpSets(php85: true)
    ->withSets([
        SetList::CODE_QUALITY,
    ])
    ->withSkip([
        ExplicitNullableObjectInstanceRector::class,
        ReadOnlyPropertyRector::class,
        IssetOnPropertyObjectToPropertyExistsRector::class => [
            __DIR__ . '/src/Props/ScrollProp/ScrollProp.php',
        ],
        RestoreDefaultNullToNullableTypePropertyRector::class => [
            __DIR__ . '/src/Service/PropsResolver/PropsResolver.php',
        ],
        ArrayToFirstClassCallableRector::class => [
            __DIR__ . '/tests/Service/CallableResolverTest.php',
            __DIR__ . '/tests/Service/PropsResolverTest.php',
        ],
    ]);
