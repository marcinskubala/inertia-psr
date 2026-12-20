<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use BackedEnum;
use MaskuLabs\InertiaPsr\Flash\Flash;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use MaskuLabs\InertiaPsr\Service\PageResolver\PageResolverInterface;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface as PsrStreamInterface;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;

use function is_array;

/** @psalm-suppress ClassMustBeFinal */
class Response implements ResponseInterface
{
    protected ?PsrStreamInterface $stream = null;

    /**
     * The view data.
     *
     * @var array<string, mixed>
     */
    protected array $viewData = [];

    protected ?array $pageData = null;

    public function __construct(
        protected ServerRequestInterface $request,
        protected PsrResponseInterface $response,
        protected StreamFactoryInterface $streamFactory,
        protected PageResolverInterface $pageResolver,
        protected Flash $flash,
        protected Page $page,
        protected string $rootView,
    ) {}

    /**
     * @inheritDoc
     */
    public function getProtocolVersion(): string
    {
        return $this->response->getProtocolVersion();
    }

    /**
     * @inheritDoc
     */
    public function withProtocolVersion(string $version): MessageInterface
    {
        /** @var static */
        return clone($this, [
            'response' => $this->response->withProtocolVersion($version),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getHeaders(): array
    {
        return $this->response->getHeaders();
    }

    /**
     * @inheritDoc
     */
    public function hasHeader(string $name): bool
    {
        return $this->response->hasHeader($name);
    }

    /**
     * @inheritDoc
     */
    public function getHeader(string $name): array
    {
        return $this->response->getHeader($name);
    }

    /**
     * @inheritDoc
     */
    public function getHeaderLine(string $name): string
    {
        return $this->response->getHeaderLine($name);
    }

    /**
     * @inheritDoc
     */
    public function withHeader(string $name, $value): MessageInterface
    {
        /** @var static */
        return clone($this, [
            'response' => $this->response->withHeader($name, $value),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function withAddedHeader(string $name, $value): MessageInterface
    {
        /** @var static */
        return clone($this, [
            'response' => $this->response->withAddedHeader($name, $value),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function withoutHeader(string $name): MessageInterface
    {
        /** @var static */
        return clone($this, [
            'response' => $this->response->withoutHeader($name),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getBody(): PsrStreamInterface
    {
        $this->stream ??= $this->streamFactory->createStream($this->request, $this->getPageData(), $this->rootView, $this->viewData);
        return $this->stream;
    }

    /**
     * @inheritDoc
     */
    public function withBody(PsrStreamInterface $body): MessageInterface
    {
        /** @var static */
        return clone($this, [
            'stream' => $body,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getStatusCode(): int
    {
        return $this->response->getStatusCode();
    }

    /**
     * @inheritDoc
     */
    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
    {
        /** @var static */
        return clone($this, [
            'response' => $this->response->withStatus($code, $reasonPhrase),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getReasonPhrase(): string
    {
        return $this->response->getReasonPhrase();
    }

    /**
     * @inheritDoc
     */
    public function rootView(string $rootView): ResponseInterface
    {
        /** @var static */
        return clone($this, [
            'rootView' => $rootView,
            'stream' => null,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function with(string|array|ProvidesInertiaPropertiesInterface|ArrayableInterface $key, mixed $value = null): ResponseInterface
    {
        if ($key instanceof ArrayableInterface) {
            $key = $key->toArray();
        } elseif ($key instanceof ProvidesInertiaPropertiesInterface) {
            $key = [$key];
        } elseif (!is_array($key)) {
            $key = [$key => $value];
        }

        $newPage = array_merge($this->page->props, $key)
            |> $this->page->withProps(...);

        /** @var static */
        return clone($this, [
            'page' => $newPage,
            'pageData' => null,
            'stream' => null,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function preserveBigIntegers(bool $preserve = true): ResponseInterface
    {
        /** @var static */
        return clone($this, [
            'page' => $this->page->withPreserveBigIntegers($preserve),
            'pageData' => null,
            'stream' => null,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function withViewData(ArrayableInterface|array|string $key, mixed $value = null): ResponseInterface
    {
        if ($key instanceof ArrayableInterface) {
            $key = $key->toArray();
        } elseif (!is_array($key)) {
            $key = [$key => $value];
        }

        $viewData = array_merge($this->viewData, $key);

        /** @var static */
        return clone($this, [
            'viewData' => $viewData,
            'stream' => null,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null): ResponseInterface
    {
        $this->flash->flash($key, $value);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getPage(): Page
    {
        return $this->page;
    }

    /**
     * @inheritDoc
     * @psalm-suppress MixedReturnTypeCoercion
     */
    public function getPageData(): array
    {
        $this->pageData ??= $this->pageResolver->resolve($this->request, $this->page);

        return $this->pageData;
    }
}
