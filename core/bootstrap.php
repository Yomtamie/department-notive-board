<?php
// Core helpers: config, database, JSON output, errors, time. Not directly reachable from the web.
if (!defined('DEPT_BOARD')) { define('DEPT_BOARD', true); }
if (!defined('APP_ROOT')) { define('APP_ROOT', dirname(__DIR__)); }

class ApiError extends Exception {
    public int $http;
    public function __construct(string $msg, int $http = 400) { parent::__construct($msg); $this->http = $http; }
}

function cfg(?string $key = null, $default = null) {
    static $c = null;
    if ($c === null) {
        $paths = [dirname(APP_ROOT) . '/deptboard-config.php', APP_ROOT . '/config.php'];
        if (defined('DB_TEST_CONFIG')) { $paths = [DB_TEST_CONFIG]; }
        foreach ($paths as $p) {
            if (is_file($p)) { $c = require $p; break; }
        }
        if ($c === null) {
            http_response_code(500);
            exit('Configuration file missing.');
        }
    }
    if ($key === null) { return $c; }
    $v = $c;
    foreach (explode('.', $key) as $part) {
        if (!is_array($v) || !array_key_exists($part, $v)) { return $default; }
        $v = $v[$part];
    }
    return $v;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    $c = cfg('db');
    if (!empty($c['dsn'])) { // used by the automated tests (SQLite)
        $pdo = new PDO($c['dsn'], null, null);
    } else {
        $dsn = 'mysql:host=' . $c['host'] . ';dbname=' . $c['name'] . ';charset=' . ($c['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $c['user'], $c['pass']);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute(array_values($params));
    return $st;
}
function row(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function rows(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function val(string $sql, array $params = []) { $r = q($sql, $params)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function insert_id(): int { return (int)db()->lastInsertId(); }

function now_utc(): string { return gmdate('Y-m-d H:i:s'); }

// Convert 'YYYY-MM-DD' (hospital local date) into the end of that day, expressed in UTC.
function local_date_end_to_utc(string $date): ?string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { return null; }
    try {
        $tz = new DateTimeZone(cfg('timezone', 'Africa/Addis_Ababa'));
        $d = new DateTime($date . ' 23:59:59', $tz);
        $d->setTimezone(new DateTimeZone('UTC'));
        return $d->format('Y-m-d H:i:s');
    } catch (Throwable $e) { return null; }
}

function iso(?string $utc): ?string { return $utc ? str_replace(' ', 'T', $utc) . 'Z' : null; }

function json_out($data, int $code = 200): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean_text(?string $s, int $max): string {
    $s = (string)$s;
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim($s);
    return mb_substr($s, 0, $max);
}

// For: WHERE col LIKE ? ESCAPE '!'   (works the same on MySQL and SQLite)
function like_param(string $s): string {
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%';
}

function log_act(?int $user_id, string $action, string $entity = '', ?int $entity_id = null, ?string $detail = null): void {
    q('INSERT INTO activity_log (user_id, action, entity, entity_id, detail, created_at) VALUES (?,?,?,?,?,?)',
        [$user_id, $action, $entity, $entity_id, $detail !== null ? mb_substr($detail, 0, 250) : null, now_utc()]);
}

// Run something after the HTTP response has been sent (so slow Telegram pushes never delay the user).
function after_response(callable $fn): void {
    if (defined('DB_TEST')) { $fn(); return; }
    ignore_user_abort(true);
    @set_time_limit(90);
    register_shutdown_function(function () use ($fn) {
        if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
        try { $fn(); } catch (Throwable $e) { error_log('after_response: ' . $e->getMessage()); }
    });
}

// ---- Free-text safety net (cannot be made foolproof; it catches the common slips) ----
function guard_freetext(string $text, bool $strict = true): ?string {
    if (preg_match('/\b(patient\s*name|pt\.?\s*name|name)\s*[:=\-]/iu', $text)
        || preg_match('/\b(mr|mrs|ms|miss|ato|w\/ro|w\/rt|w\/ryt|weyzero|ወ\/ሮ|ወ\/ሪት|አቶ)\.?\s+\p{L}{2,}/iu', $text)) {
        return 'This looks like it contains a patient name. Please remove it and use the initials / masked MRN fields only.';
    }
    if ($strict) {
        $msg = 'This contains a long number (possible full MRN or phone number). Please remove it - only the last 3-4 digits of the MRN go in the MRN field.';
        if (preg_match('/\d{5,}/', $text)) { return $msg; }
        // Phone-like numbers written in groups ("0911 22 33 44", "091-123-4567"): 8+ digits in 3+ short groups.
        // Ordinary clinical values such as 120/80 or 9.5 are not affected (only spaces and dashes join groups).
        if (preg_match_all('/\d{1,4}(?:[ \-]\d{1,4}){2,}/', $text, $m)) {
            foreach ($m[0] as $g) { if (strlen(preg_replace('/\D/', '', $g)) >= 8) { return $msg; } }
        }
    }
    return null;
}

function normalize_initials(string $s): ?string {
    $letters = preg_replace('/[^\p{L}]/u', '', $s);
    $n = mb_strlen($letters);
    if ($n < 1 || $n > 3) { return null; }
    $out = '';
    foreach (preg_split('//u', mb_strtoupper($letters), -1, PREG_SPLIT_NO_EMPTY) as $ch) { $out .= $ch . '.'; }
    return $out;
}

function normalize_mrn_last(string $s): ?string {
    $s = trim(str_replace('*', '', $s));
    return preg_match('/^\d{3,4}$/', $s) ? $s : null;
}
