<?php
// Telegram webhook endpoint. Telegram sends every bot update here.
define('DEPT_BOARD', true);
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/telegram.php';
require __DIR__ . '/core/auth.php';
require __DIR__ . '/core/modules.php';
require __DIR__ . '/core/bot.php';

$secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!hash_equals((string)cfg('webhook_secret'), $secret)) { http_response_code(403); exit('forbidden'); }

$update = json_decode(file_get_contents('php://input'), true);
try {
    if (is_array($update)) { bot_handle_update($update); }
} catch (Throwable $e) {
    error_log('[deptboard bot] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
}
http_response_code(200); // always 200, otherwise Telegram keeps retrying
echo 'ok';
