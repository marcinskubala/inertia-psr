# Yii 3 integration

If you are using **Yii 3**, the recommended approach is to use the dedicated Yii adapter instead of wiring `inertia-psr` manually.

`maskulabs/inertia-yii` is built on top of `maskulabs/inertia-psr` and provides the Yii-specific integration layer needed for a smoother application setup.

## Recommended package

Install:
```bash
composer require maskulabs/inertia-yii
```
Repository:

- <https://github.com/maskulabs/inertia-yii>

## Relationship between `maskulabs/inertia-yii` and `maskulabs/inertia-psr`

`maskulabs/inertia-psr` is the PSR-based foundation that implements the core server-side Inertia protocol.

`maskulabs/inertia-yii` builds on that foundation and adds the Yii-specific integration needed for real Yii 3 applications.

That means:

- `maskulabs/inertia-psr` provides the reusable PSR-first core
- `maskulabs/inertia-yii` provides the framework-specific Yii adapter layer

## Why use `maskulabs/inertia-yii`?

For Yii 3 applications, `maskulabs/inertia-yii` is usually the better choice because it can provide:

- Yii-oriented configuration
- framework-specific service wiring
- easier middleware and handler integration
- smoother session and flash integration
- conventions that better match Yii application structure

## Recommendation

For **Yii 3**, prefer `maskulabs/inertia-yii` as the primary package.

Use `maskulabs/inertia-psr` directly only if you have a specific low-level integration need and intentionally want to build the Yii wiring yourself.

When wiring `inertia-psr` directly, register `MaskuLabs\InertiaPsr\Middleware\EnsureGetOnRedirect` globally, before middleware that may return an early redirect. Your flash adapter must also implement `FlashInterface::pull()` to retrieve and immediately remove a message, `replace()` to replace an existing message without renewing its expiration, and `rememberPulled()` / `pullRemembered()` to store and retrieve raw page flash data in request-local adapter state. Use the same `FlashInterface` adapter instance for Inertia, middleware and its page/flash resolvers within the request.

The core `Flash` service is stateless. The integration owns the lifetime of the flash adapter: use a fresh adapter for every request, or clear its request-local bookkeeping with a framework-specific reset after the previous response has finished resolving and before the next request (for example, in a RoadRunner worker). Do not clear the session flash data. A reset method is not part of `FlashInterface`; concurrent requests must use distinct adapter instances.

When using a custom root view, encode the page JSON with `JSON_HEX_TAG` before embedding it in the HTML script element.

## Next step

Please refer to the adapter repository for installation instructions, configuration details, and framework-specific usage examples:

- <https://github.com/maskulabs/inertia-yii>
