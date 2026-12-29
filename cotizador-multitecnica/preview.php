<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
if (!mt_is_authed()) {
    header('Location: index.php', true, 303);
    exit;
}

$cfg = mt_config(true);
$company = is_array($cfg['company'] ?? null) ? $cfg['company'] : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawPayload = (string) ($_POST['payload'] ?? '');
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!mt_csrf_ok($csrf)) {
        http_response_code(403);
        echo 'Token de seguridad inválido. Recarga el cotizador e intenta nuevamente.';
        exit;
    }
    $in = json_decode($rawPayload, true);
    if (!is_array($in)) {
        http_response_code(400);
        echo 'Datos de vista previa inválidos.';
        exit;
    }

    $items = [];
    foreach ((is_array($in['items'] ?? null) ? $in['items'] : []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $desc = trim((string) ($row['descripcion'] ?? ''));
        $qty = max(0.0, (float) ($row['cantidad'] ?? 0));
        $price = max(0, (int) round((float) ($row['precio'] ?? 0)));
        if ($desc === '' || $qty <= 0) {
            continue;
        }
        $items[] = [
            'descripcion' => $desc,
            'cantidad' => $qty,
            'precio' => $price,
            'subtotal' => (int) round($qty * $price),
        ];
    }

    $totals = mt_calculate_totals(
        $items,
        (string) ($in['tax_mode'] ?? 'final'),
        (string) ($in['discount_type'] ?? 'clp'),
        (float) ($in['discount_value'] ?? 0)
    );

    $previewCompany = mt_apply_contact_override(
        $company,
        $cfg,
        (string) ($in['contact_whatsapp'] ?? '')
    );

    $quote = [
        'number' => !empty($in['number']) ? (string) $in['number'] : 'VISTA PREVIA',
        'date' => date('d/m/Y'),
        'cliente' => is_array($in['cliente'] ?? null) ? $in['cliente'] : [],
        'items' => $items,
        'validez_dias' => max(1, min(90, (int) ($in['validez_dias'] ?? 15))),
        'garantia' => (string) ($in['garantia'] ?? '90 días en mano de obra'),
        'forma_pago' => (string) ($in['forma_pago'] ?? ''),
        'condiciones' => (string) ($in['condiciones'] ?? ''),
        'discount_reason' => (string) ($in['discount_reason'] ?? ''),
        'company' => $previewCompany,
    ] + $totals;

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo mt_build_quote_html($quote, true);
    exit;
}

$id = (string) ($_GET['id'] ?? '');
if ($id === '') {
    http_response_code(400);
    echo 'Falta el ID de cotización.';
    exit;
}

$found = mt_with_json_lock(mt_quotes_path(), [], static function (array $rows) use ($id) {
    foreach ($rows as $row) {
        if (is_array($row) && (string) ($row['id'] ?? '') === $id) {
            return $row;
        }
    }
    return null;
});

if (!$found) {
    http_response_code(404);
    echo 'Cotización no encontrada.';
    exit;
}

$createdTs = !empty($found['created_at']) ? strtotime((string) $found['created_at']) : time();
$found['date'] = $createdTs ? date('d/m/Y', $createdTs) : date('d/m/Y');
$found['company'] = is_array($found['company'] ?? null) && !empty($found['company'])
    ? $found['company']
    : $company;

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo mt_build_quote_html($found, true);
