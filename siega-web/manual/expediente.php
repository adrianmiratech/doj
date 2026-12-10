<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = usuario();
if ($yo && $_SERVER['REQUEST_METHOD'] === 'POST' && $yo['estado'] === 'activa') {
    exigir_csrf();
    $uid = (int)$yo['id'];
    switch ($_POST['accion'] ?? '') {
        case 'datos':
            $p = trim((string)($_POST['personaje'] ?? ''));
            if (mb_strlen($p) < 3 || mb_strlen($p) > 60) flash('Escribe un nombre de personaje válido.', 'error');
            else { q('UPDATE usuarios SET personaje = ? WHERE id = ?', [$p, $uid]); flash('Datos guardados.'); }
            break;
        case 'pin':
            $act = implode('', (array)($_POST['pin_actual'] ?? [])); $nue = implode('', (array)($_POST['pin_nuevo'] ?? []));
            if (!password_verify($act, $yo['pin_hash'])) flash('El PIN actual no es correcto.', 'error');
            elseif (!preg_match('/^\d{4}$/', $nue)) flash('El PIN nuevo tiene que ser de 4 cifras.', 'error');
            else { q('UPDATE usuarios SET pin_hash = ? WHERE id = ?', [password_hash($nue, PASSWORD_DEFAULT), $uid]); flash('PIN cambiado.'); }
            break;
        case 'mando':
            if (bloqueado_login()) flash('Demasiados intentos. Espera 15 minutos.', 'error');
            elseif (codigo_mando() !== '' && hash_equals(strtoupper(codigo_mando()), strtoupper(trim((string)($_POST['codigo'] ?? ''))))) {
                if ($yo['rol'] === 'miembro') q('UPDATE usuarios SET rol = ? WHERE id = ?', ['mando', $uid]);
                flash('Acceso de mando activado.');
            } else { fallo_login(); flash('Código de mando incorrecto.', 'error'); }
            break;
        case 'borrar':
            foreach (['dominados', 'repaso', 'intentos', 'fallos'] as $t) q("DELETE FROM $t WHERE usuario_id = ?", [$uid]);
            q('UPDATE usuarios SET ultimo_apartado = NULL WHERE id = ?', [$uid]);
            flash('Tu progreso se ha borrado.');
            break;
    }
    redirigir('manual/expediente');
}
$u = manual_inicio('Mi expediente', 'expediente');
$uid = (int)$u['id'];
$tem = temario();
$dom = array_map('intval', array_column(filas('SELECT apartado_id FROM dominados WHERE usuario_id = ?', [$uid]), 'apartado_id'));
$conTexto = 0; $domTexto = 0;
foreach ($tem as $n) foreach ($n['apartados'] as $a) if (trim((string)$a['contenido']) !== '') { $conTexto++; if (in_array((int)$a['id'], $dom, true)) $domTexto++; }
$ac = fila('SELECT SUM(aciertos) a, SUM(total) t FROM intentos WHERE usuario_id = ?', [$uid]);
$racha = $u['ultimo_dia'] >= date('Y-m-d', strtotime('-1 day')) ? (int)$u['racha'] : 0;
$f = flash();
$pin = fn($name) => '<div class="pin">' . implode('', array_map(fn($i) => '<input name="' . $name . '[]" inputmode="numeric" maxlength="1" pattern="\d" aria-label="Cifra ' . ($i + 1) . '" required>', range(0, 3))) . '</div>';
?>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<?php
  $misSanciones = filas('SELECT * FROM sanciones WHERE usuario_id = ? OR (discord_id IS NOT NULL AND discord_id = ?) ORDER BY id DESC', [$uid, (string)$u['discord_id']]);
  $misExamenes = filas("SELECT i.*, e.titulo, e.nota_minima, e.mostrar_resultado FROM examen_intentos i JOIN examenes e ON e.id = i.examen_id WHERE i.usuario_id = ? AND i.estado <> 'en_curso' ORDER BY i.id DESC LIMIT 6", [$uid]);
  $miOposicion = $u['discord_id'] ? fila('SELECT * FROM oposiciones WHERE discord_id = ? ORDER BY id DESC', [$u['discord_id']]) : null;
  $activas = array_filter($misSanciones, fn($x) => $x['estado'] === 'activa');
