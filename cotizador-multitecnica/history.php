<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
mt_require_auth_json();

$action = (string) ($_GET['action'] ?? '');
$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = mt_json_body();
    $action = (string) ($body['action'] ?? $action);
    $token = (string) ($body['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!mt_csrf_ok($token)) {
        mt_json_out(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
    }
}

if ($action === 'list' || $action === '') {
    try {
        $quotes = mt_with_json_lock(mt_quotes_path(), [], static fn(array $rows): array => $rows);
    } catch (Throwable $e) {
        $quotes = [];
    }
    mt_json_out([
        'ok' => true,
        'csrf' => mt_csrf_token(),
        'quotes' => is_array($quotes) ? $quotes : [],
    ]);
}

if ($action === 'get') {
    $id = (string) ($_GET['id'] ?? $body['id'] ?? '');
    $found = mt_with_json_lock(mt_quotes_path(), [], static function (array $rows) use ($id) {
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id) {
                return $row;
            }
        }
        return null;
    });
    if (!$found) {
        mt_json_out(['ok' => false, 'error' => 'Cotización no encontrada.'], 404);
    }
    mt_json_out(['ok' => true, 'csrf' => mt_csrf_token(), 'quote' => $found]);
}

if ($action === 'status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (string) ($body['id'] ?? '');
    $status = (string) ($body['status'] ?? '');
    if ($id === '' || !in_array($status, mt_valid_statuses(), true)) {
        mt_json_out(['ok' => false, 'error' => 'ID o estado inválido.'], 400);
    }
    $result = mt_with_json_lock(mt_quotes_path(), [], static function (array $rows) use ($id, $status): array {
        $found = null;
        foreach ($rows as &$row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id) {
                $row['status'] = $status;
                $row['updated_at'] = date('c');
                $found = $row;
                break;
            }
        }
        unset($row);
        if (!$found) {
            return ['__error' => 'Cotización no encontrada.'];
        }
        return ['__save' => array_values($rows), '__return' => $found];
    });
    if (is_array($result) && isset($result['__error'])) {
        mt_json_out(['ok' => false, 'error' => $result['__error']], 404);
    }
    mt_json_out(['ok' => true, 'csrf' => mt_csrf_token(), 'quote' => $result]);
}

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (string) ($body['id'] ?? '');
    if ($id === '') {
        mt_json_out(['ok' => false, 'error' => 'ID requerido.'], 400);
    }
    mt_with_json_lock(mt_quotes_path(), [], static function (array $rows) use ($id): array {
        $filtered = array_values(array_filter(
            $rows,
            static fn($row) => !is_array($row) || (string) ($row['id'] ?? '') !== $id
        ));
        return ['__save' => $filtered, '__return' => true];
    });
    mt_json_out(['ok' => true, 'csrf' => mt_csrf_token()]);
}

mt_json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
