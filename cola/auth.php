<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

cola_boot_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = cola_json_body();
    $action = (string) ($body['action'] ?? $action);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
    cola_json_out(['ok' => true]);
}

if ($action === 'status') {
    $authed = cola_is_authed();
    cola_json_out([
        'ok' => true,
        'authed' => $authed,
        'role' => $authed ? cola_role() : null,
        'csrf' => $authed ? cola_csrf_token() : null,
    ]);
}

if ($action !== 'login' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    cola_json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
}

$cfg = cola_config();
$maxAttempts = (int) ($cfg['max_pin_attempts'] ?? 5);
$lockSeconds = (int) ($cfg['pin_lock_seconds'] ?? 600);

$lockedUntil = (int) ($_SESSION['pin_locked_until'] ?? 0);
if ($lockedUntil > time()) {
    $wait = $lockedUntil - time();
    cola_json_out([
        'ok' => false,
        'error' => 'Demasiados intentos. Espera ' . $wait . ' segundos.',
        'locked_seconds' => $wait,
    ], 429);
}

$pin = (string) ($body['pin'] ?? '');
$pin = preg_replace('/\s+/', '', $pin) ?? '';
$adminHash = (string) ($cfg['pin_hash'] ?? '');
$techHash = (string) ($cfg['tech_pin_hash'] ?? '');

$role = '';
if ($adminHash !== '' && password_verify($pin, $adminHash)) {
    $role = 'admin';
} elseif ($techHash !== '' && password_verify($pin, $techHash)) {
    $role = 'tech';
}

if ($role === '') {
    $attempts = (int) ($_SESSION['pin_attempts'] ?? 0) + 1;
    $_SESSION['pin_attempts'] = $attempts;
    if ($attempts >= $maxAttempts) {
        $_SESSION['pin_locked_until'] = time() + $lockSeconds;
        $_SESSION['pin_attempts'] = 0;
        cola_json_out([
            'ok' => false,
            'error' => 'Clave bloqueada por ' . (int) ($lockSeconds / 60) . ' minutos.',
            'locked_seconds' => $lockSeconds,
        ], 429);
    }
    $left = $maxAttempts - $attempts;
    cola_json_out([
        'ok' => false,
        'error' => 'Clave incorrecta. Te quedan ' . $left . ' intentos.',
        'attempts_left' => $left,
    ], 401);
}

$_SESSION['pin_attempts'] = 0;
unset($_SESSION['pin_locked_until']);
session_regenerate_id(true);
$_SESSION['cola_authed'] = true;
$_SESSION['cola_authed_at'] = time();
$_SESSION['cola_role'] = $role;
$token = cola_csrf_token();

cola_json_out([
    'ok' => true,
    'role' => $role,
    'csrf' => $token,
    'redirect' => $role === 'admin' ? 'app.php' : 'tecnico.php',
]);
