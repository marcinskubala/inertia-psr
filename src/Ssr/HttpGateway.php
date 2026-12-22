<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use Closure;
use CurlHandle;
use Yiisoft\Json\Json;
use JsonException;

use function is_array;

use const CURLINFO_HTTP_CODE;
use const CURLOPT_HTTPHEADER;
use const CURLOPT_POST;
use const CURLOPT_POSTFIELDS;
use const CURLOPT_RETURNTRANSFER;
use const CURLOPT_NOBODY;
use const CURLOPT_TIMEOUT;
use const CURLOPT_TIMEOUT_MS;
use const CURLOPT_URL;

/** @psalm-suppress ClassMustBeFinal */
class HttpGateway implements ConfiguresSsrRequestsInterface, DisablesSsrInterface, GatewayInterface, HasHealthCheckInterface
{
    /** @var (Closure(CurlHandle): void)|null */
    protected ?Closure $requestConfigurator = null;

    public function __construct(
        protected Closure|bool $enabled = false,
        protected bool $devMode = true,
        protected string $url = 'http://127.0.0.1:13714',
        protected ?float $timeout = null,
        protected bool $throwOnError = false,
    ) {}

    /**
     * @inheritDoc
     * @throws JsonException
     * @throws Exception
     */
    public function dispatch(array $page): ?Response
    {
        if (!$this->shouldDispatch()) {
            return null;
        }

        $payload = Json::encode($page);

        try {
            [$status, $response] = $this->requestPage($payload);

            if ($status >= 400) {
                $error = json_decode($response, true);
                /** @var array<array-key, string>|null $error */
                $error = is_array($error) ? array_filter($error, is_string(...)) : null;
                $this->handleRenderFailure($page, $error);
            }

            $result = Response::createFromServerResponse($response);

            return $result->head === '' && $result->body === '' ? null : $result;
        } catch (Exception|JsonException $exception) {
            if ($this->throwOnError) {
                throw $exception;
            }

            error_log($exception->getMessage());

            return null;
        }
    }

    /**
     * @inheritDoc
     */
    public function disable(Closure|bool $condition): void
    {
        $this->enabled = $condition instanceof Closure
            ? static fn(): bool => !$condition()
            : !$condition;
    }

    /**
     * Determine if the SSR server is healthy.
     * @throws Exception
     */
    public function isHealthy(): bool
    {
        $ch = $this->createCurlHandle();
        curl_setopt($ch, CURLOPT_URL, $this->getUrl('/health'));
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 1);
        $this->configureRequest($ch);
        curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        return $status === 200;
    }

    /**
     * @inheritDoc
     */
    public function configureRequestUsing(?Closure $callback = null): void
    {
        $this->requestConfigurator = $callback;
    }

    /**
     * Get the complete SSR URL by combining the base URL with the given path.
     */
    public function getUrl(string $path): string
    {
        $url = rtrim($this->url, '/');
        $path = ltrim($path, '/');
        return $url . '/' . $path;
    }

    /**
     * Send the encoded page to the SSR server.
     * @return array{int, string}
     * @throws Exception
     */
    protected function requestPage(string $payload): array
    {
        $path = $this->devMode ? '/__inertia_ssr' : '/render';

        $ch = $this->createCurlHandle();
        curl_setopt($ch, CURLOPT_URL, $this->getUrl($path));
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $this->configureRequest($ch);
        $response = curl_exec($ch);

        if ($response === false) {
            $error = curl_error($ch);
            $code = curl_errno($ch);
            unset($ch);
            $this->handleRequestFailure($error, $code);
        }

        /** @var int $status */
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        /** @var string $response */
        return [$status, $response];
    }

    /**
     * Apply the configured timeout and request customization.
     */
    protected function configureRequest(CurlHandle $handle): void
    {
        if ($this->timeout !== null) {
            curl_setopt($handle, CURLOPT_TIMEOUT_MS, (int) ceil($this->timeout * 1000));
        }

        if ($this->requestConfigurator !== null) {
            ($this->requestConfigurator)($handle);
        }
    }

    /**
     * Determine if the page should be dispatched to the SSR engine.
     */
    protected function shouldDispatch(): bool
    {
        return $this->enabled instanceof Closure
            ? (bool) ($this->enabled)()
            : $this->enabled;
    }

    /**
     * @throws Exception
     */
    protected function createCurlHandle(): CurlHandle
    {
        $handle = curl_init();

        if ($handle === false) {
            throw new Exception('Unable to initialize cURL handle');
        }

        return $handle;
    }

    /**
     * @throws Exception
     */
    protected function handleRequestFailure(string $error, int $code): never
    {
        throw new Exception("cURL error ($code): $error");
    }

    /**
     * Handle an SSR rendering failure.
     *
     * @param array<string, mixed> $page
     * @param array<array-key, string|null>|null $error
     *
     * @throws Exception
     */
    protected function handleRenderFailure(array $page, ?array $error): never
    {
        $event = new RenderFailed(
            page: $page,
            error: $error['error'] ?? 'Unknown SSR error',
            type: ErrorType::fromString($error['type'] ?? null),
            hint: $error['hint'] ?? null,
            browserApi: $error['browserApi'] ?? null,
            stack: $error['stack'] ?? null,
            sourceLocation: $error['sourceLocation'] ?? null,
        );
        throw Exception::fromEvent($event);
    }
}
