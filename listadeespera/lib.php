<?php
declare(strict_types=1);

function cola_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $basePath = __DIR__ . '/config.sample.php';
    /** @var array $cfgData */
    $cfgData = is_file($basePath) ? require $basePath : [];

    // Reutilizar PIN y límites desde ../cotizador/config.php si existe en producción.
    $cotizadorCfgPath = dirname(__DIR__) . '/cotizador/config.php';
    if (is_file($cotizadorCfgPath)) {
        $cotCfg = require $cotizadorCfgPath;
        if (is_array($cotCfg)) {
            $inheritKeys = ['pin_hash', 'max_pin_attempts', 'pin_lock_seconds', 'session_ttl'];
            foreach ($inheritKeys as $key) {
                if (array_key_exists($key, $cotCfg) && $cotCfg[$key] !== '') {
                    $cfgData[$key] = $cotCfg[$key];
                }
            }
            if (isset($cotCfg['company']) && is_array($cotCfg['company'])) {
                foreach (['phone', 'whatsapp'] as $ckey) {
                    if (!empty($cotCfg['company'][$ckey])) {
                        $cfgData['company'][$ckey] = $cotCfg['company'][$ckey];
                    }
                }
            }
        }
    }

    // Overrides locales específicos de /listadeespera/ si existe listadeespera/config.php.
    $localCfgPath = __DIR__ . '/config.php';
    if (is_file($localCfgPath)) {
        $localCfg = require $localCfgPath;
        if (is_array($localCfg)) {
            $cfgData = array_replace_recursive($cfgData, $localCfg);
        }
    }

    $cfg = $cfgData;
    return $cfg;
}

function cola_boot_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('sa_cola');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/listadeespera/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function cola_csrf_token(): string
{
    cola_boot_session();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function cola_csrf_ok(?string $token): bool
{
    cola_boot_session();
    $session = $_SESSION['csrf'] ?? '';
    return is_string($token) && is_string($session) && $session !== '' && hash_equals($session, $token);
}

function cola_is_authed(): bool
{
    cola_boot_session();
    $cfg = cola_config();
    $ttl = (int) ($cfg['session_ttl'] ?? 28800);
    if (empty($_SESSION['cola_authed']) || empty($_SESSION['cola_authed_at'])) {
        return false;
    }
    if ((time() - (int) $_SESSION['cola_authed_at']) > $ttl) {
        unset($_SESSION['cola_authed'], $_SESSION['cola_authed_at'], $_SESSION['cola_role']);
        return false;
    }
    return true;
}

function cola_role(): string
{
    if (!cola_is_authed()) {
        return '';
    }
    $role = (string) ($_SESSION['cola_role'] ?? 'admin');
    return in_array($role, ['admin', 'tech'], true) ? $role : '';
}

function cola_is_admin(): bool
{
    return cola_role() === 'admin';
}

function cola_is_tech(): bool
{
    return cola_role() === 'tech';
}

function cola_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function cola_json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function cola_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cola_data_dir(): string
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

function cola_jobs_path(): string
{
    return cola_data_dir() . '/jobs.json';
}

function cola_settings_path(): string
{
    return cola_data_dir() . '/settings.json';
}

/**
 * @template T
 * @param string $path
 * @param mixed $default
 * @param callable(mixed):T $mutator
 * @return T
 */
function cola_with_json_lock(string $path, $default, callable $mutator)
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
                throw new RuntimeException('No se pudo guardar el archivo de datos.');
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

function cola_get_settings(bool $ensureToken = true): array
{
    return cola_with_json_lock(cola_settings_path(), ['tech_token' => '', 'seq' => 0, 'year' => date('Y')], static function (array $settings) use ($ensureToken): array {
        $changed = false;
        if (!isset($settings['year']) || (string) $settings['year'] === '') {
            $settings['year'] = date('Y');
            $changed = true;
        }
        if (!isset($settings['seq'])) {
            $settings['seq'] = 0;
            $changed = true;
        }
        if ($ensureToken && (empty($settings['tech_token']) || !is_string($settings['tech_token']))) {
            $settings['tech_token'] = bin2hex(random_bytes(16));
            $changed = true;
        }
        if ($changed) {
            return ['__save' => $settings, '__return' => $settings];
        }
        return $settings;
    });
}

function cola_regenerate_tech_token(): string
{
    return cola_with_json_lock(cola_settings_path(), ['tech_token' => '', 'seq' => 0, 'year' => date('Y')], static function (array $settings): array {
        $settings['tech_token'] = bin2hex(random_bytes(16));
        return ['__save' => $settings, '__return' => $settings['tech_token']];
    });
}

function cola_next_job_id(): string
{
    return cola_with_json_lock(cola_settings_path(), ['tech_token' => '', 'seq' => 0, 'year' => date('Y')], static function (array $settings): array {
        $year = date('Y');
        if ((string) ($settings['year'] ?? '') !== $year) {
            $settings['year'] = $year;
            $settings['seq'] = 0;
        }
        $settings['seq'] = (int) ($settings['seq'] ?? 0) + 1;
        if (empty($settings['tech_token']) || !is_string($settings['tech_token'])) {
            $settings['tech_token'] = bin2hex(random_bytes(16));
        }
        $id = sprintf('CL-%s-%04d', $year, (int) $settings['seq']);
        return ['__save' => $settings, '__return' => $id];
    });
}

function cola_verify_tech_token(string $token): bool
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{16,64}$/', $token)) {
        return false;
    }
    $settings = cola_get_settings(true);
    $stored = (string) ($settings['tech_token'] ?? '');
    return $stored !== '' && hash_equals($stored, $token);
}

