<?php
defined('DEPT_BOARD') or exit;

const BOT_PRIVACY_NOTE = "Privacy reminder: never send patient names, full MRNs, phone numbers or photos of records in Telegram.";

function bot_handle_update(array $u): void {
    if (isset($u['callback_query'])) { bot_callback($u['callback_query']); return; }
    if (isset($u['message'])) { bot_message($u['message']); }
}

function bot_message(array $m): void {
    $chat = $m['chat'] ?? [];
    $from = $m['from'] ?? [];
    if (empty($from['id']) || empty($chat['id'])) { return; }
    $text = trim((string)($m['text'] ?? ''));

    // ---- Group chats: only /linkgroup and /unlinkgroup are understood ----
    if (($chat['type'] ?? 'private') !== 'private') {
        if (preg_match('#^/(linkgroup|unlinkgroup)(@\w+)?(?:\s+(\S+))?#i', $text, $mm)) {
            bot_group_command(strtolower($mm[1]), $chat, $from, $mm[3] ?? '');
        }
        return;
    }
    $cid = $chat['id'];

    if (isset($m['contact'])) { bot_contact($m, $from); return; }

    if (preg_match('#^/(start|help)#i', $text)) { bot_start($from, $cid); return; }

    $sess = row('SELECT * FROM reg_sessions WHERE telegram_id = ?', [$from['id']]);
    if ($sess && $sess['step'] === 'name' && $text !== '') { bot_finish_registration($from, $cid, $sess, $text); return; }

    $user = user_by_tg((int)$from['id']);
    if ($user && $user['status'] === 'active') {
        tg_send($cid, 'Tap the button to open the board. ' . BOT_PRIVACY_NOTE, webapp_markup());
    } else {
        tg_send($cid, 'Send /start to request access.');
    }
}

function bot_start(array $from, $cid): void {
    $user = user_by_tg((int)$from['id']);
    if ($user) {
        if ($user['status'] === 'active') {
            tg_send($cid, 'Welcome, ' . $user['full_name'] . '. ' . BOT_PRIVACY_NOTE, webapp_markup());
        } elseif ($user['status'] === 'pending') {
            tg_send($cid, 'Your request is waiting for approval by your department head or the admin. You will get a message here once approved.');
        } else {
            tg_send($cid, 'Your access is currently disabled. Please contact the board administrator.');
        }
        return;
    }
    q('DELETE FROM reg_sessions WHERE telegram_id = ?', [$from['id']]);
    tg_send($cid, cfg('hospital_name', 'Hospital') . " departmental board.\n\nTo request access, tap the button below to share your phone number. It is used only to identify you to the approver.\n\n" . BOT_PRIVACY_NOTE, [
        'keyboard' => [[['text' => '📱 Share my phone number', 'request_contact' => true]]],
        'resize_keyboard' => true, 'one_time_keyboard' => true,
    ]);
}

function bot_contact(array $m, array $from): void {
    $cid = $m['chat']['id'];
    $c = $m['contact'];
    if ((int)($c['user_id'] ?? 0) !== (int)$from['id']) {
        tg_send($cid, 'Please share YOUR OWN phone number using the button (not a forwarded contact).');
        return;
    }
    if (user_by_tg((int)$from['id'])) { bot_start($from, $cid); return; }
    $phone = preg_replace('/[^\d+]/', '', (string)($c['phone_number'] ?? ''));
    q('DELETE FROM reg_sessions WHERE telegram_id = ?', [$from['id']]);
    q('INSERT INTO reg_sessions (telegram_id, phone, step, created_at) VALUES (?,?,?,?)', [$from['id'], $phone, 'dept', now_utc()]);
    tg_send($cid, 'Thank you.', ['remove_keyboard' => true]);
    $buttons = [];
    foreach (active_departments() as $d) { $buttons[] = [['text' => $d['name'], 'callback_data' => 'rd:' . $d['id']]]; }
    tg_send($cid, 'Which department do you belong to?', ['inline_keyboard' => $buttons]);
}

