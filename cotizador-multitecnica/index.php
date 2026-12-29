<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
mt_boot_session();

if (mt_is_authed()) {
    header('Location: app.php', true, 303);
    exit;
}

$cfg = mt_config(true);
$company = $cfg['company'] ?? [];
$name = (string) ($company['name'] ?? 'MultiTécnica');
$tagline = (string) ($company['tagline'] ?? 'Climatización y Servicio Técnico');
?>
<!doctype html>
<html lang="es-CL">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <meta name="theme-color" content="#08246b">
  <title>Acceso · Cotizador <?= mt_h($name) ?></title>
  <link rel="icon" href="../img/logo-multitecnica-badge.webp" type="image/webp">
  <link rel="stylesheet" href="cotizador-mt.css">
</head>
<body class="login-body">
  <main class="login-card" aria-labelledby="login-title">
    <div class="login-brand">
      <img
        class="login-logo"
        src="../img/logo-multitecnica.webp"
        width="260"
        height="74"
        alt="<?= mt_h($name) ?>"
        decoding="async"
      >
    </div>
    <p class="eyebrow">Cotizador privado</p>
    <h1 id="login-title" class="visually-hidden">Cotizador <?= mt_h($name) ?></h1>
    <p class="login-lead"><?= mt_h($tagline) ?> · Catálogo rápido, cálculo de IVA/descuentos, PDF con tu marca e historial.</p>

    <form id="pin-form" class="pin-form" autocomplete="off">
      <label for="pin">
        <span>Clave de acceso</span>
        <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]*" maxlength="8" placeholder="••••" required autofocus>
      </label>
      <p class="form-error" id="pin-error" hidden role="alert"></p>
      <button class="btn btn--primary" type="submit">Entrar al cotizador</button>
    </form>
    <p class="login-foot">Uso interno de <?= mt_h($name) ?>. No indexado por buscadores.</p>
  </main>
  <script>
  (() => {
    const form = document.getElementById("pin-form");
    const error = document.getElementById("pin-error");
    const input = document.getElementById("pin");
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      error.hidden = true;
      const btn = form.querySelector("button");
      btn.disabled = true;
      try {
        const res = await fetch("auth.php", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          credentials: "same-origin",
          body: JSON.stringify({ action: "login", pin: input.value })
        });
        const data = await res.json();
        if (!data.ok) {
          error.textContent = data.error || "No se pudo ingresar.";
          error.hidden = false;
          input.select();
          return;
        }
        window.location.href = data.redirect || "app.php";
      } catch (err) {
        error.textContent = "Error de conexión. Intenta de nuevo.";
        error.hidden = false;
      } finally {
        btn.disabled = false;
      }
    });
  })();
  </script>
</body>
</html>
