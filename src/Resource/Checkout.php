<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Checkout
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    /** Creates a hosted checkout session: send your customer to the returned checkout_url. Same order_id with the same amount returns the same session. */
    public function createSession(array $params): array { return $this->c->request('POST', '/payment/checkout/create_session', ['body' => $params]); }

    /** Reads a session and its payments by your order_id. 'paid' is true once a payment succeeded. */
    public function getSession(string $orderId): array { return $this->c->request('GET', '/payment/checkout/get_session', ['query' => ['order_id' => $orderId]]); }

    /** Cancels the subscription of an order (live only). By default it runs until the end of the paid period; pass false to stop now (no refund). */
    public function cancelSubscription(string $orderId, bool $atPeriodEnd = true): array { return $this->c->request('POST', '/payment/checkout/cancel_subscription', ['body' => ['order_id' => $orderId, 'at_period_end' => $atPeriodEnd]]); }
}
