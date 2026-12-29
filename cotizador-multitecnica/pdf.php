<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

mt_boot_session();
mt_require_auth_json();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mt_json_out(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$body = mt_json_body();
$token = (string) ($body['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!mt_csrf_ok($token)) {
    mt_json_out(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
}

$quoteIn = $body['quote'] ?? null;
if (!is_array($quoteIn)) {
    mt_json_out(['ok' => false, 'error' => 'Cotización inválida.'], 400);
}

$clienteIn = is_array($quoteIn['cliente'] ?? null) ? $quoteIn['cliente'] : [];
$itemsIn = is_array($quoteIn['items'] ?? null) ? $quoteIn['items'] : [];
if (count($itemsIn) > 50) {
    mt_json_out(['ok' => false, 'error' => 'Máximo 50 ítems por cotización.'], 400);
}

$cliente = [
    'nombre' => mt_clean((string) ($clienteIn['nombre'] ?? ''), 160),
    'rut' => mt_clean((string) ($clienteIn['rut'] ?? ''), 30),
    'telefono' => mt_clean((string) ($clienteIn['telefono'] ?? ''), 40),
    'direccion' => mt_clean((string) ($clienteIn['direccion'] ?? ''), 220),
    'email' => mt_clean((string) ($clienteIn['email'] ?? ''), 120),
];

if ($cliente['nombre'] === '') {
    mt_json_out(['ok' => false, 'error' => 'Ingresa el nombre del cliente.'], 400);
}

$items = [];
foreach ($itemsIn as $row) {
    if (!is_array($row)) {
        continue;
    }
    $descripcion = trim((string) ($row['descripcion'] ?? ''));
    $cantidad = (float) ($row['cantidad'] ?? 0);
    $precio = (int) round((float) ($row['precio'] ?? 0));
    if ($descripcion === '' || $cantidad <= 0 || $precio < 0) {
        continue;
    }
    $items[] = [
        'descripcion' => $descripcion,
        'cantidad' => $cantidad,
        'precio' => $precio,
        'subtotal' => (int) round($cantidad * $precio),
    ];
}

if (!$items) {
    mt_json_out(['ok' => false, 'error' => 'Debes incluir al menos un ítem válido.'], 400);
}

$totals = mt_calculate_totals(
    $items,
    (string) ($quoteIn['tax_mode'] ?? 'final'),
    (string) ($quoteIn['discount_type'] ?? 'clp'),
    (float) ($quoteIn['discount_value'] ?? 0)
);
$discountReason = mt_clean((string) ($quoteIn['discount_reason'] ?? ''), 100);
$validez = max(1, min(90, (int) ($quoteIn['validez_dias'] ?? 15)));
$garantia = mt_clean((string) ($quoteIn['garantia'] ?? '90 días en mano de obra'), 140);
$formaPago = mt_clean((string) ($quoteIn['forma_pago'] ?? ''), 240);
$condiciones = mt_clean((string) ($quoteIn['condiciones'] ?? ''), 1200, true);
$editId = mt_clean((string) ($quoteIn['id'] ?? ''), 40);

$cfg = mt_config(true);
$company = is_array($cfg['company'] ?? null) ? $cfg['company'] : [];
$contactWhatsapp = preg_replace('/\D+/', '', (string) ($quoteIn['contact_whatsapp'] ?? '')) ?? '';
$company = mt_apply_contact_override($company, $cfg, $contactWhatsapp);
$savedContactWa = (string) ($company['whatsapp'] ?? '');
$apiKey = trim((string) ($cfg['api2pdf_key'] ?? ''));

$existing = null;
if ($editId !== '') {
    $existing = mt_with_json_lock(mt_quotes_path(), [], static function (array $rows) use ($editId) {
        foreach ($rows as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $editId) {
                return $row;
            }
        }
        return null;
    });
}

if ($existing) {
    $id = (string) $existing['id'];
    $number = (string) $existing['number'];
    $createdAt = (string) ($existing['created_at'] ?? date('c'));
    $status = (string) ($existing['status'] ?? 'pendiente');
} else {
    $id = bin2hex(random_bytes(8));
    try {
        $number = mt_next_quote_number();
    } catch (Throwable $e) {
        mt_json_out(['ok' => false, 'error' => 'No se pudo asignar correlativo.'], 500);
    }
    $createdAt = date('c');
    $status = 'pendiente';
}

$dateDisplay = date('d/m/Y', strtotime($createdAt) ?: time());
$htmlData = [
    'number' => $number,
    'date' => $dateDisplay,
    'created_at' => $createdAt,
    'cliente' => $cliente,
    'items' => $items,
    'discount_reason' => $discountReason,
    'validez_dias' => $validez,
    'garantia' => $garantia,
    'forma_pago' => $formaPago,
    'condiciones' => $condiciones,
    'company' => $company,
] + $totals;

$previewUrl = 'preview.php?id=' . rawurlencode($id);
$fileUrl = '';
$engine = 'preview';
$warning = '';

if ($apiKey !== '' && $apiKey !== 'TU_API2PDF_KEY_AQUI' && function_exists('curl_init')) {
    $html = mt_build_quote_html($htmlData, false);
    $payload = [
        'html' => $html,
        'inlinePdf' => true,
        'fileName' => $number . '.pdf',
        'options' => [
            'marginTop' => 0.35,
            'marginBottom' => 0.35,
            'marginLeft' => 0.4,
            'marginRight' => 0.4,
            'printBackground' => true,
            'paperFormat' => 'A4',
        ],
    ];
    $ch = curl_init('https://v2.api2pdf.com/chrome/pdf/html');
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 45,
        ]);
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($errno === 0 && is_string($response)) {
            $decoded = json_decode($response, true);
            $ok = is_array($decoded) && (!empty($decoded['Success']) || !empty($decoded['success']));
            $candidate = is_array($decoded) ? (string) ($decoded['FileUrl'] ?? $decoded['fileUrl'] ?? $decoded['pdf'] ?? '') : '';
            if ($ok && $candidate !== '') {
                $fileUrl = $candidate;
                $engine = 'api2pdf';
            } else {
                $apiErr = is_array($decoded) ? trim((string) ($decoded['Error'] ?? $decoded['error'] ?? '')) : '';
                $detail = $apiErr !== '' ? $apiErr : ('HTTP ' . $httpCode);
                $warning = 'No se pudo generar en la nube (' . mt_clean($detail, 80) . '); puedes abrir y guardar el documento aquí.';
            }
        } else {
            $warning = 'Sin conexión con el servicio de PDF en la nube; puedes abrir y guardar el documento aquí.';
        }
    }
} else {
    $warning = 'Vista previa local lista (falta api2pdf_key para abrir el PDF directo en el navegador).';
}

