<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$sig = cfg('siglas'); $err = null; $modo = $_POST['modo'] ?? 'entrar';

if (isset($_GET['salir'])) { $_SESSION = []; session_destroy(); redirigir('manual/entrar'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $pin = implode('', array_map('strval', (array)($_POST['pin'] ?? [])));
    $err = $modo === 'crear'
        ? registrar_cuenta((string)($_POST['discord'] ?? ''), (string)($_POST['personaje'] ?? ''), $pin)
        : intentar_login((string)($_POST['discord'] ?? ''), $pin);
    if (!$err) { if ($modo === 'crear') { $_SESSION['recien_registrado'] = 1; redirigir('manual/entrar'); } redirigir('manual/panel'); }
}
if (!$err && ($fl = flash())) $err = $fl[1];   // p. ej. errores de «Entrar con Discord»
$u = usuario();
$pendiente = $u && $u['estado'] !== 'activa';
$suspendida = $u && $u['estado'] === 'suspendida';
$conDiscord = discord_oauth_listo();
$puedeCrear = registro_manual_permitido();
if (!$puedeCrear) $modo = 'entrar';
if ($u && !$pendiente) redirigir('manual/panel');
head_html("Entrar · " . nombre_portal() . " $sig");
$pinInputs = fn() => implode('', array_map(fn($i) => '<input name="pin[]" inputmode="numeric" pattern="\d" maxlength="1" aria-label="Cifra ' . ($i + 1) . ' del PIN" required>', range(0, 3)));
?>
<body>
<div class="entrar">
  <section class="entrar-izq">
    <span class="kicker"><?= e($sig) ?> · <?= e(cfg('servidor')) ?> · Uso interno</span>
    <h1 class="h-xl" style="margin:24px 0 18px"><?= e(mb_strtoupper(nombre_portal())) ?><br><span class="acento"><?= e($sig) ?></span></h1>
    <p style="font-size:19px;max-width:460px">El portal de gestión del Departamento de Justicia: agenda judicial, sentencias, personal y normativa. Solo para miembros oficiales.</p>
    <ul>
      <li>Agenda judicial y sentencias, publicadas también en Discord.</li>
      <li>Todos los procedimientos y el Código Penal en un sitio, con buscador.</li>
      <li>Calculadora de condenas, términos jurídicos y plantillas siempre a mano.</li>
      <li>Repaso, test y huecos en tu cuenta.</li>
    </ul>
  </section>
  <section class="entrar-der">
    <div class="entrar-caja panel">
      <?php if ($suspendida): ?>
        <div class="pendiente-ico"><?= icono('reloj') ?></div>
        <h2 class="h-md">TU CUENTA ESTÁ SUSPENDIDA</h2>
        <p>Hola, <strong><?= e($u['personaje']) ?></strong>. Ahora mismo no tienes acceso al portal del <?= e($sig) ?>. Si crees que es un error, habla con la dirección por Discord.</p>
        <div class="botonera"><a class="btn" href="?salir=1"><?= icono('salir') ?> Salir</a></div>
      <?php elseif ($pendiente): $nueva = !empty($_SESSION['recien_registrado']); unset($_SESSION['recien_registrado']); ?>
        <div class="pendiente-ico"><?= icono('reloj') ?></div>
        <?php if ($nueva): ?><div class="alerta alerta-ok">Solicitud enviada correctamente.</div><?php endif; ?>
        <h2 class="h-md">TU USUARIO ESTÁ PENDIENTE</h2>
        <p>Hola, <strong><?= e($u['personaje']) ?></strong>. Tu cuenta tiene que ser <b>aprobada por un mando</b> del <?= e($sig) ?> antes de que puedas entrar al portal.</p>
        <ol class="pasos-pend">
          <li class="hecho"><span>Cuenta creada como <b>@<?= e($u['discord']) ?></b> el <?= fecha_es($u['alta']) ?>.</span></li>
          <li class="ahora">Un mando revisa y aprueba tu solicitud.</li>
          <li>Entras al portal<?= $conDiscord ? ' con el botón «Entrar con Discord»' : ' con tu Discord y tu PIN' ?>.</li>
        </ol>
        <p class="muted" style="font-size:13px">Si tarda, avisa a un mando por Discord. Tu rango lo pone la administración al aprobarte.</p>
        <div class="botonera"><a class="btn btn-acento btn-titulo" href="<?= e(url('manual/entrar')) ?>">Comprobar de nuevo</a><a class="btn" href="?salir=1"><?= icono('salir') ?> Salir</a></div>
      <?php else: ?>
        <?php if ($err): ?><div class="alerta alerta-error"><?= e($err) ?></div><?php endif; ?>
        <?php if ($conDiscord): ?>
          <a class="btn btn-acento btn-titulo" href="<?= e(url('manual/discord')) ?>" style="width:100%;justify-content:center;margin-bottom:6px">Entrar con Discord</a>
          <p class="muted" style="font-size:13px;margin:0 0 16px">Recomendado: sin PIN. Si aún no tienes cuenta, se crea al entrar y queda pendiente de aprobación.</p>
          <details<?= $err && ($_POST['discord'] ?? '') !== '' ? ' open' : '' ?>><summary class="muted" style="cursor:pointer;font-size:14px;margin-bottom:10px">Entrar con nombre de Discord y PIN</summary>
        <?php endif; ?>
        <?php if ($puedeCrear): ?>
        <div class="tabs" role="tablist">
          <button type="button" data-modo="entrar" class="<?= $modo === 'entrar' ? 'activo' : '' ?>">Entrar</button>
          <button type="button" data-modo="crear" class="<?= $modo === 'crear' ? 'activo' : '' ?>">Crear cuenta</button>
        </div>
        <?php endif; ?>
        <form method="post" id="f-acceso">
          <?= csrf_campo() ?>
          <input type="hidden" name="modo" value="<?= e($modo) ?>">
          <div class="campo"><label for="discord">Nombre de Discord</label><input id="discord" name="discord" maxlength="60" autocomplete="username" value="<?= e($_POST['discord'] ?? '') ?>" required></div>
          <div class="campo" data-solo="crear"><label for="personaje">Nombre de tu personaje</label><input id="personaje" name="personaje" maxlength="60" value="<?= e($_POST['personaje'] ?? '') ?>"></div>
          <div class="campo"><label data-txt-entrar="Tu PIN de 4 cifras" data-txt-crear="Inventa un PIN de 4 cifras">PIN</label><div class="pin"><?= $pinInputs() ?></div>
            <span class="ayuda" data-solo="crear">No es tu contraseña de Discord: solo sirve para este portal.</span></div>
          <button class="btn btn-acento btn-titulo" type="submit" style="width:100%;justify-content:center" data-txt-entrar="Entrar" data-txt-crear="Pedir acceso">Entrar</button>
          <p class="ayuda muted" data-solo="crear" style="font-size:13px;margin-top:14px">Entras como <?= e(rangos()[0]) ?> y tu cuenta queda pendiente hasta que un mando la apruebe. Tu rango lo pone la administración.</p>
        </form>
        <?php if ($conDiscord): ?></details><?php endif; ?>
        <p style="margin-top:18px;font-size:14px;display:flex;justify-content:space-between;align-items:center"><a href="<?= e(url('')) ?>">← Volver a la web</a><?= boton_tema() ?></p>
      <?php endif; ?>
    </div>
  </section>
</div>
<script>
(() => {
  const f = document.getElementById('f-acceso'); if (!f) return;
  const set = m => {
    f.modo.value = m;
    document.querySelectorAll('[data-modo]').forEach(b => b.classList.toggle('activo', b.dataset.modo === m));
    f.querySelectorAll('[data-solo]').forEach(el => el.style.display = el.dataset.solo === m ? '' : 'none');
    f.querySelectorAll('[data-txt-' + m + ']').forEach(el => el.textContent = el.getAttribute('data-txt-' + m));
    f.personaje.required = m === 'crear';
  };
  document.querySelectorAll('[data-modo]').forEach(b => b.addEventListener('click', () => set(b.dataset.modo)));
  set(f.modo.value);
  // PIN: salto automático entre casillas
  const pins = [...f.querySelectorAll('.pin input')];
  pins.forEach((p, i) => {
    p.addEventListener('input', () => { p.value = p.value.replace(/\D/g, '').slice(-1); if (p.value && pins[i + 1]) pins[i + 1].focus(); });
    p.addEventListener('keydown', ev => { if (ev.key === 'Backspace' && !p.value && pins[i - 1]) pins[i - 1].focus(); });
    p.addEventListener('paste', ev => { const t = (ev.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 4); if (t.length) { ev.preventDefault(); t.split('').forEach((d, j) => pins[j] && (pins[j].value = d)); pins[Math.min(3, t.length)].focus(); } });
  });
})();
</script>
</body>
</html>
