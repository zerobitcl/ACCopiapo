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
$presets = is_array($cfg['presets'] ?? null) ? $cfg['presets'] : [];
$contacts = mt_contacts($cfg);
$name = (string) ($company['name'] ?? 'MultiTécnica');
$tagline = (string) ($company['tagline'] ?? 'Climatización y Servicio Técnico');
$csrf = mt_csrf_token();
?>
<!doctype html>
<html lang="es-CL">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <meta name="theme-color" content="#08246b">
  <title>Cotizador · <?= mt_h($name) ?></title>
  <link rel="icon" href="../img/logo-multitecnica-badge.webp" type="image/webp">
  <link rel="stylesheet" href="cotizador-mt.css">
  <script>
    window.MT_CONFIG = <?= json_encode([
        'csrf' => $csrf,
        'company' => $company,
        'presets' => $presets,
        'contacts' => $contacts,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="cotizador-mt.js" defer></script>
</head>
<body class="app-body">
  <header class="app-header">
    <div class="app-header__brand">
      <img
        class="brand-logo"
        src="../img/logo-multitecnica-claro.webp"
        width="160"
        height="45"
        alt="<?= mt_h($name) ?>"
        decoding="async"
      >
      <div class="app-header__meta">
        <p class="app-header__sub"><?= mt_h($tagline) ?></p>
      </div>
    </div>
    <button class="btn-header" type="button" id="btn-logout">Salir</button>
  </header>

  <nav class="tabs" aria-label="Secciones">
    <button class="tabs__btn is-active" type="button" data-tab="quote">Nueva</button>
    <button class="tabs__btn" type="button" data-tab="history">Historial</button>
    <button class="tabs__btn" type="button" data-tab="settings">Ajustes</button>
  </nav>

  <main class="app-main">
    <section id="tab-quote" class="tab-panel is-active" aria-label="Nueva cotización">
      <div class="edit-banner" id="edit-banner" hidden>
        <span id="edit-banner-text">Editando cotización</span>
        <button class="btn-link" type="button" id="btn-cancel-edit">Cancelar edición</button>
      </div>

      <div class="cola-bar" id="cola-bar" hidden>
        <label for="cola-select">
          <span>Cargar cliente desde Cola FIFO</span>
          <select id="cola-select">
            <option value="">Seleccionar cliente en espera / agendado…</option>
          </select>
        </label>
        <button class="btn btn--ghost btn--sm" type="button" id="btn-cola-load">Cargar</button>
      </div>

      <form id="quote-form" novalidate>
        <details class="panel" open>
          <summary>1. Cliente</summary>
          <div class="panel__body">
            <label>
              <span>Nombre / razón social *</span>
              <input type="text" id="cliente_nombre" autocomplete="name" required placeholder="Ej. María González o Constructora Norte">
            </label>
            <div class="grid-2">
              <label>
                <span>RUT <small>(opcional)</small></span>
                <input type="text" id="cliente_rut" inputmode="text" placeholder="12.345.678-9">
              </label>
              <label>
                <span>WhatsApp / Teléfono <small>(opcional)</small></span>
                <input type="tel" id="cliente_telefono" inputmode="tel" autocomplete="tel" placeholder="+56 9 1234 5678">
              </label>
            </div>
            <p class="field-hint" id="rut-hint" hidden></p>
            <div class="grid-2">
              <label>
                <span>Dirección / Sector</span>
                <input type="text" id="cliente_direccion" autocomplete="street-address" placeholder="Ej. El Palomar, Copiapó">
              </label>
              <label>
                <span>Correo <small>(opcional)</small></span>
                <input type="email" id="cliente_email" autocomplete="email" placeholder="cliente@correo.cl">
              </label>
            </div>
            <label>
              <span>WhatsApp de respuesta en el PDF</span>
              <select id="contact_whatsapp">
                <?php foreach ($contacts as $idx => $c): ?>
                  <option value="<?= mt_h($c['whatsapp']) ?>"<?= $idx === 0 ? ' selected' : '' ?>><?= mt_h($c['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
        </details>

        <details class="panel" open>
          <summary>2. Ítems y catálogo rápido</summary>
          <div class="panel__body">
            <div class="preset-block">
              <p class="preset-label">Agregar en 1 toque:</p>
              <div class="preset-chips" id="preset-chips"></div>
            </div>
            <div id="items-list" class="items-list" aria-live="polite"></div>
            <button class="btn btn--ghost" type="button" id="btn-add-item">+ Agregar ítem en blanco</button>
          </div>
        </details>

        <details class="panel" open>
          <summary>3. Descuento, IVA y totales</summary>
          <div class="panel__body">
            <div class="grid-3">
              <label>
                <span>Tipo descuento</span>
                <select id="discount_type">
                  <option value="clp">Pesos ($ CLP)</option>
                  <option value="pct">Porcentaje (%)</option>
                </select>
              </label>
              <label>
                <span>Descuento <small>(opcional)</small></span>
                <input type="number" id="discount_value" min="0" step="1" value="0" placeholder="0">
              </label>
              <label>
                <span>Motivo descuento</span>
                <input type="text" id="discount_reason" placeholder="Ej. Multi-equipo">
              </label>
            </div>

            <label>
              <span>Modo de impuestos</span>
              <select id="tax_mode">
                <option value="final">Valores finales / Boleta (no suma IVA extra)</option>
                <option value="neto_mas_iva">Valores netos + 19% IVA (empresas / factura)</option>
                <option value="iva_incluido">IVA 19% incluido (desglosar del total)</option>
              </select>
            </label>

            <dl class="totals" id="totals-box">
              <div id="row-subtotal" hidden><dt>Subtotal</dt><dd id="total-items">$0</dd></div>
              <div id="row-discount" class="totals__disc" hidden><dt>Descuento</dt><dd id="total-discount">-$0</dd></div>
              <div id="row-neto" hidden><dt id="label-neto">Neto</dt><dd id="total-neto">$0</dd></div>
              <div id="row-iva" hidden><dt id="label-iva">IVA 19%</dt><dd id="total-iva">$0</dd></div>
              <div class="totals__grand"><dt id="label-total">Total final</dt><dd id="total-final">$0</dd></div>
            </dl>
          </div>
        </details>

        <details class="panel">
          <summary>4. Condiciones</summary>
          <div class="panel__body">
            <div class="grid-2">
              <label>
                <span>Validez (días)</span>
                <input type="number" id="validez_dias" min="1" max="90" value="15">
              </label>
              <label>
                <span>Garantía</span>
                <input type="text" id="garantia" value="90 días en mano de obra · garantía oficial en equipo">
              </label>
            </div>
            <label>
              <span>Forma de pago</span>
              <input type="text" id="forma_pago" value="Transferencia o efectivo. 50% al confirmar, saldo al entregar.">
            </label>
            <label>
              <span>Notas / condiciones</span>
              <textarea id="condiciones" rows="3">Instalación básica sujeta a revisión en terreno (punto eléctrico existente y largo estándar de línea). Trabajos adicionales o repuestos se informan antes de ejecutar. Valores en pesos chilenos (CLP).</textarea>
            </label>
          </div>
        </details>
      </form>
    </section>

    <section id="tab-history" class="tab-panel" aria-label="Historial" hidden>
      <div class="history-tools">
        <input type="search" id="history-search" placeholder="Buscar por cliente, RUT o número MT-…">
        <select id="history-status-filter" aria-label="Filtrar por estado">
          <option value="all">Todas</option>
          <option value="pendiente">Pendientes</option>
          <option value="aceptada">Aceptadas</option>
          <option value="rechazada">Rechazadas</option>
        </select>
      </div>
      <div id="history-list" class="history-list"></div>
      <p class="empty-state" id="history-empty" hidden>Aún no hay cotizaciones guardadas.</p>
    </section>

    <section id="tab-settings" class="tab-panel" aria-label="Ajustes de empresa y PIN" hidden>
      <form id="settings-form" class="panel panel__body" autocomplete="off">
        <h2>Datos que aparecen en el PDF</h2>
        <div class="grid-2">
          <label>
            <span>Nombre empresa</span>
            <input type="text" id="set-name" value="<?= mt_h($name) ?>">
          </label>
          <label>
            <span>Giro / subtítulo</span>
            <input type="text" id="set-tagline" value="<?= mt_h($tagline) ?>">
          </label>
          <label>
            <span>RUT empresa</span>
            <input type="text" id="set-rut" value="<?= mt_h((string) ($company['rut'] ?? '')) ?>" placeholder="76.123.456-7">
          </label>
          <label>
            <span>WhatsApp / contacto</span>
            <input type="tel" id="set-phone" value="<?= mt_h((string) ($company['phone'] ?? '')) ?>" placeholder="+56 9 ...">
          </label>
          <label>
            <span>Correo</span>
            <input type="email" id="set-email" value="<?= mt_h((string) ($company['email'] ?? '')) ?>" placeholder="contacto@empresa.cl">
          </label>
          <label>
            <span>Dirección / Ciudad</span>
            <input type="text" id="set-address" value="<?= mt_h((string) ($company['address'] ?? '')) ?>" placeholder="Copiapó, Atacama">
          </label>
        </div>
        <label>
          <span>Datos de transferencia bancaria <small>(aparecen en el recuadro de condiciones del PDF)</small></span>
          <textarea id="set-bank" rows="4" placeholder="Banco · Tipo de cuenta · N° Cuenta · RUT · Nombre · Correo"><?= mt_h((string) ($company['bank_details'] ?? '')) ?></textarea>
        </label>

        <hr class="sep">
        <h2>Cambiar PIN de acceso (independiente)</h2>
        <p class="hint">Déjalo vacío si no deseas cambiar el PIN actual.</p>
        <div class="grid-2">
          <label>
            <span>PIN actual</span>
            <input type="password" id="set-current-pin" inputmode="numeric" maxlength="8" placeholder="••••">
          </label>
          <label>
            <span>Nuevo PIN (4 a 8 dígitos)</span>
            <input type="password" id="set-new-pin" inputmode="numeric" maxlength="8" placeholder="Nuevo PIN">
          </label>
        </div>
        <button class="btn btn--primary" type="submit" id="btn-save-settings">Guardar ajustes</button>
      </form>
    </section>
  </main>

  <form id="preview-post-form" action="preview.php" method="POST" target="_blank" hidden>
    <input type="hidden" name="csrf" id="preview-csrf" value="<?= mt_h($csrf) ?>">
    <input type="hidden" name="payload" id="preview-payload" value="">
  </form>

  <div class="result-sheet" id="result-sheet" hidden>
    <div class="result-sheet__card">
      <p class="eyebrow">Cotización lista</p>
      <h2 id="result-number">MT-</h2>
      <p id="result-msg">Guardada correctamente.</p>
      <div class="result-actions">
        <a class="btn btn--primary" id="result-download" href="#" target="_blank" rel="noopener">Abrir / Descargar PDF</a>
        <a class="btn btn--wa" id="result-whatsapp" href="#" target="_blank" rel="noopener">Enviar por WhatsApp</a>
        <button class="btn btn--ghost" type="button" id="result-new">Nueva cotización</button>
        <button class="btn-link" type="button" id="result-close">Seguir editando</button>
      </div>
    </div>
  </div>

  <footer class="sticky-bar" id="sticky-bar">
    <div class="sticky-bar__totals">
      <span id="sticky-label">Total</span>
      <strong id="sticky-total">$0</strong>
    </div>
    <div class="sticky-bar__btns">
      <button class="btn btn--ghost" type="button" id="btn-preview">Vista previa</button>
      <button class="btn btn--primary" type="button" id="btn-generate">Guardar PDF</button>
    </div>
  </footer>

  <div class="toast" id="mt-toast" hidden role="status"></div>
</body>
</html>
