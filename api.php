<?php
// Single entry point for the Mini App: api.php?m=<module>&a=<action>
define('DEPT_BOARD', true);
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/telegram.php';
require __DIR__ . '/core/auth.php';
require __DIR__ . '/core/modules.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { json_out(['error' => 'POST only'], 405); }

try {
    $m = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['m'] ?? 'core'));
    $a = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['a'] ?? ''));
    $body = file_get_contents('php://input');
    if (strlen($body) > 20000) { throw new ApiError('Request too large.', 413); }
    $in = $body !== '' ? json_decode($body, true) : [];
    if (!is_array($in)) { $in = []; }

    [$tgUser, $user] = authenticate_request();

    if ($m === 'core' && $a === 'bootstrap') {
        $state = !$user ? 'unregistered' : $user['status'];
        $out = ['state' => $state, 'hospital' => cfg('hospital_name', 'Hospital'), 'bot' => cfg('bot_username')];
        if ($user && $user['status'] === 'active') {
            q('UPDATE users SET last_seen_at = ? WHERE id = ?', [now_utc(), $user['id']]);
            $out['user'] = public_user($user);
            $out['menu'] = menu_for($user);
            $out['departments'] = array_map(fn($d) => ['id' => (int)$d['id'], 'name' => $d['name'], 'code' => $d['code']], active_departments());
        }
        json_out($out);
    }

    if (!$user || $user['status'] !== 'active') { throw new ApiError('Your access is not active.', 403); }
    json_out(['ok' => true, 'data' => dispatch($m, $a, $user, $in)]);
} catch (ApiError $e) {
    json_out(['error' => $e->getMessage()], $e->http);
} catch (Throwable $e) {
    error_log('[deptboard] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_out(['error' => 'Server error. Please try again.'], 500);
}
