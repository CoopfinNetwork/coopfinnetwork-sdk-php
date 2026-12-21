<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Esim
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    /** Without 'country': the covered countries. With it: the plans that cover it, with prices. */
    public function plans(array $params = []): array { return $this->c->request('GET', '/esim/plans', ['query' => $params]); }

    /** Orders an eSIM. Pass a unique 'reference' (idempotency): replaying it never orders twice. Optional 'customer_email' receives the install code by email. */
    public function order(array $params): array { return $this->c->request('POST', '/esim/order', ['body' => $params, 'timeout' => 90]); }

    /** One order (by ref) with its install code and remaining data, or your latest orders without a ref. */
    public function status(?string $ref = null): array { return $this->c->request('GET', '/esim/status', ['query' => ['ref' => $ref]]); }

    /** The install QR code of a ready eSIM, as PNG bytes. */
    public function qr(string $ref): string { return $this->c->request('GET', '/esim/qr', ['query' => ['ref' => $ref], 'binary' => true]); }
}
