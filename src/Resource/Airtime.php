<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Airtime
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    public function operators(array $params): array { return $this->c->request('GET', '/airtime/operators', ['query' => $params]); }

    /** Sends a top-up. Pass a unique 'reference' (idempotency). */
    public function send(array $params): array { return $this->c->request('POST', '/airtime/send', ['body' => $params, 'timeout' => 90]); }

    public function status(?string $ref = null): array { return $this->c->request('GET', '/airtime/status', ['query' => ['ref' => $ref]]); }
}