function bot_callback(array $cb): void {
    $from = $cb['from'] ?? [];
    $data = (string)($cb['data'] ?? '');
    $msg = $cb['message'] ?? [];
    $cid = $msg['chat']['id'] ?? ($from['id'] ?? 0);
    $answer = fn(string $t = '') => tg_call('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $t]);

    if (preg_match('/^rd:(\d+)$/', $data, $mm)) {
        $sess = row('SELECT * FROM reg_sessions WHERE telegram_id = ?', [$from['id']]);
        $dept = row('SELECT id, name FROM departments WHERE id = ? AND active = 1', [(int)$mm[1]]);
        if (!$sess || !$dept || user_by_tg((int)$from['id'])) { $answer('Please send /start again.'); return; }
        q("UPDATE reg_sessions SET department_id = ?, step = 'name' WHERE telegram_id = ?", [$dept['id'], $from['id']]);
        $answer();
        tg_send($cid, 'Department: ' . $dept['name'] . "\n\nNow type your full name as it appears in hospital records (for example: Dr. Firstname Lastname).");
        return;
    }

    if (preg_match('/^(ap|rj):(\d+)$/', $data, $mm)) {
        $approver = user_by_tg((int)$from['id']);
        $target = user_by_id((int)$mm[2]);
        if (!$approver || $approver['status'] !== 'active' || !$target) { $answer('Not allowed.'); return; }
        $ok = $approver['role'] === 'admin'
            || ($approver['role'] === 'head' && (int)$approver['department_id'] === (int)$target['department_id']);
        if (!$ok) { $answer('Only the admin or this department\'s head can decide.'); return; }
        if ($target['status'] !== 'pending') { $answer('Already handled.'); return; }
        $approve = $mm[1] === 'ap';
        q('UPDATE users SET status = ?, approved_by = ? WHERE id = ?', [$approve ? 'active' : 'disabled', $approver['id'], $target['id']]);
        log_act((int)$approver['id'], $approve ? 'user_approve' : 'user_reject', 'user', (int)$target['id']);
        $answer($approve ? 'Approved' : 'Rejected');
        if (!empty($msg['message_id'])) {
            tg_call('editMessageText', ['chat_id' => $cid, 'message_id' => $msg['message_id'],
                'text' => ($approve ? '✅ Approved: ' : '❌ Rejected: ') . $target['full_name'] . ' (' . ($target['department_name'] ?? '-') . ') by ' . $approver['full_name']]);
        }
        if ($approve) { tg_send((int)$target['telegram_id'], '✅ Your access has been approved. Tap to open the board.', webapp_markup()); }
        else { tg_send((int)$target['telegram_id'], 'Your access request was not approved. Please contact your department head.'); }
        return;
    }
    $answer();
}

function bot_finish_registration(array $from, $cid, array $sess, string $text): void {
    $name = clean_text(strip_tags($text), 100);
    if (mb_strlen($name) < 3 || preg_match('/\d{4,}/', $name)) {
        tg_send($cid, 'Please type your full name (letters only, at least 3 characters).');
        return;
    }
    if (user_by_tg((int)$from['id'])) { return; }
    $isFirstAdmin = (int)cfg('first_admin_telegram_id', 0) === (int)$from['id'];
    q('INSERT INTO users (telegram_id, full_name, phone, department_id, role, status, created_at) VALUES (?,?,?,?,?,?,?)',
        [$from['id'], $name, $sess['phone'], $sess['department_id'], $isFirstAdmin ? 'admin' : 'staff', $isFirstAdmin ? 'active' : 'pending', now_utc()]);
    $uid = insert_id();
    q('DELETE FROM reg_sessions WHERE telegram_id = ?', [$from['id']]);
    log_act($uid, 'register', 'user', $uid);

    if ($isFirstAdmin) {
        tg_send($cid, '✅ You are registered as the administrator.', webapp_markup());
        return;
    }
    tg_send($cid, 'Request sent. You will get a message here once your department head or the admin approves it.');

    $dept = row('SELECT name FROM departments WHERE id = ?', [$sess['department_id']]);
    $recipients = array_column(rows("SELECT telegram_id FROM users WHERE status = 'active' AND (role = 'admin' OR (role = 'head' AND department_id = ?))", [$sess['department_id']]), 'telegram_id');
    if ((int)cfg('first_admin_telegram_id', 0) > 0) { $recipients[] = (int)cfg('first_admin_telegram_id'); }
    $txt = "New access request\nName: $name\nDepartment: " . ($dept['name'] ?? '-') . "\nPhone: " . $sess['phone'];
    $kb = ['inline_keyboard' => [[['text' => '✅ Approve', 'callback_data' => 'ap:' . $uid], ['text' => '❌ Reject', 'callback_data' => 'rj:' . $uid]]]];
    foreach (array_unique($recipients) as $r) { tg_send($r, $txt, $kb); }
}

function bot_group_command(string $cmd, array $chat, array $from, string $arg): void {
    $cid = $chat['id'];
    $user = user_by_tg((int)$from['id']);
    if (!$user || $user['status'] !== 'active' || !in_array($user['role'], ['admin', 'head'], true)) {
        tg_send($cid, 'Only an admin or a department head can do this.');
        return;
    }
    $dept = null;
    if ($user['role'] === 'head') { $dept = row('SELECT * FROM departments WHERE id = ?', [$user['department_id']]); }
    elseif ($arg !== '') { $dept = row('SELECT * FROM departments WHERE UPPER(code) = ?', [strtoupper($arg)]); }
    if (!$dept) {
        $codes = implode(', ', array_column(active_departments(), 'code'));
        tg_send($cid, 'Admin: use /linkgroup CODE. Codes: ' . $codes);
        return;
    }
    if ($cmd === 'linkgroup') {
        q('UPDATE departments SET telegram_chat_id = ? WHERE id = ?', [$cid, $dept['id']]);
        log_act((int)$user['id'], 'group_link', 'department', (int)$dept['id']);
        tg_send($cid, '✅ This group will now receive notices and alerts for ' . $dept['name'] . '. (Alerts contain titles only, never patient data.)');
    } else {
        q('UPDATE departments SET telegram_chat_id = NULL WHERE id = ? AND telegram_chat_id = ?', [$dept['id'], $cid]);
        log_act((int)$user['id'], 'group_unlink', 'department', (int)$dept['id']);
        tg_send($cid, 'This group is no longer linked to ' . $dept['name'] . '.');
    }
}
