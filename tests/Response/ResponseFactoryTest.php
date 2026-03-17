<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Response;

use HttpSoft\Message\ResponseFactory as PsrResponseFactory;
use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Flash\FlashInterface;
use MaskuLabs\InertiaPsr\Response\ResponseFactory;
use MaskuLabs\InertiaPsr\Response\StreamFactoryInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;

final class ResponseFactoryTest extends TestCase
{
    public function test_create_response_returns_html_response_for_non_inertia_request(): void
    {
        $request = new ServerRequest();

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $pageResolver = $this->createMock(PageResolverInterface::class);
        $flash = new Flash($this->createMock(FlashInterface::class));

        $factory = new ResponseFactory(
            new PsrResponseFactory(),
            $streamFactory,
            $pageResolver,
            $flash,
        );

        $page = new Page(
            component: 'Dashboard',
            shared: ['auth' => ['user' => 'Jonathan']],
            props: ['stats' => ['visits' => 10]],
            url: '/dashboard',
            version: 'v1',
            clearHistory: false,
            encryptHistory: false,
        );

        $response = $factory->createResponse($request, $page, '/tmp/app.php');

        $this->assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertFalse($response->hasHeader(Header::Inertia->value));
        $this->assertSame($page, $response->getPage());
    }

    public function test_create_response_returns_inertia_json_response_for_inertia_request(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true');

        $streamFactory = $this->createMock(StreamFactoryInterface::class);
        $pageResolver = $this->createMock(PageResolverInterface::class);
        $flash = new Flash($this->createMock(FlashInterface::class));

        $factory = new ResponseFactory(
            new PsrResponseFactory(),
            $streamFactory,
            $pageResolver,
            $flash,
        );

        $page = new Page(
            component: 'Users/Index',
            shared: [],
            props: ['users' => []],
            url: '/users',
            version: 'v2',
            clearHistory: false,
            encryptHistory: false,
        );

        $response = $factory->createResponse($request, $page, '/tmp/app.php');

        $this->assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('true', $response->getHeaderLine(Header::Inertia->value));
        $this->assertSame($page, $response->getPage());
    }
}
