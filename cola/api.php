<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

header('Cache-Control: no-store');

$cfg = cola_config();
$catalog = is_array($cfg['catalog'] ?? null) ? $cfg['catalog'] : [];
$defaultCommission = (int) ($cfg['default_commission'] ?? 20000);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = $method === 'POST' ? cola_json_body() : [];
$action = (string) ($body['action'] ?? $_GET['action'] ?? 'list');

// --- MODO TÉCNICO (token en URL/header/body, sin acceso a comisiones) ---
if ($action === 'tech_list' || $action === 'tech_update') {
    $token = (string) ($body['token'] ?? $_GET['t'] ?? $_SERVER['HTTP_X_TECH_TOKEN'] ?? '');
    if (!cola_verify_tech_token($token)) {
        cola_json_out(['ok' => false, 'error' => 'Enlace no válido o actualizado.'], 403);
    }

    if ($action === 'tech_list') {
        $jobs = cola_with_json_lock(cola_jobs_path(), [], static fn(array $rows): array => $rows);
        $enCola = [];
        $agendados = [];
        $instalados = [];

        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $estado = (string) ($job['estado'] ?? 'en_cola');
            if ($estado === 'en_cola') {
                $enCola[] = cola_public_job_for_tech($job);
            } elseif ($estado === 'agendado') {
                $agendados[] = cola_public_job_for_tech($job);
            } elseif ($estado === 'instalado') {
                $instalados[] = cola_public_job_for_tech($job);
            }
        }

        // En espera: estrictamente FIFO (más antiguo esperando arriba #1).
        $enCola = cola_sort_jobs_fifo($enCola);
        usort($agendados, static fn(array $a, array $b): int => ((int) $a['updated_at']) <=> ((int) $b['updated_at']));
        usort($instalados, static fn(array $a, array $b): int => ((int) ($b['completed_at'] ?? $b['updated_at'])) <=> ((int) ($a['completed_at'] ?? $a['updated_at'])));
        $instalados = array_slice($instalados, 0, 15);

        cola_json_out([
            'ok' => true,
            'server_time' => time(),
            'en_cola' => $enCola,
            'agendados' => $agendados,
            'instalados' => $instalados,
        ]);
    }

    if ($method !== 'POST') {
        cola_json_out(['ok' => false, 'error' => 'Método no permitido.'], 405);
    }

    $id = cola_clean_text((string) ($body['id'] ?? ''), 60);
    if ($id === '') {
        cola_json_out(['ok' => false, 'error' => 'Falta el identificador del trabajo.'], 400);
    }

    $validStates = cola_valid_states();
    $updated = cola_with_json_lock(cola_jobs_path(), [], static function (array $jobs) use ($id, $body, $validStates) {
        $found = null;
        $now = time();
        foreach ($jobs as &$job) {
            if (!is_array($job) || (string) ($job['id'] ?? '') !== $id) {
                continue;
            }
            if (array_key_exists('estado', $body)) {
                $newState = (string) $body['estado'];
                if (!in_array($newState, $validStates, true)) {
                    return ['__error' => 'Estado no válido.'];
                }
                $prevState = (string) ($job['estado'] ?? 'en_cola');
                $job['estado'] = $newState;
                if ($newState === 'instalado' && $prevState !== 'instalado') {
                    $job['completed_at'] = $now;
                } elseif ($newState !== 'instalado') {
                    $job['completed_at'] = null;
                }
            }
            if (array_key_exists('scheduled_for', $body)) {
                $job['scheduled_for'] = cola_clean_text((string) $body['scheduled_for'], 120);
            }
            if (array_key_exists('notas_tecnico', $body)) {
                $job['notas_tecnico'] = cola_clean_text((string) $body['notas_tecnico'], 600, true);
            }
            $job['updated_at'] = $now;
            $found = $job;
            break;
        }
        unset($job);

        if ($found === null) {
            return ['__error' => 'Trabajo no encontrado.'];
        }
        return [
            '__save' => array_values($jobs),
            '__return' => ['ok' => true, 'job' => cola_public_job_for_tech($found)],
        ];
    });

    if (isset($updated['__error'])) {
        cola_json_out(['ok' => false, 'error' => $updated['__error']], 404);
    }
    cola_json_out($updated);
}

// --- MODO ADMIN (requiere sesión iniciada con PIN + CSRF en escrituras) ---
cola_boot_session();
if (!cola_is_authed()) {
    cola_json_out(['ok' => false, 'error' => 'Sesión expirada. Vuelve a ingresar el PIN.'], 401);
}

