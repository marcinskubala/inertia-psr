<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Response;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Response\StreamFactory;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface as PsrStreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

use const JSON_THROW_ON_ERROR;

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

    public function test_default_html_template_escapes_html_tags_in_page_json(): void
    {
        $pageData = [
            'component' => 'Dashboard',
            'props' => ['message' => '</script><!--<script>', 'label' => 'Zażółć'],
        ];

        $stream = $this->createMock(StreamInterface::class);
        $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
        $psrStreamFactory
            ->expects($this->once())
            ->method('createStream')
            ->with($this->callback(function (string $html) use ($pageData): bool {
                $this->assertSame(1, substr_count($html, '</script>'));
                $this->assertSame(
                    1,
                    preg_match('~<script type="application/json" data-page="app">(.*?)</script>~s', $html, $matches),
                );
                $this->assertStringNotContainsString('<', $matches[1]);
                $this->assertStringNotContainsString('>', $matches[1]);
                $this->assertStringContainsString('\u003C', $matches[1]);
                $this->assertSame($pageData, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR));

                return true;
            }))
            ->willReturn($stream);

        $factory = new StreamFactory($psrStreamFactory);

        $this->assertSame(
            $stream,
            $factory->createStream(new ServerRequest(), $pageData, __DIR__ . '/../../src/resources/app.php', []),
        );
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

    public function test_html_stream_view_data_cannot_replace_template_path(): void
    {
        $viewPath = $this->createViewFile('<?php echo $view;');
        $otherViewPath = $this->createViewFile('<?php echo "Wrong template";');

        try {
            $stream = $this->createMock(StreamInterface::class);
            $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
            $psrStreamFactory->expects($this->once())
                ->method('createStream')
                ->with($otherViewPath)
                ->willReturn($stream);

            $factory = new StreamFactory($psrStreamFactory);

            $this->assertSame($stream, $factory->htmlStream([], $viewPath, [
                'view' => $otherViewPath,
                '__view' => $otherViewPath,
                '__params' => [],
            ]));
        } finally {
            @unlink($viewPath);
            @unlink($otherViewPath);
        }
    }

    public function test_html_stream_closes_its_buffer_when_template_throws(): void
    {
        $viewPath = $this->createViewFile('<?php echo "Partial HTML"; throw new RuntimeException("View failed");');
        $psrStreamFactory = $this->createMock(PsrStreamFactoryInterface::class);
        $psrStreamFactory->expects($this->never())->method('createStream');
        $factory = new StreamFactory($psrStreamFactory);

        $level = ob_get_level();
        ob_start();

        try {
            echo 'Outer output';

            try {
                $factory->htmlStream([], $viewPath, []);
                $this->fail('Expected view rendering to throw.');
            } catch (RuntimeException $exception) {
                $this->assertSame('View failed', $exception->getMessage());
            }

            $this->assertSame($level + 1, ob_get_level());
            $this->assertSame('Outer output', ob_get_contents());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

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
