<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Wallet
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    public function balance(): array { return $this->c->request('GET', '/wallet/get_balance'); }
}
