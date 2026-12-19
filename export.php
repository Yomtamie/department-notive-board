<?php
// CSV download via a short-lived signed link created by the admin screen.
// Exports never include patient initials, MRN digits or consult text.
define('DEPT_BOARD', true);
require __DIR__ . '/core/bootstrap.php';
require __DIR__ . '/core/telegram.php';

$tok = verify_token((string)($_GET['t'] ?? ''));
if (!$tok) { http_response_code(403); exit('This download link is invalid or has expired. Create a new one from the Admin screen.'); }
$admin = row("SELECT id FROM users WHERE id = ? AND role = 'admin' AND status = 'active'", [(int)$tok['u']]);
if (!$admin) { http_response_code(403); exit('Not allowed.'); }

function csv_cell($v): string {
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) { $v = "'" . $v; } // block spreadsheet formula injection
    return '"' . str_replace('"', '""', $v) . '"';
}

switch ($tok['k']) {
    case 'consults':
        $head = ['id', 'created_utc', 'from_department', 'to_department', 'urgency', 'status', 'seen_utc', 'first_reply_utc', 'closed_utc', 'minutes_to_first_reply'];
        $data = rows('SELECT c.id, c.created_at, fd.name AS f, td.name AS t, c.urgency, c.status, c.seen_at, c.first_reply_at, c.closed_at
                      FROM consults c JOIN departments fd ON fd.id = c.from_department_id JOIN departments td ON td.id = c.to_department_id ORDER BY c.id');
        $lines = array_map(function ($r) {
            $mins = $r['first_reply_at'] ? round((strtotime($r['first_reply_at'] . ' UTC') - strtotime($r['created_at'] . ' UTC')) / 60) : '';
            return [$r['id'], $r['created_at'], $r['f'], $r['t'], $r['urgency'], $r['status'], $r['seen_at'], $r['first_reply_at'], $r['closed_at'], $mins];
        }, $data);
        break;
    case 'users':
        $head = ['id', 'full_name', 'phone', 'department', 'role', 'status', 'created_utc', 'last_seen_utc'];
        $data = rows('SELECT u.id, u.full_name, u.phone, d.name AS d, u.role, u.status, u.created_at, u.last_seen_at FROM users u LEFT JOIN departments d ON d.id = u.department_id ORDER BY u.full_name');
        $lines = array_map(fn($r) => array_values($r), $data);
        break;
    default:
        $head = ['id', 'time_utc', 'user', 'action', 'entity', 'entity_id', 'detail'];
        $data = rows('SELECT l.id, l.created_at, u.full_name, l.action, l.entity, l.entity_id, l.detail FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 20000');
        $lines = array_map(fn($r) => array_values($r), $data);
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="board-' . $tok['k'] . '-' . gmdate('Ymd') . '.csv"');
header('Cache-Control: no-store');
echo "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', $head)) . "\r\n";
foreach ($lines as $l) { echo implode(',', array_map('csv_cell', $l)) . "\r\n"; }
