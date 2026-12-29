<?php
declare(strict_types=1);

function mt_data_dir(): string
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

function mt_quotes_path(): string
{
    return mt_data_dir() . '/quotes.json';
}

function mt_meta_path(): string
{
    return mt_data_dir() . '/meta.json';
}

function mt_settings_path(): string
{
    return mt_data_dir() . '/settings.json';
}

function mt_load_settings_file(): array
{
    $path = mt_settings_path();
    if (!is_file($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    $decoded = json_decode($raw !== false ? $raw : '{}', true);
    return is_array($decoded) ? $decoded : [];
}

function mt_config(bool $reload = false): array
{
    static $cfg = null;
    if ($cfg !== null && !$reload) {
        return $cfg;
    }

    $basePath = __DIR__ . '/config.sample.php';
    /** @var array $data */
    $data = is_file($basePath) ? require $basePath : [];

    // Heredar api2pdf_key y pin_hash inicial desde ../cotizador/config.php si existe en producción.
    $legacyPath = dirname(__DIR__) . '/cotizador/config.php';
    if (is_file($legacyPath)) {
        $legacy = require $legacyPath;
        if (is_array($legacy)) {
            if (!empty($legacy['api2pdf_key']) && $legacy['api2pdf_key'] !== 'TU_API2PDF_KEY_AQUI') {
                $data['api2pdf_key'] = $legacy['api2pdf_key'];
            }
            if (!empty($legacy['pin_hash'])) {
                $data['pin_hash'] = $legacy['pin_hash'];
            }
            foreach (['max_pin_attempts', 'pin_lock_seconds', 'session_ttl'] as $k) {
                if (array_key_exists($k, $legacy)) {
                    $data[$k] = $legacy[$k];
                }
            }
        }
    }

    // Overrides en archivo config.php propio si existe.
    $localPath = __DIR__ . '/config.php';
    if (is_file($localPath)) {
        $local = require $localPath;
        if (is_array($local)) {
            $data = array_replace_recursive($data, $local);
        }
    }

    // Ajustes editables desde la web (PIN propio y datos de empresa en el PDF).
    $settings = mt_load_settings_file();
    if (!empty($settings['pin_hash']) && is_string($settings['pin_hash'])) {
        $data['pin_hash'] = $settings['pin_hash'];
    }
    if (!empty($settings['company']) && is_array($settings['company'])) {
        foreach (['name', 'tagline', 'footer', 'phone', 'whatsapp', 'rut', 'email', 'address', 'bank_details'] as $ck) {
            if (array_key_exists($ck, $settings['company']) && is_string($settings['company'][$ck])) {
                $data['company'][$ck] = $settings['company'][$ck];
            }
        }
    }

    $cfg = $data;
    return $cfg;
}

function mt_boot_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('mt_cotizador');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/cotizador-multitecnica/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function mt_csrf_token(): string
{
    mt_boot_session();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function mt_csrf_ok(?string $token): bool
{
    mt_boot_session();
    $session = $_SESSION['csrf'] ?? '';
    return is_string($token) && is_string($session) && $session !== '' && hash_equals($session, $token);
}

function mt_is_authed(): bool
{
    mt_boot_session();
    $cfg = mt_config();
    $ttl = (int) ($cfg['session_ttl'] ?? 28800);
    if (empty($_SESSION['mt_authed']) || empty($_SESSION['mt_authed_at'])) {
        return false;
    }
    if ((time() - (int) $_SESSION['mt_authed_at']) > $ttl) {
        unset($_SESSION['mt_authed'], $_SESSION['mt_authed_at']);
        return false;
    }
    return true;
}

function mt_require_auth_json(): void
{
    if (mt_is_authed()) {
        return;
    }
    mt_json_out(['ok' => false, 'error' => 'Sesión expirada. Vuelve a ingresar el PIN.'], 401);
}

function mt_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function mt_json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function mt_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mt_clp(int $amount): string
{
    $sign = $amount < 0 ? '-' : '';
    return $sign . '$' . number_format(abs($amount), 0, ',', '.');
}

function mt_clean(string $raw, int $max = 300, bool $multiline = false): string
{
    $txt = $multiline
        ? str_replace(["\r\n", "\r"], "\n", $raw)
        : (preg_replace('/[\r\n]+/', ' ', $raw) ?? '');
    $txt = trim($txt);
    return function_exists('mb_substr')
        ? mb_substr($txt, 0, $max)
        : substr($txt, 0, $max);
}

/**
 * @template T
 * @param string $path
 * @param mixed $default
 * @param callable(mixed):T $mutator
 * @return T
 */
function mt_with_json_lock(string $path, $default, callable $mutator)
{
    $lockPath = $path . '.lock';
    $lock = fopen($lockPath, 'c+');
    if ($lock === false) {
        throw new RuntimeException('No se pudo abrir el bloqueo de datos.');
    }
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException('No se pudo bloquear el archivo de datos.');
    }
    try {
        $data = $default;
        if (is_file($path)) {
            $raw = file_get_contents($path);
            $decoded = json_decode($raw !== false ? $raw : '', true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        $result = $mutator($data);
        if (is_array($result) && array_key_exists('__save', $result)) {
            $json = json_encode($result['__save'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                throw new RuntimeException('No se pudo serializar los datos.');
            }
            file_put_contents($path, $json, LOCK_EX);
            return $result['__return'] ?? true;
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function mt_next_quote_number(): string
{
    $cfg = mt_config();
    $prefix = (string) ($cfg['quote_prefix'] ?? 'MT');
    $year = date('Y');
    return mt_with_json_lock(mt_meta_path(), ['year' => $year, 'seq' => (int) ($cfg['next_number'] ?? 1) - 1], static function (array $meta) use ($prefix, $year): array {
        if ((string) ($meta['year'] ?? '') !== $year) {
            $meta['year'] = $year;
            $meta['seq'] = 0;
        }
        $meta['seq'] = (int) ($meta['seq'] ?? 0) + 1;
        $num = sprintf('%s-%s-%04d', $prefix, $year, (int) $meta['seq']);
        return ['__save' => $meta, '__return' => $num];
    });
}

function mt_valid_tax_modes(): array
{
    return ['final', 'neto_mas_iva', 'iva_incluido'];
}

function mt_valid_statuses(): array
{
    return ['pendiente', 'aceptada', 'rechazada'];
}

function mt_contacts(array $cfg): array
{
    $contacts = is_array($cfg['contacts'] ?? null) ? $cfg['contacts'] : [];
    $out = [];
    foreach ($contacts as $c) {
        if (!is_array($c)) {
            continue;
        }
        $phone = trim((string) ($c['phone'] ?? ''));
        $wa = preg_replace('/\D+/', '', (string) ($c['whatsapp'] ?? $phone)) ?? '';
        if ($phone === '' || $wa === '') {
            continue;
        }
        $out[] = [
            'label' => trim((string) ($c['label'] ?? $phone)) ?: $phone,
            'phone' => $phone,
            'whatsapp' => $wa,
        ];
    }
    if (!$out) {
        $co = is_array($cfg['company'] ?? null) ? $cfg['company'] : [];
        $phone = trim((string) ($co['phone'] ?? '+56 9 9428 4048'));
        $wa = preg_replace('/\D+/', '', (string) ($co['whatsapp'] ?? $phone)) ?? '56994284048';
        $out[] = ['label' => $phone, 'phone' => $phone, 'whatsapp' => $wa];
    }
    return $out;
}

/**
 * Aplica el número de WhatsApp elegido al emitir la cotización sobre los datos de la empresa.
 */
function mt_apply_contact_override(array $company, array $cfg, string $selectedWhatsapp): array
{
    $needle = preg_replace('/\D+/', '', $selectedWhatsapp) ?? '';
    if ($needle === '') {
        return $company;
    }
    foreach (mt_contacts($cfg) as $c) {
        if ($c['whatsapp'] === $needle) {
            $company['phone'] = $c['phone'];
            $company['whatsapp'] = $c['whatsapp'];
            break;
        }
    }
    return $company;
}

/**
 * Calcula totales en los 3 modos de IVA + descuento opcional (CLP o %).
 */
function mt_calculate_totals(array $items, string $taxMode, string $discountType, float $discountValue): array
{
    if (!in_array($taxMode, mt_valid_tax_modes(), true)) {
        $taxMode = 'final';
    }
    if ($discountType !== 'pct') {
        $discountType = 'clp';
    }

    $itemsSum = 0;
    foreach ($items as $item) {
        $itemsSum += max(0, (int) ($item['subtotal'] ?? 0));
    }

    $discountValue = max(0.0, $discountValue);
    $discountAmount = $discountType === 'pct'
        ? (int) round($itemsSum * min(100.0, $discountValue) / 100.0)
        : (int) round(min((float) $itemsSum, $discountValue));

    $afterDiscount = max(0, $itemsSum - $discountAmount);

    if ($taxMode === 'neto_mas_iva') {
        $neto = $afterDiscount;
        $iva = (int) round($neto * 0.19);
        $total = $neto + $iva;
    } elseif ($taxMode === 'iva_incluido') {
        $total = $afterDiscount;
        $neto = (int) round($total / 1.19);
        $iva = $total - $neto;
    } else {
        // Valores finales / boleta (sin sumar IVA extra)
        $neto = $afterDiscount;
        $iva = 0;
        $total = $afterDiscount;
    }

    return [
        'tax_mode' => $taxMode,
        'discount_type' => $discountType,
        'discount_value' => $discountValue,
        'items_sum' => $itemsSum,
        'discount_amount' => $discountAmount,
        'neto' => $neto,
        'iva' => $iva,
        'total' => $total,
    ];
}

function mt_format_item_desc(string $raw): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($raw));
    if ($text === '') {
        return '';
    }
    $lines = explode("\n", $text);
    $out = [];
    $titleDone = false;
    foreach ($lines as $line) {
        $trimmed = rtrim($line);
        if ($trimmed === '') {
            $out[] = '<br>';
            continue;
        }
        $escaped = mt_h($trimmed);
        if (preg_match('/^([•\-\*]|\d+[\.\)])\s+/u', $trimmed)) {
            $out[] = '<span class="bullet">' . $escaped . '</span>';
        } elseif (!$titleDone) {
            // La primera línea del ítem se destaca como título.
            $out[] = '<span class="it-title">' . $escaped . '</span>';
        } else {
            $out[] = $escaped . '<br>';
        }
        $titleDone = true;
    }
    $html = implode('', $out);
    return preg_replace('/(?:<br>)+$/', '', $html) ?? $html;
}

function mt_fmt_qty($qty): string
{
    $q = (float) $qty;
    if (floor($q) === $q) {
        return (string) (int) $q;
    }
    return str_replace('.', ',', rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.'));
}

/**
 * Construye el HTML de la cotización MultiTécnica (documento PDF).
 * Se usa tanto para Api2Pdf como para preview.php (impresión directa a PDF).
 */
function mt_build_quote_html(array $data, bool $forPrintView = false): string
{
    $company = is_array($data['company'] ?? null) ? $data['company'] : [];
    $cliente = is_array($data['cliente'] ?? null) ? $data['cliente'] : [];
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $taxMode = (string) ($data['tax_mode'] ?? 'final');
    $discountAmount = (int) ($data['discount_amount'] ?? 0);
    $discountReason = trim((string) ($data['discount_reason'] ?? ''));

    $companyName = mt_h((string) ($company['name'] ?? 'MultiTécnica'));
    $tagline = mt_h((string) ($company['tagline'] ?? 'Climatización y Servicio Técnico'));
    $footer = mt_h((string) ($company['footer'] ?? 'MultiTécnica · Climatización y Servicio Técnico · Copiapó, Atacama'));
    $phone = trim((string) ($company['phone'] ?? ''));
    $email = trim((string) ($company['email'] ?? ''));
    $rutCo = trim((string) ($company['rut'] ?? ''));
    $address = trim((string) ($company['address'] ?? ''));
    $bankDetails = trim((string) ($company['bank_details'] ?? ''));

    $number = (string) ($data['number'] ?? 'BORRADOR');
    $validez = max(1, (int) ($data['validez_dias'] ?? 15));
    $createdTs = !empty($data['created_at']) ? (strtotime((string) $data['created_at']) ?: time()) : time();
    $dateDisplay = (string) ($data['date'] ?? date('d/m/Y', $createdTs));
    $validUntil = date('d/m/Y', $createdTs + $validez * 86400);
    $garantia = trim((string) ($data['garantia'] ?? '90 días en mano de obra'));
    $formaPago = trim((string) ($data['forma_pago'] ?? ''));
    $condiciones = trim((string) ($data['condiciones'] ?? ''));

    $logoSrc = '';
    $logoCandidates = [
        dirname(__DIR__) . '/img/logo-multitecnica-pdf.png' => 'image/png',
        dirname(__DIR__) . '/img/logo-multitecnica.webp' => 'image/webp',
    ];
    foreach ($logoCandidates as $logoPath => $logoMime) {
        if (is_readable($logoPath)) {
            $logoSrc = 'data:' . $logoMime . ';base64,' . base64_encode((string) file_get_contents($logoPath));
            break;
        }
    }

    // Ítems
    $priceColHeader = $taxMode === 'neto_mas_iva' ? 'P. unit. neto' : 'P. unitario';
    $rows = '';
    $i = 0;
    foreach ($items as $item) {
        $i++;
        $rows .= '<tr>'
            . '<td class="idx">' . sprintf('%02d', $i) . '</td>'
            . '<td class="desc">' . mt_format_item_desc((string) ($item['descripcion'] ?? '')) . '</td>'
            . '<td class="num">' . mt_h(mt_fmt_qty($item['cantidad'] ?? 0)) . '</td>'
            . '<td class="num">' . mt_h(mt_clp((int) ($item['precio'] ?? 0))) . '</td>'
            . '<td class="num sub">' . mt_h(mt_clp((int) ($item['subtotal'] ?? 0))) . '</td>'
            . '</tr>';
    }

    // Totales
    $itemsSum = (int) ($data['items_sum'] ?? $data['neto'] ?? 0);
    $totalsRows = '';
    if ($discountAmount > 0) {
        $totalsRows .= '<tr><td>Subtotal</td><td class="num">' . mt_h(mt_clp($itemsSum)) . '</td></tr>';
        $labelDisc = 'Descuento';
        if (($data['discount_type'] ?? 'clp') === 'pct' && !empty($data['discount_value'])) {
            $labelDisc .= ' (' . mt_h((string) $data['discount_value']) . '%)';
        }
        if ($discountReason !== '') {
            $labelDisc .= ' · ' . mt_h($discountReason);
        }
        $totalsRows .= '<tr class="disc"><td>' . $labelDisc . '</td><td class="num">-' . mt_h(mt_clp($discountAmount)) . '</td></tr>';
    }
    if ($taxMode === 'neto_mas_iva') {
        $totalsRows .= '<tr><td>Neto</td><td class="num">' . mt_h(mt_clp((int) ($data['neto'] ?? 0))) . '</td></tr>';
        $totalsRows .= '<tr><td>IVA 19%</td><td class="num">' . mt_h(mt_clp((int) ($data['iva'] ?? 0))) . '</td></tr>';
        $grandLabel = 'Total a pagar';
        $taxNote = 'Valores netos + IVA 19% · CLP';
    } elseif ($taxMode === 'iva_incluido') {
        $totalsRows .= '<tr><td>Neto (ref.)</td><td class="num">' . mt_h(mt_clp((int) ($data['neto'] ?? 0))) . '</td></tr>';
        $totalsRows .= '<tr><td>IVA 19% incluido</td><td class="num">' . mt_h(mt_clp((int) ($data['iva'] ?? 0))) . '</td></tr>';
        $grandLabel = 'Total IVA incluido';
        $taxNote = 'Valores con IVA 19% incluido · CLP';
    } else {
        $grandLabel = 'Total final';
        $taxNote = 'Valores finales en pesos chilenos (CLP)';
    }
    $totalsTable = $totalsRows !== '' ? '<table class="totals">' . $totalsRows . '</table>' : '';
    $grandBox = '<div class="grand"><span>' . $grandLabel . '</span><strong>' . mt_h(mt_clp((int) ($data['total'] ?? 0))) . '</strong></div>';

    // Emisor
    $emisor = '<div class="name">' . $companyName . '</div>';
    if ($phone !== '') {
        $emisor .= '<div class="kv"><span>WhatsApp</span><b>' . mt_h($phone) . '</b></div>';
    }
    if ($rutCo !== '') {
        $emisor .= '<div class="kv"><span>RUT</span><b>' . mt_h($rutCo) . '</b></div>';
    }
    if ($email !== '') {
        $emisor .= '<div class="kv"><span>Email</span><b>' . mt_h($email) . '</b></div>';
    }
    if ($address !== '') {
        $emisor .= '<div class="kv"><span>Dirección</span><b>' . mt_h($address) . '</b></div>';
    }

    // Cliente
    $clientHtml = '<div class="name">' . mt_h((string) ($cliente['nombre'] ?? '—')) . '</div>';
    foreach ([['rut', 'RUT'], ['telefono', 'WhatsApp'], ['direccion', 'Dirección'], ['email', 'Email']] as [$key, $label]) {
        if (!empty($cliente[$key])) {
            $clientHtml .= '<div class="kv"><span>' . $label . '</span><b>' . mt_h((string) $cliente[$key]) . '</b></div>';
        }
    }

    // Íconos (SVG inline, sin dependencias externas)
    $icoShield = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0095eb" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>';
    $icoClock = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0095eb" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    $icoChat = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1fae58" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 1-13.5 7.8L3 21l1.3-4.4A9 9 0 1 1 21 12z"/></svg>';

    $trust = '<div class="trust">'
        . '<div>' . $icoShield . '<span>Técnicos con certificación SEC</span></div>'
        . ($garantia !== '' ? '<div>' . $icoClock . '<span>Garantía: ' . mt_h($garantia) . '</span></div>' : '')
        . '<div>' . $icoChat . '<span>Atención y coordinación por WhatsApp</span></div>'
        . '</div>';

    // Condiciones + transferencia
    $condsHtml = '<div class="card"><h2>Condiciones</h2>'
        . '<p><strong>Validez:</strong> ' . $validez . ' días (hasta ' . mt_h($validUntil) . ')</p>'
        . ($garantia !== '' ? '<p><strong>Garantía:</strong> ' . mt_h($garantia) . '</p>' : '')
        . ($formaPago !== '' ? '<p><strong>Forma de pago:</strong> ' . mt_h($formaPago) . '</p>' : '')
        . ($condiciones !== '' ? '<p class="extra">' . nl2br(mt_h($condiciones)) . '</p>' : '')
        . '</div>';
    $bankHtml = $bankDetails !== ''
        ? '<div class="card card--bank"><h2>Datos para transferencia</h2><p>' . nl2br(mt_h($bankDetails)) . '</p></div>'
        : '';
    $infoClass = $bankHtml !== '' ? 'info' : 'info single';

    $cta = $phone !== ''
        ? '<div class="cta">' . str_replace('width="16" height="16"', 'width="22" height="22"', $icoChat)
            . '<div><b>Confirmación y consultas:</b> Para aprobar esta cotización o resolver cualquier duda, comuníquese por WhatsApp al <b>' . mt_h($phone) . '</b> indicando el número <b>' . mt_h($number) . '</b>.</div></div>'
        : '';

    $brandMark = $logoSrc !== ''
        ? '<img class="logo" src="' . $logoSrc . '" width="200" height="57" alt="' . $companyName . '">'
        : '<div class="logo-text">' . $companyName . '</div>';

    $printToolbar = '';
    $printBodyClass = '';
    if ($forPrintView) {
        $printBodyClass = ' class="is-preview"';
        $printToolbar = '<div class="print-bar no-print">'
            . '<span>Cotización ' . mt_h($number) . '</span>'
            . '<div class="print-bar__btns">'
            . '<button type="button" onclick="window.print()">Descargar PDF</button>'
            . '<button type="button" class="btn-close" onclick="window.close()">Cerrar</button>'
            . '</div></div>';
    }

    return '<!doctype html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Cotización ' . mt_h($number) . ' · ' . $companyName . '</title>'
        . '<style>
      *{box-sizing:border-box}
      html,body{margin:0;padding:0;background:#fff}
      body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#0f172a;font-size:11px;line-height:1.45;-webkit-print-color-adjust:exact;print-color-adjust:exact}
      body.is-preview{background:#e7edf5;padding:18px 12px 36px}
      .print-bar{position:sticky;top:0;z-index:10;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;max-width:794px;margin:0 auto 14px;padding:10px 14px;border-radius:12px;background:#08246b;color:#fff;font-weight:700;font-size:13px;box-shadow:0 10px 26px rgba(8,36,107,0.24)}
      .print-bar__btns{display:flex;gap:8px}
      .print-bar button{border:0;border-radius:8px;padding:8px 14px;font-weight:800;font-size:12.5px;cursor:pointer;background:#0095eb;color:#fff}
      .print-bar .btn-close{background:rgba(255,255,255,0.18)}
      .sheet{background:#fff}
      body.is-preview .sheet{max-width:794px;margin:0 auto;padding:28px 32px;border-radius:14px;box-shadow:0 14px 36px rgba(8,36,107,0.12)}
      .stripe{height:6px;border-radius:6px;background:linear-gradient(90deg,#08246b 0%,#0095eb 70%,#38bdf8 100%);margin-bottom:16px}
      .head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:16px}
      .logo{width:200px;height:57px;object-fit:contain;display:block}
      .logo-text{font-size:22px;font-weight:900;color:#08246b}
      .tag{margin:4px 0 0;color:#0072bc;font-weight:700;font-size:9.5px;letter-spacing:0.08em;text-transform:uppercase}
      .doc{text-align:right}
      .doc h1{margin:0;font-size:24px;line-height:1;letter-spacing:0.16em;color:#08246b;font-weight:900}
      .doc .no{display:inline-block;margin-top:8px;padding:4px 12px;border-radius:999px;background:#08246b;color:#fff;font-weight:800;font-size:11.5px;letter-spacing:0.03em}
      .doc .dates{margin-top:8px;display:grid;grid-template-columns:auto auto;gap:2px 10px;justify-content:end;font-size:10.5px;color:#64748b}
      .doc .dates b{color:#0f172a;text-align:right}
      .parties{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px}
      .card{border:1px solid #dbe5f1;border-radius:10px;padding:11px 13px;background:#f8fbff}
      .card--client{border-color:#bfdcf5;background:#eff7fe;border-left:4px solid #0095eb}
      .card--bank{border-left:4px solid #1fae58;background:#f4fbf7;border-color:#cdebd9}
      .card h2{margin:0 0 6px;font-size:9px;letter-spacing:0.14em;text-transform:uppercase;color:#0072bc}
      .card p{margin:0 0 3px;font-size:10.3px;color:#334155}
      .card .extra{margin-top:5px;color:#475569}
      .name{font-size:13px;font-weight:800;color:#08246b;margin-bottom:4px}
      .kv{display:flex;gap:8px;font-size:10.5px;color:#334155;margin-top:1px}
      .kv span{color:#64748b;min-width:58px}
      .kv b{font-weight:600;color:#0f172a;overflow-wrap:anywhere}
      table.items{width:100%;border-collapse:separate;border-spacing:0;margin:0 0 14px;border:1px solid #dbe5f1;border-radius:10px;overflow:hidden}
      .items thead{display:table-header-group}
      .items th{background:#08246b;color:#fff;text-align:left;font-size:9px;font-weight:800;letter-spacing:0.1em;text-transform:uppercase;padding:9px 10px}
      .items th.num{text-align:right}
      .items td{padding:10px;border-top:1px solid #e6edf6;vertical-align:top}
      .items tbody tr:first-child td{border-top:0}
      .items tbody tr:nth-child(even) td{background:#f8fbff}
      .items tr{break-inside:avoid;page-break-inside:avoid}
      .idx{width:1%;color:#0095eb;font-weight:900;font-size:11px}
      .desc{overflow-wrap:anywhere;color:#475569;font-size:10.3px}
      .desc .it-title{display:block;color:#08246b;font-weight:800;font-size:11.5px;margin-bottom:3px}
      .desc .bullet{display:block;padding-left:11px;text-indent:-11px;margin:1px 0}
      .num{text-align:right;white-space:nowrap;width:1%;font-size:11px}
      .items td.sub{font-weight:800;color:#08246b}
      .summary{display:grid;grid-template-columns:1fr 280px;gap:16px;align-items:end;break-inside:avoid;page-break-inside:avoid;margin-bottom:14px}
      .totals{width:100%;border-collapse:collapse}
      .totals td{padding:4px 2px;font-size:11px;color:#334155;border-bottom:1px dashed #dbe5f1}
      .totals .disc td{color:#b45309;font-weight:700}
      .grand{margin-top:8px;border-radius:10px;background:linear-gradient(135deg,#08246b,#0a3a9e);color:#fff;padding:12px 14px;display:flex;justify-content:space-between;align-items:center;gap:10px}
      .grand span{font-size:9.5px;letter-spacing:0.12em;text-transform:uppercase;font-weight:700;opacity:0.92}
      .grand strong{font-size:21px;font-weight:900;letter-spacing:0.01em}
      .tax-note{margin-top:5px;font-size:9.3px;color:#64748b;text-align:right}
      .trust{display:grid;gap:6px}
      .trust div{display:flex;align-items:center;gap:8px;padding:7px 10px;border-radius:8px;background:#f1f7fd;font-size:10.3px;color:#0f172a;font-weight:600}
      .trust svg{flex:none}
      .info{display:grid;grid-template-columns:1fr 1fr;gap:12px;break-inside:avoid;page-break-inside:avoid;margin-bottom:12px}
      .info.single{grid-template-columns:1fr}
      .cta{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:10px;background:#ecfdf3;border:1px solid #b7ebcb;color:#14532d;font-size:10.8px;break-inside:avoid;page-break-inside:avoid;margin-bottom:14px}
      .cta svg{flex:none}
      .cta b{color:#0f5132}
      .foot{display:flex;justify-content:space-between;align-items:center;gap:10px;padding-top:9px;border-top:2px solid #0095eb;font-size:9.3px;color:#64748b}
      .foot strong{color:#08246b}
      .table-scroll{width:100%}
      @media screen and (max-width:640px){
        body.is-preview{padding:10px 8px 28px}
        .print-bar{border-radius:10px;padding:10px 12px;gap:8px;margin-bottom:10px}
        .print-bar__btns{width:100%;justify-content:flex-end}
        body.is-preview .sheet{padding:18px 14px;border-radius:12px}
        .stripe{margin-bottom:14px}
        .head{flex-direction:column;align-items:flex-start;gap:12px;margin-bottom:14px}
        .logo{width:176px;height:auto}
        .doc{text-align:left;width:100%}
        .doc h1{font-size:20px;letter-spacing:0.12em}
        .doc .dates{justify-content:start}
        .doc .dates b{text-align:left}
        .parties{grid-template-columns:1fr;gap:10px;margin-bottom:14px}
        .kv span{min-width:70px;flex:none}
        .kv b{word-break:normal;overflow-wrap:break-word}
        .table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 0 14px;border:1px solid #dbe5f1;border-radius:10px}
        .table-scroll table.items{min-width:520px;margin:0;border:0;border-radius:0}
        .summary{grid-template-columns:1fr;gap:12px}
        .grand strong{font-size:18px}
        .info{grid-template-columns:1fr;gap:10px}
        .foot{flex-direction:column;align-items:flex-start;gap:4px}
      }
      @media print{
        .no-print{display:none!important}
        body.is-preview{background:#fff;padding:0}
        body.is-preview .sheet{max-width:none;margin:0;padding:0;box-shadow:none;border-radius:0}
        .table-scroll{overflow:visible;border:0;margin:0}
        @page{size:A4;margin:11mm}
      }
    </style></head><body' . $printBodyClass . '>'
        . $printToolbar
        . '<div class="sheet">'
        . '<div class="stripe"></div>'
        . '<div class="head">'
        . '<div class="brand">' . $brandMark . ($logoSrc === '' ? '<p class="tag">' . $tagline . '</p>' : '') . '</div>'
        . '<div class="doc"><h1>COTIZACIÓN</h1><div class="no">N° ' . mt_h($number) . '</div>'
        . '<div class="dates"><span>Emisión</span><b>' . mt_h($dateDisplay) . '</b><span>Válida hasta</span><b>' . mt_h($validUntil) . '</b></div></div>'
        . '</div>'
        . '<div class="parties">'
        . '<div class="card"><h2>Emitido por</h2>' . $emisor . '</div>'
        . '<div class="card card--client"><h2>Cliente</h2>' . $clientHtml . '</div>'
        . '</div>'
        . '<div class="table-scroll"><table class="items"><thead><tr><th>#</th><th>Descripción</th><th class="num">Cant.</th><th class="num">' . $priceColHeader . '</th><th class="num">Subtotal</th></tr></thead>'
        . '<tbody>' . $rows . '</tbody></table></div>'
        . '<div class="summary">' . $trust . '<div>' . $totalsTable . $grandBox . '<div class="tax-note">' . $taxNote . '</div></div></div>'
        . '<div class="' . $infoClass . '">' . $condsHtml . $bankHtml . '</div>'
        . $cta
        . '<div class="foot"><span>' . $footer . '</span><strong>' . mt_h($number) . '</strong></div>'
        . '</div>'
        . ($forPrintView && !empty($_GET['print']) ? '<script>window.addEventListener("load",function(){window.setTimeout(function(){window.print();},250);});</script>' : '')
        . '</body></html>';
}

/**
 * Lee clientes activos desde ../cola/data/jobs.json (sin exponer comisiones).
 */
function mt_read_cola_clients(): array
{
    $path = dirname(__DIR__) . '/cola/data/jobs.json';
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    $rows = json_decode($raw !== false ? $raw : '[]', true);
    if (!is_array($rows)) {
        return [];
    }
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $estado = (string) ($row['estado'] ?? '');
        if ($estado !== 'en_cola' && $estado !== 'agendado') {
            continue;
        }
        $out[] = [
            'id' => (string) ($row['id'] ?? ''),
            'estado' => $estado,
            'nombre' => (string) ($row['nombre'] ?? ''),
            'telefono' => (string) ($row['telefono'] ?? ''),
            'sector' => (string) ($row['sector'] ?? ''),
            'direccion' => (string) ($row['direccion'] ?? ''),
            'servicio_key' => (string) ($row['servicio_key'] ?? ''),
            'servicio_label' => (string) ($row['servicio_label'] ?? ''),
            'cantidad' => max(1, (int) ($row['cantidad'] ?? 1)),
            'traslado' => max(0, (int) ($row['traslado'] ?? 0)),
            'precio_cliente' => max(0, (int) ($row['precio_cliente'] ?? 0)),
            'created_at' => (int) ($row['created_at'] ?? 0),
        ];
    }
    usort($out, static fn(array $a, array $b): int => $a['created_at'] <=> $b['created_at']);
    return $out;
}