?>
<section class="panel exp-hero">
  <div class="exp-hero-banda" aria-hidden="true"></div>
  <div class="exp-hero-cuerpo">
    <span class="avatar avatar-xl"><?= e(iniciales($u['personaje'])) ?></span>
    <div class="exp-hero-nombre">
      <span class="kicker"><?= e(cfg('siglas')) ?> · Expediente personal</span>
      <h1 class="h-lg"><?= e($u['personaje']) ?></h1>
      <div class="exp-insignias">
        <span class="chip activo"><?= e($u['rango']) ?></span>
        <span class="chip"><?= e(['miembro' => 'Miembro', 'mando' => 'Mando', 'admin' => 'Administración'][$u['rol']] ?? $u['rol']) ?></span>
        <?php if ($u['placa']): ?><span class="chip">Nº <?= e($u['placa']) ?></span><?php endif; ?>
        <span class="chip" title="<?= $u['discord_id'] ? 'Cuenta vinculada a Discord (ID ' . e($u['discord_id']) . ')' : 'Sin vincular a Discord' ?>"><?= icono('discord') ?> @<?= e($u['discord']) ?><?= $u['discord_id'] ? ' · vinculada' : ' · sin vincular' ?></span>
        <?php if (discord_oauth_listo()): ?><a class="btn btn-sm" href="<?= e(url('manual/discord?vincular=1')) ?>"><?= icono('discord') ?> <?= $u['discord_id'] ? 'Cambiar cuenta de Discord' : 'Vincular con Discord' ?></a>
        <?php elseif (!$u['discord_id']): ?><span class="muted" style="font-size:12px"><?= es_admin($u) ? 'Para vincular: configura «Entrar con Discord» en <a href="' . e(url('manual/mando?t=ajustes')) . '">Ajustes</a> o pon tu ID en Panel de mando › Miembros.' : 'Pide a administración que vincule tu cuenta.' ?></span><?php endif; ?>
        <?php if ($activas): ?><span class="tag tag-bad"><?= count($activas) ?> sanción activa</span><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="exp-stats"><div class="stats">
    <div class="stat"><span class="etq">Alta</span><b><?= fecha_es($u['alta']) ?></b></div>
    <div class="stat"><span class="etq">Temario</span><b><?= $conTexto ? round($domTexto * 100 / $conTexto) : 0 ?>%</b></div>
    <div class="stat"><span class="etq">Acierto</span><b><?= ($ac && $ac['t']) ? round($ac['a'] * 100 / $ac['t']) . '%' : '—' ?></b></div>
    <div class="stat"><span class="etq">Preguntas</span><b><?= (int)($ac['t'] ?? 0) ?></b></div>
    <div class="stat"><span class="etq">Racha</span><b><?= $racha ?> d</b></div>
    <div class="stat"><span class="etq">Pendientes</span><b><?= pendientes_repaso($uid) ?></b></div>
  </div>
  <p class="muted" style="font-size:13px;margin:10px 0 0">El mando ve tu progreso para preparar los servicios contigo.</p></div>
</section>
<section class="panel">
  <h2 class="h-sm" style="margin-bottom:12px">Mi situación en el DOJ</h2>
  <div class="rejilla-auto">
    <div>
      <span class="etq">Exámenes</span>
      <?php if (!$misExamenes): ?><p class="muted" style="font-size:14px">Aún no has hecho ningún examen. <a href="<?= e(url('manual/examen')) ?>">Ver exámenes</a></p><?php else: ?>
      <ul class="exp-lista"><?php foreach ($misExamenes as $x): $porCorregir = examen_pendiente($x) || !((int)$x['mostrar_resultado'] === 1 || examen_tiene_nota_manual($x) || ($x['correccion'] ?? '') !== ''); ?>
        <li><span><?= e($x['titulo']) ?><br><small class="muted"><?= fecha_es($x['inicio']) ?></small></span>
          <?php if ($porCorregir): ?><span class="tag tag-acento">Por corregir</span><?php else: $ap = examen_nota($x) >= (int)$x['nota_minima']; ?><span class="tag <?= $ap ? 'tag-ok' : 'tag-bad' ?>"><?= examen_nota($x) ?>%</span><?php endif; ?></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </div>
    <div>
      <span class="etq">Sanciones</span>
      <?php if (!$misSanciones): ?><p class="muted" style="font-size:14px">Expediente limpio. 👍</p><?php else: ?>
      <ul class="exp-lista"><?php foreach ($misSanciones as $x): ?>
        <li><span><?= e(SANCION_TIPOS[$x['tipo']] ?? $x['tipo']) ?><br><small class="muted"><?= fecha_es($x['fecha']) ?><?= $x['hasta'] ? ' · hasta ' . date('d/m H:i', strtotime($x['hasta'])) : '' ?></small><br><small><?= e(mb_strimwidth((string)$x['motivo'], 0, 120, '…')) ?></small></span>
          <span class="tag <?= $x['estado'] === 'activa' ? 'tag-bad' : '' ?>"><?= e($x['estado']) ?></span></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </div>
    <?php if ($miOposicion): ?>
    <div>
      <span class="etq">Mi candidatura</span>
      <ul class="exp-lista"><li><span>Oposición #<?= (int)$miOposicion['id'] ?><br><small class="muted"><?= fecha_es($miOposicion['creada']) ?></small></span><span class="tag tag-acento"><?= e(OPOSICION_ESTADOS[$miOposicion['estado']] ?? $miOposicion['estado']) ?></span></li></ul>
    </div>
    <?php endif; ?>
  </div>
