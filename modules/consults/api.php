<?php
defined('DEPT_BOARD') or exit;

function consults_handle(string $action, array $user, array $in) {
    consults_purge_refs();
    switch ($action) {
        case 'list':   return consults_list($user, $in);
        case 'get':    return consults_get($user, $in);
        case 'create': return consults_create($user, $in);
        case 'reply':  return consults_reply($user, $in);
        case 'close':  return consults_close($user, $in);
    }
    throw new ApiError('Unknown action.', 404);
}

// Closed consults lose the patient initials + masked MRN after the configured number of days.
function consults_purge_refs(): void {
    $days = (int)cfg('purge_patient_ref_days', 30);
    if ($days <= 0) { return; }
    $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    q("UPDATE consults SET patient_initials = NULL, patient_mrn_last = NULL
       WHERE status = 'closed' AND closed_at IS NOT NULL AND closed_at < ?
         AND (patient_initials IS NOT NULL OR patient_mrn_last IS NOT NULL)", [$cut]);
}

function consults_can_see(array $user, array $c): bool {
    if ($user['role'] === 'admin') { return true; }
    $d = (int)$user['department_id'];
    return $d !== 0 && ($d === (int)$c['from_department_id'] || $d === (int)$c['to_department_id']);
}

function consults_list(array $user, array $in): array {
    $my = (int)($user['department_id'] ?? 0);
    $box = $in['box'] ?? 'inbox';
    $where = []; $p = [];
    if ($box === 'all' && $user['role'] === 'admin') {
        // no department restriction
    } elseif ($box === 'outbox') {
        $where[] = 'c.from_department_id = ?'; $p[] = $my;
    } else {
        $box = 'inbox';
        $where[] = 'c.to_department_id = ?'; $p[] = $my;
    }
    if (in_array($in['status'] ?? '', ['sent', 'seen', 'answered', 'closed'], true)) { $where[] = 'c.status = ?'; $p[] = $in['status']; }
    elseif (($in['status'] ?? '') === 'open') { $where[] = "c.status <> 'closed'"; }
    if (in_array($in['urgency'] ?? '', ['routine', 'urgent'], true)) { $where[] = 'c.urgency = ?'; $p[] = $in['urgency']; }
    $qs = clean_text($in['q'] ?? '', 60);
    if ($qs !== '') { $where[] = "c.question LIKE ? ESCAPE '!'"; $p[] = like_param($qs); }
    $sql = 'SELECT c.id, c.urgency, c.status, c.question, c.created_at, c.first_reply_at,
                   fd.name AS from_name, td.name AS to_name, u.full_name AS author
            FROM consults c
            JOIN departments fd ON fd.id = c.from_department_id
            JOIN departments td ON td.id = c.to_department_id
            LEFT JOIN users u ON u.id = c.created_by'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . " ORDER BY (c.status = 'closed'), c.urgency DESC, c.id DESC LIMIT 100";
    $items = rows($sql, $p);
    foreach ($items as &$i) {
        $i['id'] = (int)$i['id'];
        $i['preview'] = mb_substr($i['question'], 0, 120);
        unset($i['question']);
        $i['created_at'] = iso($i['created_at']);
        $i['first_reply_at'] = iso($i['first_reply_at']);
    }
    return ['items' => $items, 'box' => $box, 'has_dept' => $my !== 0];
}

function consults_load(array $user, int $id): array {
    $c = row('SELECT c.*, fd.name AS from_name, td.name AS to_name, u.full_name AS author
              FROM consults c
              JOIN departments fd ON fd.id = c.from_department_id
              JOIN departments td ON td.id = c.to_department_id
              LEFT JOIN users u ON u.id = c.created_by WHERE c.id = ?', [$id]);
    if (!$c || !consults_can_see($user, $c)) { throw new ApiError('Consult not found.', 404); }
    return $c;
}

function consults_perms(array $user, array $c): array {
    $d = (int)$user['department_id'];
    $isTo = $d === (int)$c['to_department_id'];
    $isFrom = $d === (int)$c['from_department_id'];
    $open = $c['status'] !== 'closed';
    $canWrite = $open && ($isTo || $isFrom || $user['role'] === 'admin');
    $canClose = $open && ($user['role'] === 'admin'
        || (int)$c['created_by'] === (int)$user['id']
        || ($user['role'] === 'head' && ($isTo || $isFrom)));
    return ['can_reply' => $canWrite, 'can_close' => $canClose, 'is_receiver' => $isTo];
}

function consults_get(array $user, array $in): array {
    $c = consults_load($user, (int)($in['id'] ?? 0));
    $perm = consults_perms($user, $c);
    if ($perm['is_receiver'] && $c['status'] === 'sent') {
        q("UPDATE consults SET status = 'seen', seen_at = ? WHERE id = ? AND status = 'sent'", [now_utc(), $c['id']]);
        $c['status'] = 'seen'; $c['seen_at'] = now_utc();
    }
    log_act((int)$user['id'], 'consult_view', 'consult', (int)$c['id']);
    $msgs = rows('SELECT m.id, m.body, m.created_at, m.user_id, u.full_name AS author, u.department_id, d.name AS department_name
                  FROM consult_messages m LEFT JOIN users u ON u.id = m.user_id LEFT JOIN departments d ON d.id = u.department_id
                  WHERE m.consult_id = ? ORDER BY m.id', [$c['id']]);
    foreach ($msgs as &$m) { $m['created_at'] = iso($m['created_at']); $m['mine'] = ((int)$m['user_id'] === (int)$user['id']); unset($m['user_id'], $m['department_id']); }
    return [
        'id' => (int)$c['id'], 'urgency' => $c['urgency'], 'status' => $c['status'],
        'from_name' => $c['from_name'], 'to_name' => $c['to_name'], 'author' => $c['author'],
        'question' => $c['question'],
        'patient_initials' => $c['patient_initials'],
        'patient_mrn' => $c['patient_mrn_last'] !== null ? '****' . $c['patient_mrn_last'] : null,
        'created_at' => iso($c['created_at']), 'seen_at' => iso($c['seen_at']),
        'first_reply_at' => iso($c['first_reply_at']), 'closed_at' => iso($c['closed_at']),
        'messages' => $msgs,
    ] + $perm;
}

function consults_create(array $user, array $in): array {
    $from = (int)($user['department_id'] ?? 0);
    if (!$from) { throw new ApiError('Your account has no department yet. Ask an admin to assign one.'); }
    $to = (int)($in['to'] ?? 0);
    if (!$to || !val('SELECT id FROM departments WHERE id = ? AND active = 1', [$to])) { throw new ApiError('Please choose the department to consult.'); }
    if ($to === $from) { throw new ApiError('Choose a different department from your own.'); }
    $urgency = ($in['urgency'] ?? '') === 'urgent' ? 'urgent' : 'routine';
    $question = clean_text($in['question'] ?? '', 1500);
    if (mb_strlen($question) < 5) { throw new ApiError('Please write the consult question.'); }
    if ($err = guard_freetext($question)) { throw new ApiError($err); }

    $initials = null; $mrn = null;
    $rawI = clean_text($in['initials'] ?? '', 20);
    if ($rawI !== '') {
        $initials = normalize_initials($rawI);
        if (!$initials) { throw new ApiError('Patient initials: use 1 to 3 letters only (for example A.K.T.).'); }
    }
    $rawM = clean_text($in['mrn_last'] ?? '', 10);
    if ($rawM !== '') {
        $mrn = normalize_mrn_last($rawM);
        if (!$mrn) { throw new ApiError('Masked MRN: enter only the LAST 3 or 4 digits.'); }
    }
    q('INSERT INTO consults (from_department_id, to_department_id, created_by, urgency, question, patient_initials, patient_mrn_last, status, created_at)
       VALUES (?,?,?,?,?,?,?,?,?)', [$from, $to, $user['id'], $urgency, $question, $initials, $mrn, 'sent', now_utc()]);
    $id = insert_id();
    log_act((int)$user['id'], 'consult_create', 'consult', $id, $urgency);

    $text = ($urgency === 'urgent' ? '🚨 URGENT consult' : '🩺 New consult') . ' request from ' . $user['department_name'] . ' (#' . $id . '). Open the board to read it.';
    after_response(function () use ($to, $text) {
        notify_tg_ids(dept_member_tg_ids([$to]), $text);
    });
    return ['id' => $id];
}

function consults_reply(array $user, array $in): array {
    $c = consults_load($user, (int)($in['id'] ?? 0));
    $perm = consults_perms($user, $c);
    if (!$perm['can_reply']) { throw new ApiError('This consult is closed or you cannot reply to it.', 403); }
    $body = clean_text($in['body'] ?? '', 1500);
    if (mb_strlen($body) < 2) { throw new ApiError('Please write a message.'); }
    if ($err = guard_freetext($body)) { throw new ApiError($err); }
    q('INSERT INTO consult_messages (consult_id, user_id, body, created_at) VALUES (?,?,?,?)', [$c['id'], $user['id'], $body, now_utc()]);
    $fromReceiver = (int)$user['department_id'] === (int)$c['to_department_id'];
    if ($fromReceiver) {
        q("UPDATE consults SET status = 'answered', first_reply_at = COALESCE(first_reply_at, ?) WHERE id = ?", [now_utc(), $c['id']]);
        $notifyDept = (int)$c['from_department_id'];
        $text = '💬 Consult #' . $c['id'] . ' was answered by ' . $user['department_name'] . '.';
        $targets = [];
        $creator = user_by_id((int)$c['created_by']);
        if ($creator && $creator['status'] === 'active') { $targets[] = $creator['telegram_id']; }
    } else {
        q("UPDATE consults SET status = 'sent' WHERE id = ?", [$c['id']]);
        $text = '💬 Follow-up on consult #' . $c['id'] . ' from ' . $user['department_name'] . '.';
        $targets = dept_member_tg_ids([(int)$c['to_department_id']], (int)$user['id']);
    }
    log_act((int)$user['id'], 'consult_reply', 'consult', (int)$c['id']);
    after_response(function () use ($targets, $text) { notify_tg_ids($targets, $text); });
    return ['ok' => true];
}

function consults_close(array $user, array $in): array {
    $c = consults_load($user, (int)($in['id'] ?? 0));
    $perm = consults_perms($user, $c);
    if (!$perm['can_close']) { throw new ApiError('You cannot close this consult.', 403); }
    q("UPDATE consults SET status = 'closed', closed_at = ?, closed_by = ? WHERE id = ?", [now_utc(), $user['id'], $c['id']]);
    log_act((int)$user['id'], 'consult_close', 'consult', (int)$c['id']);
    return ['ok' => true];
}
