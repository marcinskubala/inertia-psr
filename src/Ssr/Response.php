<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use Yiisoft\Json\Json;
use JsonException;

use function is_array;

final readonly class Response
{
    /**
     * Create a new SSR response instance.
     *
     * @param string $head HTML head content from server-side rendering
     * @param string $body HTML body content from server-side rendering
     */
    public function __construct(
        public string $head,
        public string $body,
    ) {}

    /**
     * @throws JsonException
     */
    public static function createFromServerResponse(string $response): self
    {
        /** @var array<string, mixed> $data */
        $data = Json::decode($response);

        $head = $data['head'] ?? [];
        $body = $data['body'] ?? '';

        if (! is_array($head)) {
            $head = [];
        }

        /** @var list<string> $head */
        return new self(
            implode("\n", $head),
            (string) $body,
        );
    }
}
