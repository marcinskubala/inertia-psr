<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Property;

interface ProvidesInertiaPropertyInterface
{
    /**
     * Convert the instance to an Inertia property value. This method is called
     * when the object is used as a property value in an Inertia response,
     * allowing for custom serialization.
     */
    public function toInertiaProperty(PropertyContext $prop): mixed;
}
