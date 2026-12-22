# Big integers

Inertia clients supporting the BigInt protocol can receive PHP integers outside
JavaScript's safe integer range (±9,007,199,254,740,991) without losing precision.

Enable preservation for all responses by passing the named constructor argument
`preserveBigIntegers: true` to the `Inertia` service. The default is false.

Alternatively, opt in or out for a single response:

```php
return $inertia->render('Users/Show', [
    'id' => 900719925474099987,
])->preserveBigIntegers();
```

With preservation enabled globally, use `->preserveBigIntegers(false)` for a
specific response. Like other immutable response methods, this method returns
a new response. Configure it before resolving the response body or page data.

The adapter wraps unsafe integers in resolved props and flash data using the
Inertia wire format `{"$bigint":"900719925474099987"}` and includes
`preserveBigIntegers: true` in the page object. The compatible JavaScript client
revives the marker as a native `bigint`. Safe integers, numeric strings and
floating-point numbers are not converted. This does not extend PHP's own
integer range.
