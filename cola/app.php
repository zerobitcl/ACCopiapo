<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
cola_boot_session();

if (!cola_is_authed()) {
    header('Location: index.php', true, 303);
    exit;
}

$cfg = cola_config();
$company = $cfg['company'] ?? [];
$name = (string) ($company['name'] ?? 'Aire Copiapó');
$csrf = cola_csrf_token();
$settings = cola_get_settings(true);
$techToken = (string) ($settings['tech_token'] ?? '');
$techUrl = cola_base_url() . '/tecnico.php?t=' . $techToken;
$catalog = is_array($cfg['catalog'] ?? null) ? $cfg['catalog'] : [];
$defaultCommission = (int) ($cfg['default_commission'] ?? 20000);
$travelNearby = (int) ($cfg['travel_fee_nearby'] ?? 15000);
?>
<!doctype html>
<html lang="es-CL">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <meta name="theme-color" content="#071928">
  <title>Panel FIFO · <?= cola_h($name) ?></title>
  <link rel="stylesheet" href="cola.css">
  <script>
    window.COLA_CONFIG = <?= json_encode([
        'mode' => 'admin',
        'csrf' => $csrf,
        'techUrl' => $techUrl,
        'defaultCommission' => $defaultCommission,
        'travelFeeNearby' => $travelNearby,
        'catalog' => $catalog,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="cola.js" defer></script>
</head>
<body class="app-body">
  <header class="app-header">
    <div class="app-header__brand">
      <img src="../img/logo-mark.svg" width="38" height="38" alt="" decoding="async">
      <div>
        <p class="app-header__name"><?= cola_h($name) ?> · Cola FIFO</p>
        <p class="app-header__sub">Coordinación + control de $20.000 por instalación</p>
      </div>
    </div>
    <div class="app-header__actions">
      <button class="btn-header" type="button" id="btn-refresh">Actualizar</button>
      <button class="btn-header btn-header--ghost" type="button" id="btn-logout">Salir</button>
    </div>
  </header>

  <main class="app-main">
    <section class="metrics-grid" aria-label="Resumen operativo">
      <article class="metric-card">
        <span>En espera (FIFO)</span>
        <strong id="m-en-cola">0</strong>
      </article>
      <article class="metric-card">
        <span>Agendados</span>
        <strong id="m-agendados">0</strong>
      </article>
      <article class="metric-card metric-card--highlight">
        <span>Por cobrar</span>
        <strong id="m-por-cobrar">$0</strong>
        <small id="m-pendientes-count">0 instalaciones</small>
      </article>
      <article class="metric-card">
        <span>Total cobrado</span>
        <strong id="m-cobrado">$0</strong>
      </article>
    </section>

    <section class="card tech-link-card" aria-labelledby="tech-link-title">
      <div class="tech-link-card__head">
        <div>
          <p class="eyebrow">Link en vivo para tu técnico</p>
          <h2 id="tech-link-title">Vista móvil FIFO (sin comisiones)</h2>
        </div>
        <div class="tech-link-actions">
          <button class="btn btn--primary btn--sm" type="button" id="btn-copy-link">Copiar link</button>
          <a class="btn btn--wa btn--sm" id="btn-wa-link" href="#" target="_blank" rel="noopener">Enviar por WhatsApp</a>
          <button class="btn btn--ghost btn--sm" type="button" id="btn-rotate-link">Rotar link</button>
        </div>
      </div>
      <div class="tech-url-box">
        <input type="text" id="tech-url-input" readonly value="<?= cola_h($techUrl) ?>" aria-label="URL del técnico">
      </div>
      <p class="hint">El técnico ve primero al cliente que lleva más tiempo esperando y el valor acordado con él, pero <strong>nunca</strong> ve tus $20.000 de comisión.</p>
    </section>

    <details class="card add-card" open>
      <summary>Agregar cliente filtrado a la cola (10 seg)</summary>
      <form id="job-form" class="job-form" autocomplete="off">
        <input type="hidden" name="source_key" id="f-source-key" value="">
        <div class="quick-packs" role="group" aria-label="Packs rápidos">
          <button class="pack-chip" type="button" data-pack="split_9000">9k · $440k</button>
          <button class="pack-chip is-selected" type="button" data-pack="split_12000">12k · $480k</button>
          <button class="pack-chip" type="button" data-pack="split_18000">18k · $659.990</button>
          <button class="pack-chip" type="button" data-pack="solo_instalacion">Solo Inst.</button>
          <button class="pack-chip" type="button" data-pack="mantencion">Mant. · $50k</button>
          <button class="pack-chip" type="button" data-pack="otro">Otro</button>
        </div>

        <label class="check-row">
          <input type="checkbox" id="f-nearby">
          <span>Alrededores cercanos (<strong>+$15.000</strong> traslado: Tierra Amarilla, San Pedro, Piedra Colgada)</span>
        </label>

        <div class="form-grid">
          <label>
            <span>Nombre cliente *</span>
            <input type="text" id="f-nombre" required placeholder="Ej. Juan Pérez">
          </label>
          <label>
            <span>Teléfono / WhatsApp *</span>
            <input type="tel" id="f-telefono" inputmode="tel" required placeholder="+56 9 1234 5678">
          </label>
          <label>
            <span>Sector / Comuna</span>
            <input type="text" id="f-sector" value="Copiapó" placeholder="Ej. El Palomar / Tierra Amarilla">
          </label>
          <label>
            <span>Dirección <small>(opcional)</small></span>
            <input type="text" id="f-direccion" placeholder="Calle, depto o referencia">
          </label>
          <label>
            <span>Servicio</span>
            <select id="f-servicio-key">
              <?php foreach ($catalog as $key => $item): ?>
                <option value="<?= cola_h((string) $key) ?>"<?= $key === 'split_12000' ? ' selected' : '' ?>>
                  <?= cola_h((string) ($item['label'] ?? $key)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            <span>Cantidad equipos</span>
            <input type="number" id="f-cantidad" min="1" max="50" value="1">
          </label>
          <label>
            <span>Precio acordado cliente (CLP)</span>
            <input type="number" id="f-precio" min="0" step="10" value="480000">
          </label>
          <label>
            <span>Mi comisión (CLP, solo visible aquí)</span>
            <input type="number" id="f-comision" min="0" step="1000" value="<?= $defaultCommission ?>">
          </label>
        </div>

        <label>
          <span>Notas para el técnico <small>(opcional)</small></span>
          <textarea id="f-notas" rows="2" placeholder="Ej. Muro sólido, 2do piso, prefiere tarde desde las 16:00, tablero con automático libre"></textarea>
        </label>

        <div class="form-footer">
          <button class="btn btn--primary" type="submit" id="btn-save-job">Agregar a la cola FIFO</button>
        </div>
      </form>
    </details>

    <details class="card leads-card" id="web-leads-panel" hidden>
      <summary>Leads recientes del formulario web (<span id="web-leads-count">0</span>)</summary>
      <div id="web-leads-list" class="leads-list"></div>
    </details>

    <section class="queue-section" aria-label="Gestión de clientes">
      <nav class="tabs" role="tablist" aria-label="Estados de la cola">
        <button class="tabs__btn is-active" type="button" data-tab="en_cola">En espera <span id="tab-c-en_cola">0</span></button>
        <button class="tabs__btn" type="button" data-tab="agendado">Agendados <span id="tab-c-agendado">0</span></button>
        <button class="tabs__btn" type="button" data-tab="instalado">Instalados / Comisiones <span id="tab-c-instalado">0</span></button>
        <button class="tabs__btn" type="button" data-tab="descartado">Descartados <span id="tab-c-descartado">0</span></button>
      </nav>

      <div class="commission-bar" id="commission-bar" hidden>
        <p id="commission-summary">0 instalaciones pendientes de cobro.</p>
        <div class="commission-bar__actions">
          <button class="btn btn--wa btn--sm" type="button" id="btn-copy-settlement">Copiar resumen WhatsApp</button>
          <button class="btn btn--primary btn--sm" type="button" id="btn-settle-all">Marcar pendientes como cobradas</button>
        </div>
      </div>

      <div id="jobs-list" class="jobs-list" aria-live="polite"></div>
      <p class="empty-state" id="jobs-empty" hidden>No hay registros en esta pestaña.</p>
    </section>
  </main>

  <div class="toast" id="cola-toast" hidden role="status"></div>
</body>
</html>
