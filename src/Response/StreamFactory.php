<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Json\Json;
use Psr\Http\Message\StreamFactoryInterface as PsrStreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use JsonException;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const EXTR_SKIP;

final class StreamFactory implements StreamFactoryInterface
{
    public function __construct(
        protected PsrStreamFactoryInterface $psrStreamFactory,
    ) {}

    /**
     * @throws JsonException
     */
    public function createStream(ServerRequestInterface $request, array $pageData, string $rootView, array $viewData): StreamInterface
    {
        if (RequestHelper::isInertia($request)) {
            return $this->jsonStream($pageData);
        }
        return $this->htmlStream($pageData, $rootView, $viewData);
    }

    /**
     * @throws JsonException
     */
    public function jsonStream(array $data): StreamInterface
    {
        return $this->psrStreamFactory->createStream(
            Json::encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * @psalm-suppress UnresolvableInclude
     */
    public function htmlStream(array $pageData, string $view, array $viewData): StreamInterface
    {
        $params = $viewData + ['page' => $pageData];
        $params['ssrResponse'] ??= null;

        ob_start();

        try {
            (static function (string $__view, array $__params): void {
                extract($__params, EXTR_SKIP);
                include $__view;
            })($view, $params);

            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return $this->psrStreamFactory->createStream(
            (string) $html,
        );
    }
}
