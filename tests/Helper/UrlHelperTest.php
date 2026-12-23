<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Helper;

use HttpSoft\Message\Uri;
use MaskuLabs\InertiaPsr\Helper\UrlHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UriInterface;

final class UrlHelperTest extends TestCase
{
    #[DataProvider('localUrlCases')]
    public function test_resolve_local_url_accepts_local_urls(string $requestUrl, string $url, string $expected): void
    {
        $this->assertSame($expected, UrlHelper::resolveLocalUrl($url, new Uri($requestUrl)));
    }

    public static function localUrlCases(): array
    {
        return [
            'local path without absolute request URI' => ['/dashboard', '/users?page=2#row-1', '/users?page=2#row-1'],
            'local absolute URL' => ['https://app.example.com/dashboard', 'https://app.example.com/users?page=2#row-1', 'https://app.example.com/users?page=2#row-1'],
            'canonical host and default HTTPS port' => ['https://app.example.com/dashboard', 'https://APP.EXAMPLE.COM:443/users', 'https://app.example.com/users'],
            'explicit HTTP default port' => ['http://app.example.com:80/dashboard', 'http://app.example.com/users', 'http://app.example.com/users'],
            'explicit HTTPS default port in request' => ['https://app.example.com:443/dashboard', 'https://app.example.com/users', 'https://app.example.com/users'],
            'explicit HTTP default port in target' => ['http://app.example.com/dashboard', 'http://app.example.com:80/users', 'http://app.example.com/users'],
            'matching non-default port' => ['https://app.example.com:8443/dashboard', 'https://app.example.com:8443/users', 'https://app.example.com:8443/users'],
            'encoded path' => ['https://app.example.com/dashboard', '/users/hello%20world', '/users/hello%20world'],
            'external URL in local query' => ['https://app.example.com/dashboard', '/users?next=https%3A%2F%2Fexample.org', '/users?next=https%3A%2F%2Fexample.org'],
        ];
    }

    #[DataProvider('nonLocalUrlCases')]
    public function test_resolve_local_url_rejects_invalid_and_non_local_urls(
        ?string $url,
        string $requestUrl = 'https://app.example.com/dashboard',
    ): void {
        $this->assertNull(UrlHelper::resolveLocalUrl($url, new Uri($requestUrl)));
    }

    public static function nonLocalUrlCases(): array
    {
        return [
            'missing URL' => [null],
            'empty URL' => [''],
            'space' => ['/users/hello world'],
            'leading whitespace' => [' /users'],
            'tab' => ["/users\t"],
            'newline' => ["/\n/example.org"],
            'carriage return' => ["/users\r"],
            'NUL' => ["/users\x00"],
            'DEL' => ["/users\x7f"],
            'external host' => ['https://example.org/users'],
            'different scheme' => ['http://app.example.com/users'],
            'different port' => ['https://app.example.com:8443/users'],
            'HTTPS port below default' => ['https://app.example.com:442/users'],
            'HTTPS port above default' => ['https://app.example.com:444/users'],
            'HTTP port below default' => ['http://app.example.com:79/users', 'http://app.example.com/dashboard'],
            'HTTP port above default' => ['http://app.example.com:81/users', 'http://app.example.com/dashboard'],
            'default port with non-default request port' => ['https://app.example.com/users', 'https://app.example.com:8443/dashboard'],
            'subdomain' => ['https://other.app.example.com/users'],
            'misleading hostname' => ['https://app.example.com.example.org/users'],
            'network-path reference' => ['//example.org/users'],
            'network-path reference to same host' => ['//app.example.com/users'],
            'backslash' => ['/\\example.org/users'],
            'credentials' => ['https://user:password@app.example.com/users'],
            'username only' => ['https://user@app.example.com/users'],
            'username with empty password' => ['https://user:@app.example.com/users'],
            'password only' => ['https://:password@app.example.com/users'],
            'misleading userinfo' => ['https://app.example.com@example.org/users'],
            'non-http scheme' => ['data:text/plain,example'],
            'path-relative reference' => ['users'],
            'malformed absolute URL' => ['https:/app.example.com/users'],
            'invalid port' => ['https://app.example.com:65536/users'],
            'invalid percent encoding' => ['https://app.example.com/%ZZ'],
            'invalid relative URI' => ['/users/%ZZ'],
        ];
    }

    public function test_resolve_local_url_rejects_non_http_origin(): void
    {
        $requestUri = $this->createStub(UriInterface::class);
        $requestUri->method('__toString')
            ->willReturn('ftp://app.example.com/dashboard');

        $this->assertNull(
            UrlHelper::resolveLocalUrl('ftp://app.example.com/users', $requestUri),
        );
    }

    public function test_resolve_local_url_rejects_absolute_urls_without_an_origin(): void
    {
        $this->assertNull(UrlHelper::resolveLocalUrl('https://app.example.com/users', new Uri('/dashboard')));
    }
}
