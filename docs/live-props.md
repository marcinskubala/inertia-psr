# Live props

Live props refresh when the Inertia client receives a matching broadcast event.
The PSR adapter declares the listeners and prepares prop values; it does not
publish events, configure the frontend broadcast client or authorize channels.
Use a frontend adapter supporting Inertia's live-props protocol
and configure its broadcasting integration for your application.

## Refreshing props

Pass a broadcast event name and channel when creating a live prop:

```php
return $inertia->render('Orders/Index', [
    'orders' => $inertia->live(
        fn() => $repository->findAll(),
        on: 'OrdersUpdated',
        channel: 'orders',
        throttle: 500,
    ),
]);
```

The client can partially reload the prop when it receives the event. Throttle
is optional and is expressed in milliseconds. Use arrays to listen for
multiple events or channels.

Live listeners can also be added to deferred, optional, once and always props:

```php
$inertia->defer(fn() => $repository->findAll())
    ->live('OrdersUpdated', channel: 'orders');
```

A live prop cannot be a merge prop.

## Channels and event objects

String channels are public. For other channel types, use the channel descriptor
with the logical channel name (without a transport-specific prefix):

```php
use MaskuLabs\InertiaPsr\Broadcasting\Channel;
use MaskuLabs\InertiaPsr\Broadcasting\ChannelType;

$inertia->live(
    fn() => $repository->findById($id),
    on: 'OrderUpdated',
    channel: new Channel("orders.{$id}", ChannelType::Private),
);
```

The supported types are public, private, presence and encrypted-private.
Channel authorization is the application's responsibility.

To infer an event name and its channels, implement
`MaskuLabs\InertiaPsr\Broadcasting\BroadcastEventInterface` on your event object.
The `broadcastAs()` and `broadcastOn()` methods supply the broadcast name and
one or more channels. Pass the object as `on`, or its class name when the
information can be obtained without invoking the constructor. An explicit
`channel` overrides inferred channels for that declaration. Strings not
implementing this contract are treated as literal event names.

## Broadcasting updated values

When the event itself contains the new values, the client can update its props
without requesting a partial reload. Prepare the payload for your broadcaster:

```php
$payload = $inertia->broadcastProps([
    'order.status' => 'paid',
]);
```

The result is `['__inertia' => ['props' => ['order.status' => 'paid']]]`.
The method resolves prop values, including closures and prop providers, without
applying page filters. Dot-path keys are preserved. It does not publish the
payload; include it in the event data sent to the subscribed channel.

Only broadcast data that every authorized subscriber is permitted to receive.
Use a normal refresh event instead if each client needs differently authorized
or personalized values.

If the application configures its own prop resolver, pass that resolver to
the optional `broadcastPropsResolver` constructor argument of `Inertia`.
The standard `PropsResolver` implements this contract; custom implementations
can implement `BroadcastPropsResolverInterface` to customize the payload.
