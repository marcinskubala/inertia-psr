<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Response;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Response\StreamFactory;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface as PsrStreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final class StreamFactoryTest extends TestCase
{
    public function test_create_stream_returns_json_stream_for_inertia_request(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true');

        $pageData = [
            'component' => 'Dashboard',
            'props' => ['message' => 'Hello'],
        ];

        $stream = $this->createMock(StreamInterface::class);

        $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
        $psrStreamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with('{"component":"Dashboard","props":{"message":"Hello"}}')
            ->willReturn($stream);

        $factory = new StreamFactory($psrStreamFactory);

        $this->assertSame(
            $stream,
            $factory->createStream($request, $pageData, '/unused/view.php', []),
        );
    }

    public function test_create_stream_returns_html_stream_for_non_inertia_request(): void
    {
        $request = new ServerRequest();

        $pageData = [
            'component' => 'Dashboard',
            'props' => ['message' => 'Hello'],
        ];

        $viewPath = $this->createViewFile(
            <<<'PHP'
<?php
echo '<h1>' . $title . '</h1>';
echo '<div>' . $page['component'] . '</div>';
echo '<p>' . $page['props']['message'] . '</p>';
PHP,
        );

        try {
            $stream = $this->createMock(StreamInterface::class);

            $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
            $psrStreamFactory
                ->expects($this->once())
                ->method('createStream')
                ->with('<h1>Welcome</h1><div>Dashboard</div><p>Hello</p>')
                ->willReturn($stream);

            $factory = new StreamFactory($psrStreamFactory);

            $this->assertSame(
                $stream,
                $factory->createStream($request, $pageData, $viewPath, ['title' => 'Welcome']),
            );
        } finally {
            @unlink($viewPath);
        }
    }

    public function test_json_stream_encodes_unicode_and_slashes_without_escaping(): void
    {
        $stream = $this->createMock(StreamInterface::class);

        $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
        $psrStreamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with('{"url":"https://example.com/żółw","label":"Zażółć gęślą jaźń"}')
            ->willReturn($stream);

        $factory = new StreamFactory($psrStreamFactory);

        $this->assertSame(
            $stream,
            $factory->jsonStream([
                'url' => 'https://example.com/żółw',
                'label' => 'Zażółć gęślą jaźń',
            ]),
        );
    }

    public function test_html_stream_passes_page_and_view_data_to_view(): void
    {
        $pageData = [
            'component' => 'Users/Index',
            'props' => [
                'users' => [
                    ['name' => 'Ada'],
                    ['name' => 'Linus'],
                ],
            ],
        ];

        $viewPath = $this->createViewFile(
            <<<'PHP'
<?php
echo $title . '|';
echo $page['component'] . '|';
echo count($page['props']['users']) . '|';
echo $page['props']['users'][0]['name'];
PHP,
        );

        try {
            $stream = $this->createMock(StreamInterface::class);

            $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
            $psrStreamFactory
                ->expects($this->once())
                ->method('createStream')
                ->with('Users|Users/Index|2|Ada')
                ->willReturn($stream);

            $factory = new StreamFactory($psrStreamFactory);

            $this->assertSame(
                $stream,
                $factory->htmlStream($pageData, $viewPath, ['title' => 'Users']),
            );
        } finally {
            @unlink($viewPath);
        }
    }

    public function test_html_stream_allows_view_data_to_override_page_variable(): void
    {
        $pageData = [
            'component' => 'Users/Index',
            'props' => [
                'users' => [
                    ['name' => 'Ada'],
                ],
            ],
        ];

        $viewPath = $this->createViewFile(
            <<<'PHP'
<?php
echo $page['component'] . '|';
echo $page['props']['users'][0]['name'];
PHP,
        );

        try {
            $stream = $this->createMock(StreamInterface::class);

            $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
            $psrStreamFactory
                ->expects($this->once())
                ->method('createStream')
                ->with('Overridden/Component|Grace')
                ->willReturn($stream);

            $factory = new StreamFactory($psrStreamFactory);

            $this->assertSame(
                $stream,
                $factory->htmlStream(
                    $pageData,
                    $viewPath,
                    [
                        'page' => [
                            'component' => 'Overridden/Component',
                            'props' => [
                                'users' => [
                                    ['name' => 'Grace'],
                                ],
                            ],
                        ],
                    ],
                ),
            );
        } finally {
            @unlink($viewPath);
        }
    }

    private function createViewFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'inertia-stream-factory-test-');

        if ($path === false) {
            $this->fail('Failed to create temporary view file.');
        }

        /** @var string $path */
        file_put_contents($path, $content);

        return $path;
    }
}
