<?php

namespace CoopFinNetwork;

use CoopFinNetwork\Resource\Airtime;
use CoopFinNetwork\Resource\CardPayments;
use CoopFinNetwork\Resource\Cardholders;
use CoopFinNetwork\Resource\Cards;
use CoopFinNetwork\Resource\Checkout;
use CoopFinNetwork\Resource\Esim;
use CoopFinNetwork\Resource\Wallet;

/**
 * CoopFinNetwork SDK for PHP (7.4+, no dependencies besides ext-curl).
 *
 *   $cfn = new \CoopFinNetwork\Client(['api_key' => '...', 'secret_key' => '...', 'environment' => 'sandbox']);
 *   $s = $cfn->checkout->createSession(['order_id' => 'order-1', 'amount' => '25.00', 'description' => 'Order 1',
 *                                       'success_url' => 'https://...', 'error_url' => 'https://...']);
 *
 * Field names are the API's own (snake_case), so the API documentation applies as is.
 */
class Client
{
    const DEFAULT_BASE_URL = 'https://api.coopfinnetwork.com';

    /** @var Checkout */
    public $checkout;
    /** @var CardPayments */
    public $cardPayments;
    /** @var Esim */
    public $esim;
    /** @var Airtime */
    public $airtime;
    /** @var Wallet */
    public $wallet;
    /** @var Cardholders */
    public $cardholders;
    /** @var Cards */
    public $cards;

    /** @var string 'sandbox' (default, no real money) or 'live' */
    public $environment;

    private $key;
    private $secret;
    private $base;
    private $timeout;
    private $http;
    private $token = null;
    private $tokenExpires = 0;

    /**
     * @param array $options api_key, secret_key (required); environment ('sandbox' | 'live', default 'sandbox'); base_url; timeout (seconds, default 30);
     *                       http (callable(string $method, string $url, array $headers, ?string $body, int $timeout): array{0:int,1:string,2:string} => [status, body, content type], for tests)
     */
    public function __construct(array $options)
    {
        $this->key = (string) ($options['api_key'] ?? '');
        $this->secret = (string) ($options['secret_key'] ?? '');
        if ($this->key === '' || $this->secret === '') { throw new \InvalidArgumentException('api_key and secret_key are required.'); }
        $this->environment = (string) ($options['environment'] ?? 'sandbox');
        if ($this->environment !== 'sandbox' && $this->environment !== 'live') { throw new \InvalidArgumentException("environment must be 'sandbox' or 'live'."); }
        $this->base = rtrim((string) ($options['base_url'] ?? self::DEFAULT_BASE_URL), '/');
        $this->timeout = (int) ($options['timeout'] ?? 30);
        $this->http = $options['http'] ?? [$this, 'curl'];
        $this->checkout = new Checkout($this);
        $this->cardPayments = new CardPayments($this);
        $this->esim = new Esim($this);
        $this->airtime = new Airtime($this);
        $this->wallet = new Wallet($this);
        $this->cardholders = new Cardholders($this);
        $this->cards = new Cards($this);
    }

    /**
     * Calls any endpoint of the API. $path is relative to /v1/{environment}, e.g. '/wallet/get_balance'.
     * Returns the decoded JSON (array), or the raw PNG bytes (string) when $binary is true and the API answers with an image.
     *
     * @param array{query?: array, body?: array, timeout?: int, binary?: bool} $opts
     * @return array|string
     * @throws CoopFinNetworkException
     */
    public function request(string $method, string $path, array $opts = [])
    {
        $url = $this->base . '/v1/' . $this->environment . $path;
        if (!empty($opts['query'])) {
            $q = array_filter($opts['query'], function ($v) { return $v !== null && $v !== ''; });
            if ($q) { $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($q, '', '&', PHP_QUERY_RFC1738); }
        }
        $body = array_key_exists('body', $opts) ? json_encode($opts['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
        $timeout = (int) ($opts['timeout'] ?? $this->timeout);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $this->authenticate($attempt === 1);
            [$status, $raw, $type] = $this->send(strtoupper($method), $url, ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json'], $body, $timeout);
            if ($status !== 401) { break; } // an expired token: renew it once and retry
        }
        if (!empty($opts['binary']) && $status >= 200 && $status < 300 && stripos($type, 'image/') === 0) { return $raw; }
        $data = self::decode($raw);
        if ($status < 200 || $status >= 300 || $data === null || ($data['status'] ?? '') === 'error') {
            $msg = self::message($data, $status);
            throw $status === 401 ? new AuthenticationException($msg, $status, $data) : new CoopFinNetworkException($msg, $status, $data);
        }
        return $data;
    }

    private function authenticate(bool $force): string
    {
        if (!$force && $this->token !== null && time() < $this->tokenExpires) { return $this->token; }
        [$status, $raw] = $this->send('POST', $this->base . '/v1/' . $this->environment . '/token',
            ['Content-Type: application/json', 'Accept: application/json'], json_encode(['api_key' => $this->key, 'secret_key' => $this->secret]), $this->timeout);
        $d = self::decode($raw);
        if (!is_array($d) || !isset($d['token']) || !is_string($d['token']) || $d['token'] === '') {
            throw new AuthenticationException(is_array($d) && isset($d['message']) && is_string($d['message']) ? $d['message']
                : 'Authentication failed: check your API key and secret key, and that they belong to the ' . $this->environment . ' environment.', $status, $d);
        }
        $this->token = $d['token'];
        $this->tokenExpires = time() + max(60, (int) ($d['expires_in'] ?? 86400) - 300);
        return $this->token;
    }

    /** @return array{0:int,1:string,2:string} */
    private function send(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        return call_user_func($this->http, $method, $url, $headers, $body, $timeout);
    }

    /** Default transport (ext-curl). @return array{0:int,1:string,2:string} */
    public function curl(string $method, string $url, array $headers, ?string $body, int $timeout): array
    {
        if (!function_exists('curl_init')) { throw new CoopFinNetworkException('The PHP curl extension is required (or pass your own "http" transport).'); }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            $timedOut = curl_errno($ch) === 28;
            curl_close($ch);
            throw new CoopFinNetworkException($timedOut ? 'The request timed out.' : 'Network error: ' . $err);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        return [$status, (string) $raw, $type];
    }

    /** The API may print PHP warnings before the JSON: decode from the first brace. */
    private static function decode(string $raw): ?array
    {
        $i = strpos($raw, '{');
        if ($i === false) { return null; }
        $d = json_decode(substr($raw, $i), true);
        return is_array($d) ? $d : null;
    }

    private static function message(?array $data, int $status): string
    {
        if ($data) {
            if (isset($data['message']) && is_string($data['message']) && $data['message'] !== '') { return $data['message']; }
            if (isset($data['messages']) && is_array($data['messages']) && $data['messages']) { return implode(' ', array_map('strval', $data['messages'])); }
        }
        return 'Request failed (HTTP ' . $status . ').';
    }
}
