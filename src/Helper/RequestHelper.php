<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Helper;

use MaskuLabs\InertiaPsr\Support\Header;
use Psr\Http\Message\ServerRequestInterface;

final readonly class RequestHelper
{
    /**
     * Determine if the request is an Inertia request.
     */
    public static function isInertia(ServerRequestInterface $request): bool
    {
        return $request->hasHeader(Header::Inertia->value);
    }

    /**
     * Determine if the request is a partial request.
     */
    public static function isPartial(ServerRequestInterface $request, string $component): bool
    {
        return $request->getHeaderLine(Header::PartialComponent->value) === $component;
    }

    /**
     * Parse props from request headers.
     * @return list<string>|null
     */
    public static function parsePropsFromHeader(ServerRequestInterface $request, Header $header): ?array
    {
        $props = $request->getHeaderLine($header->value)
            |> function (string $headerLine): array {
                return explode(',', $headerLine);
            }
        |> array_filter(...)
        |> array_values(...);

        /** @var list<string> $props */
        return $props ?: null;
    }
}
