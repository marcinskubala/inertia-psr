<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Session;

use Psr\Http\Message\ServerRequestInterface;

interface PreviousLocationInterface extends SessionInterface
{
    /**
     * Retrieve the previously stored URL without removing it from the session.
     */
    public function getPreviousUrl(): ?string;

    /**
     * Store the current request's full URL and, if supported, its route name.
     */
    public function storePreviousLocation(ServerRequestInterface $request): void;
}
