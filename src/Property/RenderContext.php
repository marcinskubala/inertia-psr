<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Property;

use Psr\Http\Message\RequestInterface;

final readonly class RenderContext
{
    /**
     * Create a new render context instance. The render context provides
     * information about the current Inertia render operation to objects
     * implementing ProvidesInertiaProperties.
     */
    public function __construct(
        public string $component,
        public RequestInterface $request,
    ) {}
}
