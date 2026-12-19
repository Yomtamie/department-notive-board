<?php
defined('DEPT_BOARD') or exit;

function tg_call(string $method, array $params = []): array {
    if (defined('DB_TEST')) {
        $GLOBALS['TG_OUTBOX'][] = [$method, $params];
        return ['ok' => true, 'result' => ['message_id' => 1]];
    }
    $ch = curl_init('https://api.telegram.org/bot' . cfg('bot_token') . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($params, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    $j = $res ? json_decode($res, true) : null;
    return is_array($j) ? $j : ['ok' => false, 'description' => 'no response'];
}

function tg_send($chat_id, string $text, ?array $markup = null): array {
    $p = ['chat_id' => $chat_id, 'text' => $text, 'disable_web_page_preview' => true];
    if ($markup) { $p['reply_markup'] = $markup; }
    return tg_call('sendMessage', $p);
}

function webapp_markup(string $label = 'Open board'): array {
    return ['inline_keyboard' => [[['text' => $label, 'web_app' => ['url' => rtrim(cfg('base_url'), '/') . '/']]]]];
}

// Validates the "initData" string that Telegram gives the Mini App. Returns the parsed data or null.
function tg_validate_initdata(string $raw): ?array {
    if ($raw === '' || strlen($raw) > 4096) { return null; }
    parse_str($raw, $data);
    if (!isset($data['hash']) || !is_string($data['hash'])) { return null; }
    $hash = $data['hash'];
    unset($data['hash']);
    ksort($data);
    $pairs = [];
    foreach ($data as $k => $v) { $pairs[] = $k . '=' . $v; }
    $check = implode("\n", $pairs);
    $secret = hash_hmac('sha256', cfg('bot_token'), 'WebAppData', true);
    $calc = hash_hmac('sha256', $check, $secret);
    if (!hash_equals($calc, $hash)) { return null; }
    $age = time() - (int)($data['auth_date'] ?? 0);
    if ($age < -60 || $age > (int)cfg('initdata_max_age', 86400)) { return null; }
    $user = json_decode($data['user'] ?? '', true);
    if (!is_array($user) || empty($user['id'])) { return null; }
    return ['user' => $user, 'auth_date' => (int)$data['auth_date']];
}

// Short-lived signed links (used for CSV downloads opened in the phone browser).
function sign_token(array $payload, int $ttl = 300): string {
    $payload['exp'] = time() + $ttl;
    $b = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
    return $b . '.' . hash_hmac('sha256', $b, cfg('bot_token') . '|' . cfg('webhook_secret'));
}
function verify_token(string $t): ?array {
    $parts = explode('.', $t);
    if (count($parts) !== 2) { return null; }
    $calc = hash_hmac('sha256', $parts[0], cfg('bot_token') . '|' . cfg('webhook_secret'));
    if (!hash_equals($calc, $parts[1])) { return null; }
    $p = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
    if (!is_array($p) || ($p['exp'] ?? 0) < time()) { return null; }
    return $p;
}
