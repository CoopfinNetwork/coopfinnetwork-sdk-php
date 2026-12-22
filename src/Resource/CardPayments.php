<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

/** Visa and Mastercard payments from your customers (not the cards you issue: see Cards). Live needs the Card payments service. */
class CardPayments
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    /** Card payment: send your customer to the returned payment_url (card page only). Amount in USD, your own unique reference_id. Add interval "month" or "year" (with email, live only) for a subscription. */
    public function create(array $params): array { return $this->c->request('POST', '/payment/card/create_payment', ['body' => $params]); }

    /** Reads a card payment by your reference_id: payment_status is pending, success or failed; paid is true once it succeeded. */
    public function get(string $referenceId): array { return $this->c->request('GET', '/payment/card/get_payment', ['query' => ['reference_id' => $referenceId]]); }
}