$finalPdfUrl = $fileUrl !== '' ? $fileUrl : $previewUrl;

$record = [
    'id' => $id,
    'number' => $number,
    'status' => in_array($status, mt_valid_statuses(), true) ? $status : 'pendiente',
    'created_at' => $createdAt,
    'updated_at' => date('c'),
    'cliente' => $cliente,
    'items' => $items,
    'discount_reason' => $discountReason,
    'validez_dias' => $validez,
    'garantia' => $garantia,
    'forma_pago' => $formaPago,
    'condiciones' => $condiciones,
    'contact_whatsapp' => $savedContactWa,
    'company' => $company,
    'pdf_url' => $fileUrl !== '' ? $fileUrl : '',
    'preview_url' => $previewUrl,
    'engine' => $engine,
] + $totals;

mt_with_json_lock(mt_quotes_path(), [], static function (array $quotes) use ($record, $editId): array {
    $replaced = false;
    if ($editId !== '') {
        foreach ($quotes as &$row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $record['id']) {
                $row = $record;
                $replaced = true;
                break;
            }
        }
        unset($row);
    }
    if (!$replaced) {
        array_unshift($quotes, $record);
    }
    if (count($quotes) > 500) {
        $quotes = array_slice($quotes, 0, 500);
    }
    return ['__save' => array_values($quotes), '__return' => true];
});

mt_json_out([
    'ok' => true,
    'csrf' => mt_csrf_token(),
    'quote' => $record,
    'pdf_url' => $finalPdfUrl,
    'preview_url' => $previewUrl,
    'engine' => $engine,
    'warning' => $warning,
]);
