<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
mt_require_auth_json();

$action = (string) ($_GET['action'] ?? 'get');
$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = mt_json_body();
    $action = (string) ($body['action'] ?? $action);
    $token = (string) ($body['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!mt_csrf_ok($token)) {
        mt_json_out(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
    }
}

if ($action === 'get') {
    $cfg = mt_config(true);
    mt_json_out([
        'ok' => true,
        'csrf' => mt_csrf_token(),
        'company' => $cfg['company'] ?? [],
    ]);
}

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cfg = mt_config(true);
    $companyIn = is_array($body['company'] ?? null) ? $body['company'] : [];
    $company = [
        'name' => mt_clean((string) ($companyIn['name'] ?? 'MultiTécnica'), 120) ?: 'MultiTécnica',
        'tagline' => mt_clean((string) ($companyIn['tagline'] ?? 'Climatización y Servicio Técnico'), 120),
        'footer' => mt_clean((string) ($companyIn['footer'] ?? ''), 180),
        'phone' => mt_clean((string) ($companyIn['phone'] ?? ''), 40),
        'whatsapp' => preg_replace('/\D+/', '', (string) ($companyIn['whatsapp'] ?? ($companyIn['phone'] ?? ''))) ?? '',
        'rut' => mt_clean((string) ($companyIn['rut'] ?? ''), 30),
        'email' => mt_clean((string) ($companyIn['email'] ?? ''), 120),
        'address' => mt_clean((string) ($companyIn['address'] ?? ''), 160),
        'bank_details' => mt_clean((string) ($companyIn['bank_details'] ?? ''), 600, true),
    ];
    if ($company['footer'] === '') {
        $company['footer'] = trim($company['name'] . ($company['tagline'] !== '' ? ' · ' . $company['tagline'] : ''));
    }

    $newPin = preg_replace('/\s+/', '', (string) ($body['new_pin'] ?? '')) ?? '';
    $currentPin = preg_replace('/\s+/', '', (string) ($body['current_pin'] ?? '')) ?? '';
    $pinChanged = false;
    $newPinHash = null;

    if ($newPin !== '') {
        if (!preg_match('/^\d{4,8}$/', $newPin)) {
            mt_json_out(['ok' => false, 'error' => 'El nuevo PIN debe tener entre 4 y 8 dígitos numéricos.'], 400);
        }
        $currentHash = (string) ($cfg['pin_hash'] ?? '');
        if ($currentPin === '' || $currentHash === '' || !password_verify($currentPin, $currentHash)) {
            mt_json_out(['ok' => false, 'error' => 'Ingresa correctamente el PIN actual para cambiarlo.'], 403);
        }
        $newPinHash = password_hash($newPin, PASSWORD_DEFAULT);
        $pinChanged = true;
    }

    mt_with_json_lock(mt_settings_path(), [], static function (array $settings) use ($company, $newPinHash): array {
        $settings['company'] = $company;
        if ($newPinHash !== null) {
            $settings['pin_hash'] = $newPinHash;
        }
        $settings['updated_at'] = date('c');
        return ['__save' => $settings, '__return' => true];
    });

    mt_json_out([
        'ok' => true,
        'csrf' => mt_csrf_token(),
        'company' => $company,
        'pin_changed' => $pinChanged,
    ]);
}

mt_json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