function cola_base_url(): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'www.aireacondicionadocopiapo.cl');
    return $scheme . '://' . $host . '/cola';
}

function cola_clean_text(string $raw, int $max = 300, bool $multiline = false): string
{
    $text = $multiline
        ? str_replace(["\r\n", "\r"], "\n", $raw)
        : (preg_replace('/[\r\n]+/', ' ', $raw) ?? '');
    $text = trim($text);
    return function_exists('mb_substr')
        ? mb_substr($text, 0, $max)
        : substr($text, 0, $max);
}

function cola_phone_digits(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
        $digits = '56' . $digits;
    }
    return $digits;
}

function cola_valid_states(): array
{
    return ['en_cola', 'agendado', 'instalado', 'descartado'];
}

function cola_sort_jobs_fifo(array $jobs): array
{
    usort($jobs, static function (array $a, array $b): int {
        $ca = (int) ($a['created_at'] ?? 0);
        $cb = (int) ($b['created_at'] ?? 0);
        if ($ca !== $cb) {
            return $ca <=> $cb;
        }
        return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
    });
    return array_values($jobs);
}

/**
 * Filtra campos sensibles antes de entregar trabajos al técnico.
 * Nunca expone comision ni comision_pagada.
 */
function cola_public_job_for_tech(array $job): array
{
    return [
        'id' => (string) ($job['id'] ?? ''),
        'created_at' => (int) ($job['created_at'] ?? 0),
        'created_iso' => (string) ($job['created_iso'] ?? ''),
        'updated_at' => (int) ($job['updated_at'] ?? 0),
        'scheduled_for' => (string) ($job['scheduled_for'] ?? ''),
        'completed_at' => $job['completed_at'] ?? null,
        'nombre' => (string) ($job['nombre'] ?? ''),
        'telefono' => (string) ($job['telefono'] ?? ''),
        'sector' => (string) ($job['sector'] ?? ''),
        'direccion' => (string) ($job['direccion'] ?? ''),
        'servicio_key' => (string) ($job['servicio_key'] ?? 'otro'),
        'servicio_label' => (string) ($job['servicio_label'] ?? ''),
        'cantidad' => (int) ($job['cantidad'] ?? 1),
        'traslado' => (int) ($job['traslado'] ?? 0),
        'precio_cliente' => (int) ($job['precio_cliente'] ?? 0),
        'notas_admin' => (string) ($job['notas_admin'] ?? ''),
        'notas_tecnico' => (string) ($job['notas_tecnico'] ?? ''),
        'estado' => (string) ($job['estado'] ?? 'en_cola'),
    ];
}

function cola_compute_metrics(array $jobs): array
{
    $enCola = 0;
    $agendados = 0;
    $instalados = 0;
    $descartados = 0;
    $pendientesCobro = 0;
    $montoPorCobrar = 0;
    $montoCobradoTotal = 0;

    foreach ($jobs as $job) {
        $estado = (string) ($job['estado'] ?? 'en_cola');
        $comision = max(0, (int) ($job['comision'] ?? 0));
        $pagada = !empty($job['comision_pagada']);

        if ($estado === 'en_cola') {
            $enCola++;
        } elseif ($estado === 'agendado') {
            $agendados++;
        } elseif ($estado === 'instalado') {
            $instalados++;
            if ($pagada) {
                $montoCobradoTotal += $comision;
            } else {
                $montoPorCobrar += $comision;
                if ($comision > 0) {
                    $pendientesCobro++;
                }
            }
        } elseif ($estado === 'descartado') {
            $descartados++;
        }
    }

    return [
        'en_cola' => $enCola,
        'agendados' => $agendados,
        'instalados' => $instalados,
        'descartados' => $descartados,
        'instalados_pendientes_cobro' => $pendientesCobro,
        'monto_por_cobrar' => $montoPorCobrar,
        'monto_cobrado_total' => $montoCobradoTotal,
    ];
}

/**
 * Lee hasta 15 leads recientes desde ../data/leads.jsonl (si existe) para importarlos en 1 clic.
 */
function cola_read_recent_web_leads(array $existingJobs): array
{
    $path = dirname(__DIR__) . '/data/leads.jsonl';
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $importedKeys = [];
    foreach ($existingJobs as $job) {
        if (!empty($job['source_key'])) {
            $importedKeys[(string) $job['source_key']] = true;
        }
    }

    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines) || empty($lines)) {
        return [];
    }

    $leads = [];
    for ($i = count($lines) - 1; $i >= 0 && count($leads) < 15; $i--) {
        $row = json_decode($lines[$i], true);
        if (!is_array($row)) {
            continue;
        }
        if (isset($row['event'])) {
            continue;
        }
        $nombre = cola_clean_text((string) ($row['nombre'] ?? ''), 120);
        $telefono = cola_clean_text((string) ($row['telefono'] ?? ''), 40);
        if ($nombre === '' && $telefono === '') {
            continue;
        }
        $ts = (string) ($row['ts'] ?? '');
        $sourceKey = md5($ts . '|' . cola_phone_digits($telefono) . '|' . $nombre);
        if (isset($importedKeys[$sourceKey])) {
            continue;
        }
        $leads[] = [
            'source_key' => $sourceKey,
            'ts' => $ts,
            'nombre' => $nombre,
            'telefono' => $telefono,
            'servicio' => cola_clean_text((string) ($row['servicio'] ?? ''), 120),
            'comuna' => cola_clean_text((string) ($row['comuna'] ?? ''), 80),
            'capacidad_btu' => cola_clean_text((string) ($row['capacidad_btu'] ?? ''), 40),
            'mensaje' => cola_clean_text((string) ($row['mensaje'] ?? ''), 400, true),
        ];
    }

    return $leads;
}
