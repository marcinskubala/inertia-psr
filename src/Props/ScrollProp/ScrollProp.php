<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Props\ScrollProp;

use Closure;
use MaskuLabs\InertiaPsr\Props\DeferrableInterface;
use MaskuLabs\InertiaPsr\Props\DefersPropsTrait;
use MaskuLabs\InertiaPsr\Props\MergeableInterface;
use MaskuLabs\InertiaPsr\Props\MergesPropsTrait;
use MaskuLabs\InertiaPsr\Service\CallableResolver\CallableResolverInterface;
use MaskuLabs\InertiaPsr\Support\Header;

use Psr\Http\Message\ServerRequestInterface;

use function call_user_func;

/**
 * Represents a paginated property that can be merged during partial reloads.
 *
 * This class provides functionality for handling pagination data with merge capabilities,
 * allowing paginated content to be appended or prepended during client-side navigation.
 *
 * @template T
 */
class ScrollProp implements DeferrableInterface, MergeableInterface
{
    use DefersPropsTrait;
    use MergesPropsTrait;

    /**
     * The resolved property value.
     *
     * @var T
     */
    protected mixed $resolved;

    /**
     * Create a new merge property instance. Merge properties are combined
     * with existing client-side data during partial reloads instead of
     * completely replacing the property value.
     *
     * @param CallableResolverInterface $callableResolver Resolver used to evaluate callable props.
     * @param T $value The property value. Merged with existing client-side data during partial reloads.
     * @param ProvidesScrollMetadataInterface|Closure $metadata The scroll metadata provider.
     * @param string $wrapper The wrapper key for the data array.
     */
    public function __construct(
        protected CallableResolverInterface $callableResolver,
        protected mixed $value,
        protected ProvidesScrollMetadataInterface|Closure $metadata,
        protected string $wrapper = 'data',
    ) {
        $this->merge = true;
    }

    /**
     * Resolve the property value.
     *
     * @return T
     */
    public function __invoke(): mixed
    {
        if (!isset($this->resolved)) {
            $this->resolved = $this->callableResolver->resolve($this->value);
        }

        return $this->resolved;
    }

    /**
     * Configure the merge strategy based on the infinite scroll merge intent header.
     *
     * The frontend InfiniteScroll component sends its merge intent directly,
     * eliminating the need for direction-based logic on the backend.
     */
    public function configureMergeIntent(?ServerRequestInterface $request = null): static
    {
        if ($request === null) {
            return $this->append($this->wrapper);
        }
        $header = $request->getHeader(Header::InfiniteScrollMergeIntent->value);
        return array_first($header) === 'prepend'
            ? $this->prepend($this->wrapper)
            : $this->append($this->wrapper);
    }

    /**
     * Get the pagination meta information.
     *
     * @return array{pageName: string, previousPage: int|string|null, nextPage: int|string|null, currentPage: int|string|null}
     */
    public function metadata(): array
    {
        $metadataProvider = $this->resolveMetadataProvider();

        return [
            'pageName' => $metadataProvider->getPageName(),
            'previousPage' => $metadataProvider->getPreviousPage(),
            'nextPage' => $metadataProvider->getNextPage(),
            'currentPage' => $metadataProvider->getCurrentPage(),
        ];
    }

    /**
     * Resolve the scroll metadata provider.
     */
    protected function resolveMetadataProvider(): ProvidesScrollMetadataInterface
    {
        if ($this->metadata instanceof ProvidesScrollMetadataInterface) {
            return $this->metadata;
        }

        $value = $this();

        return call_user_func($this->metadata, $value);
    }
}