if ($method === 'POST') {
    $csrf = (string) ($body['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!cola_csrf_ok($csrf)) {
        cola_json_out(['ok' => false, 'error' => 'Token de seguridad inválido. Recarga la página.'], 403);
    }
}

if ($action === 'list') {
    $settings = cola_get_settings(true);
    $jobs = cola_with_json_lock(cola_jobs_path(), [], static fn(array $rows): array => $rows);
    $jobs = cola_sort_jobs_fifo($jobs);
    $techToken = (string) ($settings['tech_token'] ?? '');
    $techUrl = cola_base_url() . '/tecnico.php?t=' . $techToken;

    cola_json_out([
        'ok' => true,
        'server_time' => time(),
        'jobs' => $jobs,
        'metrics' => cola_compute_metrics($jobs),
        'tech_token' => $techToken,
        'tech_url' => $techUrl,
        'web_leads' => cola_read_recent_web_leads($jobs),
    ]);
}

if ($method !== 'POST') {
    cola_json_out(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

if ($action === 'regenerate_token') {
    $newToken = cola_regenerate_tech_token();
    cola_json_out([
        'ok' => true,
        'tech_token' => $newToken,
        'tech_url' => cola_base_url() . '/tecnico.php?t=' . $newToken,
    ]);
}

if ($action === 'create') {
    $nombre = cola_clean_text((string) ($body['nombre'] ?? ''), 120);
    $telefono = cola_clean_text((string) ($body['telefono'] ?? ''), 40);
    $sector = cola_clean_text((string) ($body['sector'] ?? ''), 120);
    $direccion = cola_clean_text((string) ($body['direccion'] ?? ''), 200);
    $servicioKey = cola_clean_text((string) ($body['servicio_key'] ?? 'split_12000'), 40);
    if (!isset($catalog[$servicioKey])) {
        $servicioKey = 'otro';
    }
    $cat = $catalog[$servicioKey];
    $servicioLabel = cola_clean_text((string) ($body['servicio_label'] ?? ''), 140);
    if ($servicioLabel === '') {
        $servicioLabel = (string) ($cat['label'] ?? 'Servicio HVAC');
    }

    if ($nombre === '' || $telefono === '') {
        cola_json_out(['ok' => false, 'error' => 'Nombre y teléfono son obligatorios.'], 400);
    }

    $cantidad = max(1, min(50, (int) ($body['cantidad'] ?? 1)));
    $traslado = max(0, (int) ($body['traslado'] ?? 0));
    $defaultPrice = ((int) ($cat['price'] ?? 0) * $cantidad) + $traslado;
    $precioCliente = array_key_exists('precio_cliente', $body)
        ? max(0, (int) $body['precio_cliente'])
        : $defaultPrice;

    $defaultComision = !empty($cat['is_installation']) ? ($defaultCommission * $cantidad) : 0;
    $comision = array_key_exists('comision', $body)
        ? max(0, (int) $body['comision'])
        : $defaultComision;

    $notasAdmin = cola_clean_text((string) ($body['notas_admin'] ?? ''), 800, true);
    $sourceKey = cola_clean_text((string) ($body['source_key'] ?? ''), 80);

    $now = time();
    $job = [
        'id' => cola_next_job_id(),
        'created_at' => $now,
        'created_iso' => gmdate('c', $now),
        'updated_at' => $now,
        'scheduled_for' => '',
        'completed_at' => null,
        'nombre' => $nombre,
        'telefono' => $telefono,
        'sector' => $sector !== '' ? $sector : 'Copiapó',
        'direccion' => $direccion,
        'servicio_key' => $servicioKey,
        'servicio_label' => $servicioLabel,
        'cantidad' => $cantidad,
        'traslado' => $traslado,
        'precio_cliente' => $precioCliente,
        'notas_admin' => $notasAdmin,
        'notas_tecnico' => '',
        'estado' => 'en_cola',
        'comision' => $comision,
        'comision_pagada' => false,
    ];
    if ($sourceKey !== '') {
        $job['source_key'] = $sourceKey;
    }

    $jobs = cola_with_json_lock(cola_jobs_path(), [], static function (array $rows) use ($job): array {
        $rows[] = $job;
        return ['__save' => array_values($rows), '__return' => $rows];
    });

    cola_json_out([
        'ok' => true,
        'job' => $job,
        'metrics' => cola_compute_metrics($jobs),
    ], 201);
}

if ($action === 'update') {
    $id = cola_clean_text((string) ($body['id'] ?? ''), 60);
    if ($id === '') {
        cola_json_out(['ok' => false, 'error' => 'Falta el ID del registro.'], 400);
    }

    $validStates = cola_valid_states();
    $result = cola_with_json_lock(cola_jobs_path(), [], static function (array $jobs) use ($id, $body, $validStates, $catalog) {
        $found = null;
        $now = time();
        foreach ($jobs as &$job) {
            if (!is_array($job) || (string) ($job['id'] ?? '') !== $id) {
                continue;
            }
            if (array_key_exists('nombre', $body)) {
                $val = cola_clean_text((string) $body['nombre'], 120);
                if ($val !== '') {
                    $job['nombre'] = $val;
                }
            }
            if (array_key_exists('telefono', $body)) {
                $val = cola_clean_text((string) $body['telefono'], 40);
                if ($val !== '') {
                    $job['telefono'] = $val;
                }
            }
            if (array_key_exists('sector', $body)) {
                $job['sector'] = cola_clean_text((string) $body['sector'], 120);
            }
            if (array_key_exists('direccion', $body)) {
                $job['direccion'] = cola_clean_text((string) $body['direccion'], 200);
            }
            if (array_key_exists('servicio_key', $body)) {
                $sk = cola_clean_text((string) $body['servicio_key'], 40);
                if (isset($catalog[$sk])) {
                    $job['servicio_key'] = $sk;
                }
            }
            if (array_key_exists('servicio_label', $body)) {
                $job['servicio_label'] = cola_clean_text((string) $body['servicio_label'], 140);
            }
            if (array_key_exists('cantidad', $body)) {
                $job['cantidad'] = max(1, min(50, (int) $body['cantidad']));
            }
            if (array_key_exists('traslado', $body)) {
                $job['traslado'] = max(0, (int) $body['traslado']);
            }
            if (array_key_exists('precio_cliente', $body)) {
                $job['precio_cliente'] = max(0, (int) $body['precio_cliente']);
            }
            if (array_key_exists('comision', $body)) {
                $job['comision'] = max(0, (int) $body['comision']);
            }
            if (array_key_exists('comision_pagada', $body)) {
                $job['comision_pagada'] = (bool) $body['comision_pagada'];
            }
            if (array_key_exists('scheduled_for', $body)) {
                $job['scheduled_for'] = cola_clean_text((string) $body['scheduled_for'], 120);
            }
            if (array_key_exists('notas_admin', $body)) {
                $job['notas_admin'] = cola_clean_text((string) $body['notas_admin'], 800, true);
            }
            if (array_key_exists('notas_tecnico', $body)) {
                $job['notas_tecnico'] = cola_clean_text((string) $body['notas_tecnico'], 600, true);
            }
            if (array_key_exists('estado', $body)) {
                $newState = (string) $body['estado'];
                if (!in_array($newState, $validStates, true)) {
                    return ['__error' => 'Estado no válido.'];
                }
                $prevState = (string) ($job['estado'] ?? 'en_cola');
                $job['estado'] = $newState;
                if ($newState === 'instalado' && $prevState !== 'instalado') {
                    $job['completed_at'] = $now;
                } elseif ($newState !== 'instalado') {
                    $job['completed_at'] = null;
                }
            }
            $job['updated_at'] = $now;
            $found = $job;
            break;
        }
        unset($job);

        if ($found === null) {
            return ['__error' => 'Registro no encontrado.'];
        }
        return [
            '__save' => array_values($jobs),
            '__return' => [
                'ok' => true,
                'job' => $found,
                'metrics' => cola_compute_metrics($jobs),
            ],
        ];
    });

    if (isset($result['__error'])) {
        cola_json_out(['ok' => false, 'error' => $result['__error']], 404);
    }
    cola_json_out($result);
}

if ($action === 'settle_all_completed') {
    $result = cola_with_json_lock(cola_jobs_path(), [], static function (array $jobs): array {
        $count = 0;
        $amount = 0;
        $now = time();
        foreach ($jobs as &$job) {
            if (!is_array($job)) {
                continue;
            }
            if ((string) ($job['estado'] ?? '') === 'instalado' && empty($job['comision_pagada'])) {
                $com = max(0, (int) ($job['comision'] ?? 0));
                if ($com > 0) {
                    $job['comision_pagada'] = true;
                    $job['updated_at'] = $now;
                    $count++;
                    $amount += $com;
                }
            }
        }
        unset($job);
        return [
            '__save' => array_values($jobs),
            '__return' => [
                'ok' => true,
                'settled_count' => $count,
                'settled_amount' => $amount,
                'metrics' => cola_compute_metrics($jobs),
            ],
        ];
    });
    cola_json_out($result);
}

if ($action === 'delete') {
    $id = cola_clean_text((string) ($body['id'] ?? ''), 60);
    if ($id === '') {
        cola_json_out(['ok' => false, 'error' => 'Falta el ID a eliminar.'], 400);
    }
    $result = cola_with_json_lock(cola_jobs_path(), [], static function (array $jobs) use ($id): array {
        $before = count($jobs);
        $remaining = array_values(array_filter($jobs, static fn($j) => is_array($j) && (string) ($j['id'] ?? '') !== $id));
        if (count($remaining) === $before) {
            return ['__error' => 'Registro no encontrado.'];
        }
        return [
            '__save' => $remaining,
            '__return' => [
                'ok' => true,
                'metrics' => cola_compute_metrics($remaining),
            ],
        ];
    });
    if (isset($result['__error'])) {
        cola_json_out(['ok' => false, 'error' => $result['__error']], 404);
    }
    cola_json_out($result);
}

cola_json_out(['ok' => false, 'error' => 'Acción no reconocida.'], 400);
