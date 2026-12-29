<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = mt_json_body();
    $action = (string) ($body['action'] ?? $action);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
    mt_json_out(['ok' => true]);
}

if ($action === 'status') {
    $authed = mt_is_authed();
    mt_json_out([
        'ok' => true,
        'authed' => $authed,
        'csrf' => $authed ? mt_csrf_token() : null,
    ]);
}

if ($action !== 'login' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    mt_json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
}

$cfg = mt_config(true);
$maxAttempts = (int) ($cfg['max_pin_attempts'] ?? 5);
$lockSeconds = (int) ($cfg['pin_lock_seconds'] ?? 600);

$lockedUntil = (int) ($_SESSION['mt_pin_locked_until'] ?? 0);
if ($lockedUntil > time()) {
    $wait = $lockedUntil - time();
    mt_json_out([
        'ok' => false,
        'error' => 'Demasiados intentos. Espera ' . $wait . ' segundos.',
        'locked_seconds' => $wait,
    ], 429);
}

$pin = (string) ($body['pin'] ?? '');
$pin = preg_replace('/\s+/', '', $pin) ?? '';
$hash = (string) ($cfg['pin_hash'] ?? '');

if ($hash === '' || !password_verify($pin, $hash)) {
    $attempts = (int) ($_SESSION['mt_pin_attempts'] ?? 0) + 1;
    $_SESSION['mt_pin_attempts'] = $attempts;
    if ($attempts >= $maxAttempts) {
        $_SESSION['mt_pin_locked_until'] = time() + $lockSeconds;
        $_SESSION['mt_pin_attempts'] = 0;
        mt_json_out([
            'ok' => false,
            'error' => 'PIN bloqueado por ' . (int) ($lockSeconds / 60) . ' minutos.',
            'locked_seconds' => $lockSeconds,
        ], 429);
    }
    $left = $maxAttempts - $attempts;
    mt_json_out([
        'ok' => false,
        'error' => 'PIN incorrecto. Te quedan ' . $left . ' intentos.',
        'attempts_left' => $left,
    ], 401);
}

$_SESSION['mt_pin_attempts'] = 0;
unset($_SESSION['mt_pin_locked_until']);
session_regenerate_id(true);
$_SESSION['mt_authed'] = true;
$_SESSION['mt_authed_at'] = time();

mt_json_out([
    'ok' => true,
    'csrf' => mt_csrf_token(),
    'redirect' => 'app.php',
]);
