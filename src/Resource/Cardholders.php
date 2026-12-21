<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Cardholders
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    /** Registers a cardholder (KYC data and image URLs). Required before issuing a card. */
    public function create(array $params): array { return $this->c->request('POST', '/cardholder/create_cardholder', ['body' => $params]); }

    public function get(string $cardholderId): array { return $this->c->request('GET', '/cardholder/get_cardholder', ['query' => ['cardholder_id' => $cardholderId]]); }
}
