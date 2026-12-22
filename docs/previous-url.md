# Previous URL

By default, Inertia navigations do not update a server-side previous URL.
Enable the optional behavior when the application's session adapter supports it,
for example when a later redirect needs to return to the last visited page.

Implement `MaskuLabs\InertiaPsr\Session\PreviousLocationInterface` on your
existing session adapter. In addition to the existing session methods:

- `storePreviousLocation(ServerRequestInterface $request): void` stores the
  full request URL (including its query string, e.g.
  `(string) $request->getUri()`) in the session. If the framework supports a
  previous route name, the adapter can store that as well.
- `getPreviousUrl(): ?string` reads the previously stored URL without
  removing it from the session, or returns null when there is none.

Enable tracking with the named `storePreviousUrl: true` constructor
argument on `MaskuLabs\InertiaPsr\Middleware\Middleware`. The default is
false. Pass the same session service to the middleware and Inertia.
Enabling tracking without a compatible session throws a `LogicException`.

Only Inertia GET requests carrying `X-Requested-With: XMLHttpRequest` update
the location. Prefetch requests and partial reloads of the same component
are excluded. A partial request rendering a different component is treated
as navigation. Normal browser visits remain the framework's responsibility.
Framework-specific route and request checks can be added by overriding
`Middleware::shouldStoreCurrentUrl()`.

`$inertia->back()` resolves the destination in this order:

1. A valid local URL from the request's `Referer` header.
2. A valid local previous URL from the session, if the adapter supports it.
3. A valid local fallback URL, if provided.
4. `/`.

Local destinations are root-relative paths (for example `/users?page=2`) or
absolute HTTP(S) URLs with the same scheme, canonical host and effective port
as the current request. Invalid, ambiguous and cross-origin URLs are skipped.
A supplied `Location` header cannot override the validated destination.

The PSR-7 request URI must represent the trusted public origin of the application:
configure host validation and trusted reverse proxies in your framework
before invoking Inertia. If no absolute origin is available, only valid
root-relative paths are accepted. Use `location()` for an intentional external
redirect, and validate any user-supplied destination separately.

Existing implementations of `SessionInterface` continue to work unchanged.
