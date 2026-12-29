<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
mt_require_auth_json();

$action = (string) ($_GET['action'] ?? '');

if ($action === 'cola_clients') {
    mt_json_out([
        'ok' => true,
        'clients' => mt_read_cola_clients(),
    ]);
}

mt_json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
