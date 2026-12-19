<?php
defined('DEPT_BOARD') or exit;

// A module is a folder under /modules with: manifest.php, api.php (function <name>_handle), view.js, schema.sql.
function modules_enabled(): array {
    $out = [];
    foreach ((array)cfg('modules', ['notices', 'consults', 'admin']) as $m) {
        if (!is_string($m) || !preg_match('/^[a-z][a-z0-9_]*$/', $m)) { continue; }
        $f = APP_ROOT . '/modules/' . $m . '/manifest.php';
        if (!is_file($f)) { continue; }
        $mf = require $f;
        $mf['key'] = $m;
        $out[$m] = $mf;
    }
    return $out;
}

function menu_for(array $user): array {
    $menu = [];
    foreach (modules_enabled() as $key => $mf) {
        if (!in_array($user['role'], $mf['roles'], true)) { continue; }
        $menu[] = ['key' => $key, 'label' => $mf['label'], 'icon' => $mf['icon'],
                   'script' => 'modules/' . $key . '/view.js?v=' . rawurlencode((string)cfg('version', '1'))];
    }
    return $menu;
}

function dispatch(string $module, string $action, array $user, array $in) {
    $mods = modules_enabled();
    if (!isset($mods[$module])) { throw new ApiError('Unknown module.', 404); }
    if (!in_array($user['role'], $mods[$module]['roles'], true)) { throw new ApiError('You do not have access to this module.', 403); }
    require_once APP_ROOT . '/modules/' . $module . '/api.php';
    $fn = $module . '_handle';
    return $fn($action, $user, $in);
}

// Telegram alerts. Messages NEVER contain patient references or question text.
function notify_tg_ids(array $tg_ids, string $text, bool $button = true): void {
    $tg_ids = array_values(array_unique(array_filter(array_map('intval', $tg_ids))));
    foreach ($tg_ids as $i => $id) {
        tg_send($id, $text, $button ? webapp_markup() : null);
        if (!defined('DB_TEST') && ($i + 1) % 20 === 0) { usleep(700000); } // stay under Telegram rate limits
    }
}

function dept_member_tg_ids(array $dept_ids, ?int $exclude_user_id = null): array {
    if (!$dept_ids) { return []; }
    $ph = implode(',', array_fill(0, count($dept_ids), '?'));
    $params = array_map('intval', $dept_ids);
    $sql = "SELECT telegram_id FROM users WHERE status = 'active' AND department_id IN ($ph)";
    if ($exclude_user_id) { $sql .= ' AND id <> ?'; $params[] = $exclude_user_id; }
    return array_column(rows($sql, $params), 'telegram_id');
}

function dept_group_chat_ids(array $dept_ids): array {
    if (!$dept_ids) { return []; }
    $ph = implode(',', array_fill(0, count($dept_ids), '?'));
    return array_column(rows("SELECT telegram_chat_id FROM departments WHERE telegram_chat_id IS NOT NULL AND id IN ($ph)", array_map('intval', $dept_ids)), 'telegram_chat_id');
}
