<?php
// One-time installer. Open: https://your-subdomain/install.php?key=<install_key from config>
// It creates the tables, adds starter departments, registers the Telegram webhook, then locks itself.
define('DEPT_BOARD', true);
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/telegram.php';
require __DIR__ . '/core/modules.php';

header('Content-Type: text/plain; charset=utf-8');
$lock = __DIR__ . '/install.lock';
if (is_file($lock)) { http_response_code(403); exit("Already installed. Delete install.lock only if you really want to run the installer again.\n"); }

$key = (string)cfg('install_key', '');
if (strlen($key) < 16 || !hash_equals($key, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit("Wrong or missing key.\n"); }
foreach (['bot_token', 'webhook_secret', 'base_url'] as $need) {
    if (!cfg($need) || strpos((string)cfg($need), 'CHANGE_ME') !== false) { exit("Config value '$need' is not filled in.\n"); }
}
if (strpos((string)cfg('base_url'), 'https://') !== 0) { exit("base_url must start with https://\n"); }

function run_sql_file(string $file): void {
    $sql = file_get_contents($file);
    if (defined('DB_TEST_SQLITE')) { // test harness only: translate the MySQL flavour
        $sql = preg_replace('/INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
        $sql = preg_replace('/\)\s*ENGINE=[^;]*;/', ');', $sql);
    }
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $stmt = trim(preg_replace('/^--.*$/m', '', $stmt));
        if ($stmt === '') { continue; }
        try { db()->exec($stmt); }
        catch (PDOException $e) {
            $m = $e->getMessage();
            if (stripos($m, 'Duplicate key name') !== false || stripos($m, 'already exists') !== false) { continue; } // re-run is fine
            throw $e;
        }
    }
}

try {
    echo "1. Creating core tables... ";
    run_sql_file(__DIR__ . '/core/schema.sql'); echo "ok\n";
    foreach (modules_enabled() as $k => $mf) {
        if (!empty($mf['schema'])) { echo "2. Module '$k' tables... "; run_sql_file(__DIR__ . '/modules/' . $k . '/' . $mf['schema']); echo "ok\n"; }
    }
    if ((int)val('SELECT COUNT(*) FROM departments') === 0) {
        $seed = [['Surgery', 'SURG'], ['Anesthesia', 'ANES'], ['Internal Medicine', 'IM'], ['Pediatrics', 'PEDS'], ['Obstetrics & Gynecology', 'OBGYN'],
                 ['Emergency', 'ER'], ['Radiology', 'RAD'], ['Laboratory', 'LAB'], ['Pharmacy', 'PHARM'], ['Nursing', 'NURS']];
        foreach ($seed as $i => $s) { q('INSERT INTO departments (name, code, sort) VALUES (?,?,?)', [$s[0], $s[1], ($i + 1) * 10]); }
        echo "3. Starter departments added (edit them in Admin > Departments).\n";
    }
    if (!defined('DB_TEST')) {
        $url = rtrim(cfg('base_url'), '/') . '/bot.php';
        $r = tg_call('setWebhook', ['url' => $url, 'secret_token' => cfg('webhook_secret'), 'allowed_updates' => ['message', 'callback_query'], 'drop_pending_updates' => true]);
        echo "4. Telegram webhook: " . (!empty($r['ok']) ? 'set to ' . $url : 'FAILED - ' . ($r['description'] ?? 'unknown')) . "\n";
        tg_call('setChatMenuButton', ['menu_button' => ['type' => 'web_app', 'text' => 'Open board', 'web_app' => ['url' => rtrim(cfg('base_url'), '/') . '/']]]);
        tg_call('setMyCommands', ['commands' => [['command' => 'start', 'description' => 'Request access / open the board']]]);
        if (empty($r['ok'])) { exit("\nFix the problem above (check bot_token and that HTTPS works) and reload this page.\n"); }
    }
    file_put_contents($lock, gmdate('c'));
    echo "\nDone. Installer is now locked.\nNext: open Telegram, find your bot, send /start. Then DELETE install.php from the server.\n";
} catch (Throwable $e) {
    error_log('[deptboard install] ' . $e->getMessage());
    http_response_code(500);
    echo "\nInstall failed: " . $e->getMessage() . "\n";
}
