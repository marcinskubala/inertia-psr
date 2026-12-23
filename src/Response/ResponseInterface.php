<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Response;

use BackedEnum;
use MaskuLabs\InertiaPsr\Property\ProvidesInertiaPropertiesInterface;
use MaskuLabs\InertiaPsr\Service\PageResolver\Page;
use UnitEnum;
use Yiisoft\Arrays\ArrayableInterface;

interface ResponseInterface extends \Psr\Http\Message\ResponseInterface
{
    /**
     * Set the root view.
     */
    public function rootView(string $rootView): ResponseInterface;

    /**
     * Add additional properties to the page.
     *
     * @param string|array<string, mixed>|ProvidesInertiaPropertiesInterface|ArrayableInterface $key
     * @param mixed $value
     * @return static
     */
    public function with(string|array|ProvidesInertiaPropertiesInterface|ArrayableInterface $key, mixed $value = null): ResponseInterface;

    /**
     * Preserve integers outside JavaScript's safe integer range as BigInt values.
     */
    public function preserveBigIntegers(bool $preserve = true): ResponseInterface;

    /**
     * Add additional data to the view.
     *
     * @param ArrayableInterface|string|array<string, mixed> $key
     * @param mixed $value
     * @return static
     */
    public function withViewData(ArrayableInterface|string|array $key, mixed $value = null): ResponseInterface;

    /**
     * Add flash data to the response.
     *
     * @param BackedEnum|UnitEnum|string|array<string, mixed> $key
     * @return $this
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null): ResponseInterface;

    /**
     * Get the page instance.
     */
    public function getPage(): Page;

    /**
     * Get the page data.
     * The page data is the data passed to the Inertia component.
     *
     * @return array<string, mixed>
     */
    public function getPageData(): array;
}
