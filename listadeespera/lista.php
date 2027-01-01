<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

cola_boot_session();

if (!cola_is_authed()) {
    header('Location: index.php', true, 303);
    exit;
}

$csrf = cola_csrf_token();
?>
<!doctype html>
<html lang="es-CL">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <meta name="theme-color" content="#071928">
  <title>Clientes en espera · Aire Copiapó</title>
  <link rel="stylesheet" href="cola.css">
  <script>
    window.COLA_CONFIG = <?= json_encode([
        'mode' => 'tech',
        'csrf' => $csrf,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="cola.js" defer></script>
</head>
<body class="app-body tech-body">
  <header class="app-header">
    <div class="app-header__brand">
      <img src="../img/logo-mark.svg" width="38" height="38" alt="" decoding="async">
      <div>
        <p class="app-header__name">Clientes en espera</p>
        <p class="app-header__sub">Del que lleva más tiempo esperando al más reciente</p>
      </div>
    </div>
    <div class="app-header__actions">
      <button class="btn-header" type="button" id="btn-refresh">Actualizar lista</button>
      <button class="btn-header btn-header--ghost" type="button" id="btn-logout">Salir</button>
    </div>
  </header>

  <main class="app-main app-main--tech">
    <nav class="tabs tabs--tech" role="tablist" aria-label="Listas de trabajo">
      <button class="tabs__btn is-active" type="button" data-tab="en_cola">En espera <span id="tab-c-en_cola">0</span></button>
      <button class="tabs__btn" type="button" data-tab="agendado">Agendados <span id="tab-c-agendado">0</span></button>
      <button class="tabs__btn" type="button" data-tab="instalado">Realizados <span id="tab-c-instalado">0</span></button>
    </nav>

    <div id="jobs-list" class="jobs-list" aria-live="polite"></div>
    <p class="empty-state" id="jobs-empty" hidden>No hay clientes pendientes en esta lista.</p>
  </main>

  <div class="toast" id="cola-toast" hidden role="status"></div>
</body>
</html>
