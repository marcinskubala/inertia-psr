<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Service\PageResolver;

use MaskuLabs\InertiaPsr\DevTools\RequestRecorderInterface;
use MaskuLabs\InertiaPsr\Helper\BigIntegerEncoder;
use MaskuLabs\InertiaPsr\Service\FlashResolver\FlashResolverInterface;
use MaskuLabs\InertiaPsr\Service\PropsResolver\PropsResolverInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class PageResolver implements PageResolverInterface
{
    public function __construct(
        protected PropsResolverInterface $propsResolver,
        protected FlashResolverInterface $flashResolver,
        protected ?RequestRecorderInterface $recorder = null,
    ) {}

    /**
     * @inheritDoc
     */
    public function resolve(ServerRequestInterface $request, Page $page): array
    {
        [$resolvedProps, $resolvedMetadata] = $this->propsResolver->resolve(
            request: $request,
            component: $page->component,
            shared: $page->shared,
            props: $page->props,
        );

        $result = [
            'component' => $page->component,
            'props' => $resolvedProps,
            'url' => $page->url,
            'version' => $page->version,
        ];

        if ($page->clearHistory) {
            $result['clearHistory'] = true;
        }
        if ($page->encryptHistory) {
            $result['encryptHistory'] = true;
        }
        if ($page->preserveFragment) {
            $result['preserveFragment'] = true;
        }

        if ($page->preserveBigIntegers) {
            $result['props'] = BigIntegerEncoder::encode($resolvedProps);
            $result['preserveBigIntegers'] = true;
        }

        $flashData = $this->flashResolver->resolveFlashData();
        if ($page->preserveBigIntegers) {
            $flashData = BigIntegerEncoder::encode($flashData);
        }

        $result = array_merge(
            $result,
            $resolvedMetadata,
            $flashData,
        );

        $this->recorder?->pageRendered($request, $result);

        return $result;
    }
}
