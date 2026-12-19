<?php
define('DEPT_BOARD', true);
require __DIR__ . '/core/bootstrap.php';
$v = rawurlencode((string)cfg('version', '1'));
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; style-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors https://web.telegram.org https://webk.telegram.org https://webz.telegram.org");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
<meta name="robots" content="noindex,nofollow">
<title><?= htmlspecialchars((string)cfg('hospital_name', 'Board'), ENT_QUOTES) ?> board</title>
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
<script src="https://telegram.org/js/telegram-web-app.js"></script>
</head>
<body>
<div id="app"><p class="muted center pad">Loading…</p></div>
<nav id="nav" class="nav hidden"></nav>
<div id="toast" class="toast hidden"></div>
<script src="assets/app.js?v=<?= $v ?>"></script>
</body>
</html>
