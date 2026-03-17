<?php

declare (strict_types=1);

namespace MaskuLabs\InertiaPsr\Ssr;

use function sprintf;

final class Exception extends \Exception
{
    /**
     * The SSR render failed event containing error details.
     */
    public ?RenderFailed $event = null;

    /**
     * Create a new SSR exception from a render failure.
     */
    public static function fromEvent(RenderFailed $event): self
    {
        $message = sprintf(
            'SSR render failed for component [%s]: %s',
            $event->component(),
            $event->error,
        );

        if ($event->sourceLocation !== null) {
            $message .= sprintf(' at %s', $event->sourceLocation);
        }

        $exception = new self($message);
        $exception->event = $event;

        return $exception;
    }

    /**
     * Get the component that failed to render.
     */
    public function component(): ?string
    {
        return $this->event?->component();
    }

    /**
     * Get the error type.
     */
    public function type(): ?ErrorType
    {
        return $this->event?->type;
    }

    /**
     * Get the hint for fixing the error.
     */
    public function hint(): ?string
    {
        return $this->event?->hint;
    }

    /**
     * Get the source location where the error occurred.
     */
    public function sourceLocation(): ?string
    {
        return $this->event?->sourceLocation;
    }
}
