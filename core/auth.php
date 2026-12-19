<?php
defined('DEPT_BOARD') or exit;

function user_by_tg(int $tg_id): ?array {
    return row('SELECT u.*, d.name AS department_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.telegram_id = ?', [$tg_id]);
}

function user_by_id(int $id): ?array {
    return row('SELECT u.*, d.name AS department_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?', [$id]);
}

// Returns [telegram_user_array, local_user_row_or_null]; exits with 401 if the Telegram login is invalid.
function authenticate_request(): array {
    $raw = $_SERVER['HTTP_X_TG_INITDATA'] ?? '';
    $v = tg_validate_initdata($raw);
    if (!$v) { json_out(['error' => 'Please open this board from the Telegram bot.', 'code' => 'auth'], 401); }
    return [$v['user'], user_by_tg((int)$v['user']['id'])];
}

function role_is(array $user, string ...$roles): bool { return in_array($user['role'], $roles, true); }

function require_role(array $user, string ...$roles): void {
    if (!role_is($user, ...$roles)) { throw new ApiError('You do not have permission for this action.', 403); }
}

function active_departments(): array {
    return rows('SELECT id, name, code, telegram_chat_id FROM departments WHERE active = 1 ORDER BY sort, name');
}

function public_user(array $u): array {
    return [
        'id' => (int)$u['id'], 'name' => $u['full_name'], 'role' => $u['role'],
        'department_id' => $u['department_id'] !== null ? (int)$u['department_id'] : null,
        'department_name' => $u['department_name'] ?? null,
    ];
}
