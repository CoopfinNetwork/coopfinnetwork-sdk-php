<?php
// Tests sans dependance : php tests/run.php
// Integration (facultative) : CFN_TEST_BASE=http://127.0.0.1:8790 CFN_TEST_KEY=... CFN_TEST_SECRET=... php tests/run.php
require __DIR__ . '/../src/CoopFinNetworkException.php';
require __DIR__ . '/../src/AuthenticationException.php';
foreach (['Checkout', 'CardPayments', 'Esim', 'Airtime', 'Wallet', 'Cardholders', 'Cards'] as $r) { require __DIR__ . "/../src/Resource/$r.php"; }
require __DIR__ . '/../src/Client.php';

use CoopFinNetwork\AuthenticationException;
use CoopFinNetwork\Client;
use CoopFinNetwork\CoopFinNetworkException;

$ok = 0; $ko = 0;
function check(string $name, bool $cond, string $info = ''): void { global $ok, $ko; if ($cond) { $ok++; echo "  ok   $name\n"; } else { $ko++; echo "  FAIL $name $info\n"; } }
function throws(callable $f, string $class = CoopFinNetworkException::class): ?\Throwable { try { $f(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; } return null; }
function json_reply(int $status, $body): array { return [$status, is_string($body) ? $body : json_encode($body), 'application/json']; }
$CALLS = new ArrayObject();
/** Client avec un transport factice ; les appels sont journalises dans $CALLS. */
function make(callable $handler, array $extra = []): Client { global $CALLS; $CALLS = new ArrayObject(); $http = function ($m, $u, $h, $b, $t) use ($CALLS, $handler) { $CALLS[] = compact('m', 'u', 'h', 'b', 't'); return $handler($u, count($CALLS), $b); }; return new Client(array_merge(['api_key' => 'k', 'secret_key' => 's', 'base_url' => 'https://api.test', 'http' => $http], $extra)); }

echo "unit\n";
check('defaults to sandbox', make(function () {})->environment === 'sandbox');
check('requires keys', throws(function () { new Client(['api_key' => 'k']); }, \InvalidArgumentException::class) !== null);
check('rejects unknown environment', throws(function () { new Client(['api_key' => 'k', 'secret_key' => 's', 'environment' => 'prod']); }, \InvalidArgumentException::class) !== null);

$c = make(function ($u) { return substr($u, -6) === '/token' ? json_reply(200, ['token' => 'T1', 'expires_in' => 86400]) : json_reply(200, ['status' => 'success', 'balance' => 5]); }, ['environment' => 'live']);
$c->wallet->balance(); $c->wallet->balance();
$calls = $CALLS->getArrayCopy(); $tokenCalls = count(array_filter($calls, function ($x) { return substr($x['u'], -6) === '/token'; }));
check('authenticates once, reuses the token', $tokenCalls === 1);
check('token request body', json_decode($calls[0]['b'], true) === ['api_key' => 'k', 'secret_key' => 's']);
check('bearer header + live url', in_array('Authorization: Bearer T1', $calls[1]['h'], true) && $calls[1]['u'] === 'https://api.test/v1/live/wallet/get_balance');

$c = make(function () { return json_reply(200, ['status' => 'error', 'message' => 'Invalid secret_key or public_key.']); });
$e = throws(function () use ($c) { $c->wallet->balance(); }, AuthenticationException::class);
check('bad keys (HTTP 200) -> AuthenticationException', $e !== null && strpos($e->getMessage(), 'Invalid secret_key') !== false);

$n = 0;
$c = make(function ($u) use (&$n) { if (substr($u, -6) === '/token') { return json_reply(200, ['token' => 'T' . (++$n)]); } return $n < 2 ? json_reply(401, ['status' => 'error', 'message' => 'The token has expired']) : json_reply(200, ['status' => 'success', 'ok' => true]); });
check('renews an expired token once and retries', $c->wallet->balance()['ok'] === true && $n === 2);

$c = make(function ($u) { return substr($u, -6) === '/token' ? json_reply(200, ['token' => 'T']) : (strpos($u, 'create_session') !== false ? json_reply(200, ['status' => 'success', 'session' => 'abc']) : json_reply(200, ['status' => 'success', 'paid' => true])); });
$s = $c->checkout->createSession(['order_id' => 'o1', 'amount' => '25.00', 'description' => 'd', 'success_url' => 'https://a/s', 'error_url' => 'https://a/e']);
$calls = $CALLS->getArrayCopy(); check('createSession posts the API field names', $s['session'] === 'abc' && json_decode($calls[1]['b'], true)['order_id'] === 'o1' && $calls[1]['m'] === 'POST');
$c->checkout->getSession('o 1'); $calls = $CALLS->getArrayCopy();
check('getSession encodes the query', $calls[2]['u'] === 'https://api.test/v1/sandbox/payment/checkout/get_session?order_id=o+1' && $calls[2]['m'] === 'GET');

$c = make(function ($u) { return json_reply(200, substr($u, -6) === '/token' ? ['token' => 'T'] : ['status' => 'success']); });
$c->cardPayments->create(['reference_id' => 'r1']); $c->cardPayments->get('r 1'); $c->checkout->cancelSubscription('o1', false);
$calls = $CALLS->getArrayCopy();
check('card payment create', $calls[1]['u'] === 'https://api.test/v1/sandbox/payment/card/create_payment' && json_decode($calls[1]['b'], true) === ['reference_id' => 'r1']);
check('card payment get', $calls[2]['u'] === 'https://api.test/v1/sandbox/payment/card/get_payment?reference_id=r+1' && $calls[2]['m'] === 'GET');
check('cancel subscription', $calls[3]['u'] === 'https://api.test/v1/sandbox/payment/checkout/cancel_subscription' && json_decode($calls[3]['b'], true) === ['order_id' => 'o1', 'at_period_end' => false]);

$c = make(function ($u) { return substr($u, -6) === '/token' ? json_reply(200, ['token' => 'T']) : json_reply(400, ['status' => 'error', 'messages' => ['Invalid email address.', 'amount is required']]); });
$e = throws(function () use ($c) { $c->checkout->createSession([]); });
check('API error: status, message, body', $e !== null && !($e instanceof AuthenticationException) && $e->getHttpStatus() === 400 && $e->getMessage() === 'Invalid email address. amount is required' && $e->getBody()['status'] === 'error');

$c = make(function ($u) { return substr($u, -6) === '/token' ? json_reply(200, ['token' => 'T']) : json_reply(200, "<br />\nWarning: x\n{\"status\":\"success\",\"balance\":1}"); });
check('tolerates warnings before the JSON', $c->wallet->balance()['balance'] === 1);

$ready = false; $png = "\x89PNG\r\n";
$c = make(function ($u) use (&$ready, $png) { if (substr($u, -6) === '/token') { return json_reply(200, ['token' => 'T']); } return $ready ? [200, $png, 'image/png'] : json_reply(409, ['status' => 'error', 'message' => 'The eSIM is not ready yet.']); });
$e = throws(function () use ($c) { $c->esim->qr('ESM1'); });
check('qr not ready -> exception 409', $e !== null && $e->getHttpStatus() === 409);
$ready = true;
check('qr returns the PNG bytes', $c->esim->qr('ESM1') === $png);

$c = make(function () { throw new CoopFinNetworkException('Network error: refused'); });
$e = throws(function () use ($c) { $c->wallet->balance(); });
check('network error surfaces as CoopFinNetworkException', $e !== null && $e->getHttpStatus() === 0);

$c = make(function ($u) { return substr($u, -6) === '/token' ? json_reply(200, ['token' => 'T']) : json_reply(200, ['status' => 'success']); }, ['environment' => 'live']);
$c->cardholders->get('ch_1'); $c->cards->create('Visa', ['cardholder_id' => 'ch_1']); $c->cards->get('mastercard', 'vc_1', true);
$c->cards->fund('visa', ['card_id' => 'vc_1', 'amount' => 25]); $c->cards->fund('mastercard', ['card_id' => 'vc_2', 'amount' => 10]);
$c->cards->transactions('mastercard', 'vc_2', 2); $c->cards->fundStatus(['reference' => 'r9']); $c->cards->limits();
$seen = [];
foreach ($CALLS as $x) { if (substr($x['u'], -6) !== '/token') { $seen[] = $x['m'] . ' ' . str_replace('https://api.test/v1/live', '', $x['u']); } }
check('cards: brand routing and field names', $seen === ['GET /cardholder/get_cardholder?cardholder_id=ch_1', 'POST /visa/create_virtualcard', 'GET /mastercard/get_virtualcard?card_id=vc_1&full=1', 'POST /visa/fund_card', 'POST /mastercard/fund_virtualcard', 'GET /mastercard/get_virtualcard_transactions?card_id=vc_2&page=2', 'GET /visa/get_fund?reference=r9', 'GET /mastercard/get_limits'], json_encode($seen));
check('cards: unknown brand refused', throws(function () use ($c) { $c->cards->create('amex', []); }, \InvalidArgumentException::class) !== null);

$base = getenv('CFN_TEST_BASE');
if ($base) {
    echo "integration ($base)\n";
    $cfn = new Client(['api_key' => getenv('CFN_TEST_KEY'), 'secret_key' => getenv('CFN_TEST_SECRET'), 'base_url' => $base]);
    $orderId = 'sdk-php-' . time();
    $p = ['order_id' => $orderId, 'amount' => '25.00', 'description' => 'SDK test', 'success_url' => 'https://shop.example.com/paid', 'error_url' => 'https://shop.example.com/failed'];
    $s = $cfn->checkout->createSession($p);
    check('createSession', strpos($s['checkout_url'], 'pay?session=') !== false);
    check('same order_id returns the same session', $cfn->checkout->createSession($p)['session'] === $s['session']);
    $g = $cfn->checkout->getSession($orderId);
    check('not paid yet, sandbox', $g['paid'] === false && $g['sandbox'] === true);
    $post = function (string $path, array $j) use ($base) { return json_decode(file_get_contents($base . '/v1/live/payment/checkout/' . $path, false, stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode($j), 'ignore_errors' => true]])), true); };
    $sel = $post('select_method.php', ['session' => $s['session'], 'method' => 'usdt']);
    parse_str((string) parse_url($sel['redirect_url'], PHP_URL_QUERY), $q);
    $post('test_pay.php', ['session' => $s['session'], 'tx' => $q['tx'], 'result' => 'success']);
    $g = $cfn->checkout->getSession($orderId);
    check('paid after the simulated payment', $g['paid'] === true && $g['payments'][0]['payment_status'] === 'success');
    $e = throws(function () use ($cfn, $p) { $cfn->checkout->createSession(array_merge($p, ['amount' => '30.00'])); });
    check('other amount, same order_id -> 409', $e !== null && $e->getHttpStatus() === 409);
    $e = throws(function () use ($cfn, $p) { $cfn->checkout->createSession(array_merge($p, ['order_id' => 'bad', 'success_url' => 'http://insecure.example.com'])); });
    check('http success_url -> 400', $e !== null && $e->getHttpStatus() === 400 && strpos($e->getMessage(), 'success_url') !== false);
    $bad = new Client(['api_key' => 'nope', 'secret_key' => 'nope', 'base_url' => $base]);
    check('bad keys -> AuthenticationException', throws(function () use ($bad) { $bad->checkout->getSession('x'); }, AuthenticationException::class) !== null);
}

echo "\nok=$ok ko=$ko\n";
exit($ko ? 1 : 0);
