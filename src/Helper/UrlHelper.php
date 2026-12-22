<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Helper;

use Psr\Http\Message\UriInterface;
use Uri\Rfc3986\Uri;
use Uri\WhatWg\Url;

use function in_array;

final readonly class UrlHelper
{
    /**
     * Accept root-relative paths or absolute HTTP(S) URLs on the request origin.
     *
     * The request URI must reflect the application's trusted public origin.
     * Return a validated destination or null if the URL is not local.
     */
    public static function resolveLocalUrl(?string $url, UriInterface $requestUri): ?string
    {
        if ($url === null
            || $url === ''
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $url) !== 0
        ) {
            return null;
        }

        // Preserve valid root-relative paths without requiring an absolute request URI.
        if (str_starts_with($url, '/')) {
            return Uri::parse($url) !== null ? $url : null;
        }

        $errors = [];
        $target = Url::parse($url, null, $errors);
        $originErrors = [];
        $origin = Url::parse((string) $requestUri, null, $originErrors);

        if ($target === null || $origin === null || $errors !== [] || $originErrors !== []) {
            return null;
        }

        $scheme = $target->getScheme();
        $host = $target->getAsciiHost();

        if (!in_array($scheme, ['http', 'https'], true)
            || $host === null
            || $host === ''
            || $target->getUsername() !== null
            || $target->getPassword() !== null
            || $scheme !== $origin->getScheme()
            || $host !== $origin->getAsciiHost()
        ) {
            return null;
        }

        $defaultPort = $scheme === 'https' ? 443 : 80;

        if (($target->getPort() ?? $defaultPort) !== ($origin->getPort() ?? $defaultPort)) {
            return null;
        }

        return $target->toAsciiString();
    }
}
