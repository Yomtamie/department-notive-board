<?php
defined('DEPT_BOARD') or exit;

function admin_handle(string $action, array $user, array $in) {
    switch ($action) {
        case 'users':       return admin_users($user, $in);
        case 'user_update': return admin_user_update($user, $in);
        case 'depts':       require_role($user, 'admin'); return ['items' => rows('SELECT id, name, code, telegram_chat_id, active, sort FROM departments ORDER BY sort, name')];
        case 'dept_save':   return admin_dept_save($user, $in);
        case 'log':         require_role($user, 'admin'); return admin_log();
        case 'export_link': return admin_export_link($user, $in);
    }
    throw new ApiError('Unknown action.', 404);
}

function admin_users(array $user, array $in): array {
    $where = []; $p = [];
    if ($user['role'] === 'head') { $where[] = 'u.department_id = ?'; $p[] = (int)$user['department_id']; }
    if (in_array($in['status'] ?? '', ['pending', 'active', 'disabled'], true)) { $where[] = 'u.status = ?'; $p[] = $in['status']; }
    $qs = clean_text($in['q'] ?? '', 60);
    if ($qs !== '') { $where[] = "u.full_name LIKE ? ESCAPE '!'"; $p[] = like_param($qs); }
    $items = rows('SELECT u.id, u.full_name, u.phone, u.role, u.status, u.department_id, d.name AS department_name, u.created_at, u.last_seen_at
                   FROM users u LEFT JOIN departments d ON d.id = u.department_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY (u.status = 'pending') DESC, u.full_name LIMIT 300", $p);
    foreach ($items as &$i) { $i['id'] = (int)$i['id']; $i['created_at'] = iso($i['created_at']); $i['last_seen_at'] = iso($i['last_seen_at']); }
    return ['items' => $items];
}

function admin_user_update(array $user, array $in): array {
    $t = user_by_id((int)($in['id'] ?? 0));
    if (!$t) { throw new ApiError('User not found.', 404); }
    $isAdmin = $user['role'] === 'admin';
    if (!$isAdmin) {
        if ($user['role'] !== 'head' || (int)$t['department_id'] !== (int)$user['department_id']) {
            throw new ApiError('You can only manage users of your own department.', 403);
        }
    }
    $self = (int)$t['id'] === (int)$user['id'];
    if (!$isAdmin && in_array($t['role'], ['admin', 'head'], true)) {
        throw new ApiError('Only an admin can change an admin or a department head.', 403);
    }
    $sets = []; $p = [];

    if (isset($in['status'])) {
        if (!in_array($in['status'], ['active', 'disabled'], true)) { throw new ApiError('Invalid status.'); }
        if ($self) { throw new ApiError('You cannot change your own status.'); }
        $sets[] = 'status = ?'; $p[] = $in['status'];
        if ($in['status'] === 'active' && $t['status'] === 'pending') { $sets[] = 'approved_by = ?'; $p[] = $user['id']; }
    }
    if (isset($in['role'])) {
        $allowed = $isAdmin ? ['admin', 'head', 'staff', 'viewer'] : ['staff', 'viewer'];
        if (!in_array($in['role'], $allowed, true)) { throw new ApiError('You cannot assign that role.', 403); }
        if (!$isAdmin && in_array($t['role'], ['admin', 'head'], true)) { throw new ApiError('Only an admin can change this user\'s role.', 403); }
        if ($self && $in['role'] !== $t['role']) { throw new ApiError('You cannot change your own role.'); }
        $sets[] = 'role = ?'; $p[] = $in['role'];
    }
    if (isset($in['department_id'])) {
        if (!$isAdmin) { throw new ApiError('Only an admin can move users between departments.', 403); }
        $d = (int)$in['department_id'];
        if (!$d || !val('SELECT id FROM departments WHERE id = ?', [$d])) { throw new ApiError('Unknown department.'); }
        $sets[] = 'department_id = ?'; $p[] = $d;
    }
    if (!$sets) { throw new ApiError('Nothing to change.'); }
    $p[] = $t['id'];
    q('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?', $p);
    log_act((int)$user['id'], 'user_update', 'user', (int)$t['id'], json_encode(array_intersect_key($in, array_flip(['status', 'role', 'department_id']))));

    if (isset($in['status']) && $t['status'] === 'pending' && $in['status'] === 'active') {
        $tg = (int)$t['telegram_id'];
        after_response(function () use ($tg) { tg_send($tg, '✅ Your access to the board has been approved.', webapp_markup()); });
    }
    return ['ok' => true];
}

function admin_dept_save(array $user, array $in): array {
    require_role($user, 'admin');
    $name = clean_text($in['name'] ?? '', 100);
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['code'] ?? '')));
    $code = substr($code, 0, 12);
    if (mb_strlen($name) < 2 || $code === '') { throw new ApiError('Department name and a short code are required.'); }
    $active = !empty($in['active']) ? 1 : 0;
    $sort = (int)($in['sort'] ?? 100);
    $id = (int)($in['id'] ?? 0);
    $dupe = val('SELECT id FROM departments WHERE (name = ? OR code = ?) AND id <> ?', [$name, $code, $id]);
    if ($dupe) { throw new ApiError('A department with that name or code already exists.'); }
    if ($id) {
        q('UPDATE departments SET name = ?, code = ?, active = ?, sort = ? WHERE id = ?', [$name, $code, $active, $sort, $id]);
    } else {
        q('INSERT INTO departments (name, code, active, sort) VALUES (?,?,?,?)', [$name, $code, 1, $sort]);
        $id = insert_id();
    }
    log_act((int)$user['id'], 'dept_save', 'department', $id, $name);
    return ['id' => $id];
}

function admin_log(): array {
    $items = rows('SELECT l.id, l.action, l.entity, l.entity_id, l.detail, l.created_at, u.full_name AS who
                   FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 200');
    foreach ($items as &$i) { $i['created_at'] = iso($i['created_at']); }
    return ['items' => $items];
}

function admin_export_link(array $user, array $in): array {
    require_role($user, 'admin');
    $kind = $in['kind'] ?? '';
    if (!in_array($kind, ['consults', 'users', 'activity'], true)) { throw new ApiError('Unknown export.'); }
    $tok = sign_token(['k' => $kind, 'u' => (int)$user['id']], 300);
    log_act((int)$user['id'], 'export', 'export', null, $kind);
    return ['url' => rtrim(cfg('base_url'), '/') . '/export.php?t=' . $tok];
}