</section>
<div class="rejilla-2">
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:16px">Avance por normativa</h2>
    <?php foreach ($tem as $n): $ids = array_map('intval', array_column(array_filter($n['apartados'], fn($a) => trim((string)$a['contenido']) !== ''), 'id')); $t = count($ids); $d = count(array_intersect($ids, $dom)); $p = $t ? round($d * 100 / $t) : 0; ?>
      <div class="barra-norm"><div class="t"><?= e($n['titulo']) ?><span><?= "$d/$t · $p%" ?></span></div><div class="barra-prog" style="max-width:none;margin:0"><span style="width:<?= $p ?>%"></span></div></div>
    <?php endforeach; ?>
  </section>
  <div>
    <section class="panel">
      <h2 class="h-sm" style="margin-bottom:12px">Mis datos</h2>
      <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="datos">
        <div class="campo"><label for="personaje">Nombre del personaje</label><input id="personaje" name="personaje" value="<?= e($u['personaje']) ?>" maxlength="60"></div>
        <p class="muted" style="font-size:12px;margin-top:-6px">Rango: <?= e($u['rango']) ?>. Lo pone la administración.</p>
        <button class="btn btn-sm btn-acento btn-titulo">Guardar</button>
      </form>
    </section>
    <section class="panel">
      <h2 class="h-sm" style="margin-bottom:12px"><?= icono('pin') ?> Cambiar PIN</h2>
      <form method="post" data-pin-form><?= csrf_campo() ?><input type="hidden" name="accion" value="pin">
        <div class="campo"><label>PIN actual</label><?= $pin('pin_actual') ?></div>
        <div class="campo"><label>PIN nuevo</label><?= $pin('pin_nuevo') ?></div>
        <button class="btn btn-sm btn-acento btn-titulo">Cambiar PIN</button>
      </form>
    </section>
    <section class="panel">
      <h2 class="h-sm" style="margin-bottom:8px">Apariencia</h2>
      <p class="muted" style="font-size:13px">Se guarda en este dispositivo.</p>
      <div class="pestanas" id="apariencia" style="margin:0">
        <button class="chip" type="button" data-ap="">Como el sistema</button>
        <button class="chip" type="button" data-ap="claro">Claro</button>
        <button class="chip" type="button" data-ap="oscuro">Oscuro</button>
      </div>
    </section>
    <?php if (!es_mando($u)): ?>
    <section class="panel">
      <h2 class="h-sm" style="margin-bottom:8px">Acceso de mando</h2>
      <p class="muted" style="font-size:13px">Si eres mando, pon el código de mando para ver a los miembros.</p>
      <form method="post" style="display:flex;gap:8px"><?= csrf_campo() ?><input type="hidden" name="accion" value="mando">
        <input class="inp" name="codigo" placeholder="Código" autocomplete="off"><button class="btn btn-sm btn-titulo">Activar</button></form>
    </section>
    <?php endif; ?>
    <div class="botonera">
      <a class="btn btn-sm" href="<?= e(url('manual/entrar?salir=1')) ?>"><?= icono('salir') ?> Salir</a>
      <form method="post" onsubmit="return confirm('¿Seguro? Se borra todo tu progreso de estudio y no se puede deshacer.')"><?= csrf_campo() ?><input type="hidden" name="accion" value="borrar"><button class="btn btn-sm" style="color:var(--bad)">Borrar mi progreso</button></form>
    </div>
  </div>
</div>
<script>
(() => {
  const bs = document.querySelectorAll('#apariencia [data-ap]');
  const pintar = () => { let v = ''; try { v = localStorage.getItem('doj-tema') || ''; } catch {} bs.forEach(b => b.classList.toggle('activo', b.dataset.ap === v)); };
  bs.forEach(b => b.addEventListener('click', () => window.DOJ.tema(b.dataset.ap)));
  document.addEventListener('doj-tema', pintar); pintar();
})();
document.querySelectorAll('.pin').forEach(g => { const p = [...g.querySelectorAll('input')];
  p.forEach((x, i) => { x.addEventListener('input', () => { x.value = x.value.replace(/\D/g, '').slice(-1); if (x.value && p[i + 1]) p[i + 1].focus(); });
    x.addEventListener('keydown', ev => { if (ev.key === 'Backspace' && !x.value && p[i - 1]) p[i - 1].focus(); }); }); });
</script>
<?php manual_fin();
