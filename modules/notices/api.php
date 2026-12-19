<?php
defined('DEPT_BOARD') or exit;

function notices_handle(string $action, array $user, array $in) {
    switch ($action) {
        case 'list':   return notices_list($user, $in);
        case 'create': return notices_create($user, $in);
        case 'pin':    return notices_pin($user, $in);
        case 'delete': return notices_delete($user, $in);
    }
    throw new ApiError('Unknown action.', 404);
}

function notices_can_post(array $user): bool { return in_array($user['role'], ['admin', 'head'], true); }

function notices_list(array $user, array $in): array {
    $where = ['n.deleted = 0'];
    $p = [];
    $archive = !empty($in['archive']) && $user['role'] === 'admin';
    if (!$archive) { $where[] = '(n.expires_at IS NULL OR n.expires_at > ?)'; $p[] = now_utc(); }
    if ($user['role'] !== 'admin') {
        $my = (int)($user['department_id'] ?? 0);
        $where[] = '(n.department_id = ? OR NOT EXISTS (SELECT 1 FROM notice_audience a WHERE a.notice_id = n.id)
                     OR EXISTS (SELECT 1 FROM notice_audience a2 WHERE a2.notice_id = n.id AND a2.department_id = ?))';
        array_push($p, $my, $my);
    }
    if (!empty($in['dept'])) { $where[] = 'n.department_id = ?'; $p[] = (int)$in['dept']; }
    $qs = clean_text($in['q'] ?? '', 60);
    if ($qs !== '') {
        $like = like_param($qs);
        $where[] = "(n.title LIKE ? ESCAPE '!' OR n.body LIKE ? ESCAPE '!')";
        array_push($p, $like, $like);
    }
    $sql = 'SELECT n.id, n.title, n.body, n.department_id, d.name AS department_name, n.priority, n.pinned,
                   n.expires_at, n.created_by, u.full_name AS author, n.created_at
            FROM notices n
            LEFT JOIN departments d ON d.id = n.department_id
            LEFT JOIN users u ON u.id = n.created_by
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY n.pinned DESC, n.created_at DESC, n.id DESC LIMIT 100';
    $items = rows($sql, $p);
    foreach ($items as &$i) {
        $i['id'] = (int)$i['id']; $i['pinned'] = (bool)$i['pinned'];
        $i['mine'] = ((int)$i['created_by'] === (int)$user['id']);
        $i['created_at'] = iso($i['created_at']); $i['expires_at'] = iso($i['expires_at']);
        $i['department_name'] = $i['department_name'] ?: 'Administration';
        unset($i['created_by']);
    }
    return ['items' => $items, 'can_post' => notices_can_post($user)];
}

function notices_create(array $user, array $in): array {
    if (!notices_can_post($user)) { throw new ApiError('Only department heads and admins can post notices.', 403); }
    $title = clean_text($in['title'] ?? '', 160);
    $body = clean_text($in['body'] ?? '', 4000);
    if (mb_strlen($title) < 3) { throw new ApiError('Please enter a title.'); }
    if (mb_strlen($body) < 3) { throw new ApiError('Please enter the notice text.'); }
    foreach ([$title, $body] as $t) {
        if ($err = guard_freetext($t, false)) { throw new ApiError($err); }
    }
    $priority = ($in['priority'] ?? '') === 'important' ? 'important' : 'normal';
    $pinned = !empty($in['pinned']) ? 1 : 0;
    $expires = null;
    if (!empty($in['expires'])) {
        $expires = local_date_end_to_utc((string)$in['expires']);
        if (!$expires) { throw new ApiError('Invalid expiry date.'); }
        if ($expires < now_utc()) { throw new ApiError('The expiry date is in the past.'); }
    }
    $audience = [];
    if (isset($in['audience']) && is_array($in['audience'])) {
        foreach ($in['audience'] as $id) {
            $id = (int)$id;
            if ($id && val('SELECT id FROM departments WHERE id = ? AND active = 1', [$id])) { $audience[$id] = $id; }
        }
    }
    $audience = array_values($audience);
    q('INSERT INTO notices (title, body, department_id, priority, pinned, expires_at, created_by, created_at) VALUES (?,?,?,?,?,?,?,?)',
        [$title, $body, $user['department_id'], $priority, $pinned, $expires, $user['id'], now_utc()]);
    $nid = insert_id();
    foreach ($audience as $d) { q('INSERT INTO notice_audience (notice_id, department_id) VALUES (?,?)', [$nid, $d]); }
    log_act((int)$user['id'], 'notice_post', 'notice', $nid, $title);

    if (!empty($in['push'])) {
        $targets = $audience ?: array_column(active_departments(), 'id');
        $from = $user['department_name'] ?: 'Administration';
        $text = ($priority === 'important' ? '❗ Important notice' : '📌 New notice') . ' from ' . $from . ":\n" . $title;
        after_response(function () use ($targets, $user, $text) {
            notify_tg_ids(dept_member_tg_ids($targets, (int)$user['id']), $text);
            foreach (dept_group_chat_ids($targets) as $chat) { tg_send($chat, $text, webapp_markup()); }
        });
    }
    return ['id' => $nid];
}

function notices_fetch_for_change(array $user, array $in): array {
    $n = row('SELECT * FROM notices WHERE id = ? AND deleted = 0', [(int)($in['id'] ?? 0)]);
    if (!$n) { throw new ApiError('Notice not found.', 404); }
    $own = (int)$n['created_by'] === (int)$user['id'];
    $headOfPoster = $user['role'] === 'head' && $n['department_id'] !== null && (int)$n['department_id'] === (int)$user['department_id'];
    if (!($user['role'] === 'admin' || $own || $headOfPoster)) { throw new ApiError('You can only change notices from your department.', 403); }
    return $n;
}

function notices_pin(array $user, array $in): array {
    $n = notices_fetch_for_change($user, $in);
    $new = $n['pinned'] ? 0 : 1;
    q('UPDATE notices SET pinned = ? WHERE id = ?', [$new, $n['id']]);
    log_act((int)$user['id'], $new ? 'notice_pin' : 'notice_unpin', 'notice', (int)$n['id']);
    return ['pinned' => (bool)$new];
}

function notices_delete(array $user, array $in): array {
    $n = notices_fetch_for_change($user, $in);
    q('UPDATE notices SET deleted = 1 WHERE id = ?', [$n['id']]);
    log_act((int)$user['id'], 'notice_delete', 'notice', (int)$n['id'], $n['title']);
    return ['deleted' => true];
}
