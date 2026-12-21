<?php

namespace CoopFinNetwork\Resource;

use CoopFinNetwork\Client;

class Cards
{
    private $c;

    public function __construct(Client $c) { $this->c = $c; }

    private static function brand(string $b): string
    {
        $b = strtolower($b);
        if ($b !== 'visa' && $b !== 'mastercard') { throw new \InvalidArgumentException("brand must be 'visa' or 'mastercard'."); }
        return $b;
    }

    /** Issues a virtual card: ['cardholder_id' => ..., 'reference' => ...]. Visa returns the card details once, here only. */
    public function create(string $brand, array $params): array { return $this->c->request('POST', '/' . self::brand($brand) . '/create_virtualcard', ['body' => $params]); }

    /** Card details and balance. $full adds the number and CVV (read at the issuer, never stored by us). */
    public function get(string $brand, string $cardId, bool $full = false): array { return $this->c->request('GET', '/' . self::brand($brand) . '/get_virtualcard', ['query' => ['card_id' => $cardId, 'full' => $full ? 1 : null]]); }

    /** Funds a card from your wallet: ['card_id' => ..., 'amount' => 25.0, 'reference' => ...]. A Visa top-up may answer "pending" (webhooks card.fund.completed / card.fund.failed). */
    public function fund(string $brand, array $params): array { $b = self::brand($brand); return $this->c->request('POST', '/' . $b . '/' . ($b === 'visa' ? 'fund_card' : 'fund_virtualcard'), ['body' => $params]); }

    /** Status of a Visa top-up: ['request_id' => ...] or ['reference' => ...]. */
    public function fundStatus(array $params): array { return $this->c->request('GET', '/visa/get_fund', ['query' => $params]); }

    public function transactions(string $brand, string $cardId, ?int $page = null): array { return $this->c->request('GET', '/' . self::brand($brand) . '/get_virtualcard_transactions', ['query' => ['card_id' => $cardId, 'page' => $page]]); }

    /** Mastercard company limits (and the card's usage when $cardId is given). */
    public function limits(?string $cardId = null): array { return $this->c->request('GET', '/mastercard/get_limits', ['query' => ['card_id' => $cardId]]); }
}
