<?php
/* Citaciones judiciales. Consultarlas es común a todo el personal; emitirlas depende del trabajo (inc/juzgado.php:
   por defecto jueces y secretaría). Cada citación se publica en 📢・citaciones de Discord mencionando al citado (si se
   indica su Discord) y se le avisa por MD. Al anotar si compareció o anularla, se edita el mismo mensaje. */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = usuario();

if ($yo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (!puede_gestionar('citaciones_ver', $yo)) { http_response_code(403); exit('Tu rango no tiene acceso a esta sección.'); }
    if (!puede_gestionar('citaciones_emitir', $yo)) { http_response_code(403); exit('Tu rango no emite citaciones.'); }
    $P = fn($k, $max = 190) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $id = (int)($_POST['id'] ?? 0);
    $ya = $id ? fila('SELECT * FROM citaciones WHERE id = ?', [$id]) : null;
    try {
        if ($id && !$ya) throw new RuntimeException('Esa citación ya no existe.');
        switch ($_POST['accion'] ?? '') {
            case 'guardar':
                $ag = (int)($_POST['agenda_id'] ?? 0) ? fila('SELECT * FROM agenda WHERE id = ?', [(int)$_POST['agenda_id']]) : null;
                $citado = $P('citado', 120);
                if ($citado === '') throw new RuntimeException('Indica a quién se cita (nombre del personaje).');
                $did = discord_id_de($P('discord', 60));
                $t = strtotime(str_replace('T', ' ', $P('fecha', 20))) ?: ($ag ? strtotime($ag['fecha']) : false);
                if (!$t) throw new RuntimeException('Pon la fecha y la hora de la comparecencia (o elige un juicio de la agenda).');
                $d = [$ag ? (int)$ag['id'] : null, $citado, $did, isset(CITACION_CALIDADES[$_POST['calidad'] ?? '']) ? $_POST['calidad'] : 'testigo',
                      date('Y-m-d H:i:00', $t), $P('lugar', 120) ?: ($ag['lugar'] ?? null), $P('motivo', 1500) ?: null];
                if ($ya) {
                    q('UPDATE citaciones SET agenda_id=?, citado=?, discord_id=?, calidad=?, fecha=?, lugar=?, motivo=?, actualizado=? WHERE id=?', [...$d, ahora(), $id]);
                    actividad('Editar citación', "#$id · $citado");
                    flash('Citación actualizada. El bot edita el mensaje de Discord en unos segundos.');
                } else {
                    q('INSERT INTO citaciones (agenda_id, citado, discord_id, calidad, fecha, lugar, motivo, estado, emitida_por, creado) VALUES (?,?,?,?,?,?,?,?,?,?)',
                      [...$d, 'emitida', "{$yo['personaje']} · {$yo['rango']}", ahora()]);
                    $id = (int)db()->lastInsertId();
                    actividad('Emitir citación', "#$id · $citado (" . CITACION_CALIDADES[$d[3]] . ')');
                    flash('Citación emitida. El bot la publica en 📢・citaciones' . ($did ? ' y avisa por MD al citado' : '') . '.');
                }
                discord_encolar('citacion', ['id' => $id]);
                break;
            case 'estado':
                $estado = $_POST['estado'] ?? '';
                if (!isset(CITACION_ESTADOS[$estado])) throw new RuntimeException('Estado no válido.');
                q('UPDATE citaciones SET estado = ?, actualizado = ? WHERE id = ?', [$estado, ahora(), $id]);
                actividad('Estado de citación', "#$id · {$ya['citado']} → " . CITACION_ESTADOS[$estado]);
                discord_encolar('citacion', ['id' => $id]);
                flash('Citación marcada como «' . CITACION_ESTADOS[$estado] . '». Se actualiza también en Discord.');
                break;
            default: throw new RuntimeException('Acción desconocida.');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirigir('manual/citaciones' . ($id ? "#c$id" : ''));
}

$u = manual_inicio('Citaciones', 'citaciones');
exigir_ver_juzgado('citaciones', $u);
$puede = puede_gestionar('citaciones_emitir', $u);
$f = flash();
$tabs = ['pendientes' => 'Pendientes', 'mias' => 'Mis citaciones', 'anteriores' => 'Anteriores'];
$ver = isset($tabs[$_GET['ver'] ?? '']) ? $_GET['ver'] : 'pendientes';
$lista = match ($ver) {
    'mias' => filas('SELECT * FROM citaciones WHERE discord_id = ? OR citado = ? ORDER BY fecha DESC LIMIT 60', [(string)$u['discord_id'], $u['personaje']]),
    'anteriores' => filas("SELECT * FROM citaciones WHERE estado <> 'emitida' OR fecha < ? ORDER BY fecha DESC, id DESC LIMIT 100", [date('Y-m-d H:i:s', strtotime('-3 hours'))]),
    default => filas("SELECT * FROM citaciones WHERE estado = 'emitida' AND fecha >= ? ORDER BY fecha, id", [date('Y-m-d H:i:s', strtotime('-3 hours'))]),
};
$juicios = $puede ? filas("SELECT * FROM agenda WHERE estado IN ('programada', 'aplazada') AND fecha >= ? ORDER BY fecha LIMIT 60", [date('Y-m-d H:i:s', strtotime('-3 hours'))]) : [];
$agendaPre = (int)($_GET['agenda'] ?? 0);
$tagEstado = ['emitida' => 'tag-acento', 'comparecio' => 'tag-ok', 'no_comparecio' => 'tag-bad', 'anulada' => ''];
$miembros = filas("SELECT personaje, discord_id FROM usuarios WHERE estado = 'activa' AND discord_id IS NOT NULL ORDER BY personaje");

$formulario = function (?array $c) use ($juicios, $agendaPre): string {
    $c ??= ['id' => 0, 'agenda_id' => $agendaPre ?: null, 'citado' => '', 'discord_id' => '', 'calidad' => 'testigo', 'fecha' => '', 'lugar' => '', 'motivo' => ''];
    $v = fn($k) => e((string)($c[$k] ?? ''));
    $h = '<form method="post">' . csrf_campo() . '<input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="' . (int)$c['id'] . '">';
    $h .= '<div class="campo"><label>Juicio de la agenda</label><select name="agenda_id"><option value="">— Ninguno (indica fecha y sala abajo) —</option>';
    foreach ($juicios as $j) $h .= '<option value="' . (int)$j['id'] . '"' . ((int)$c['agenda_id'] === (int)$j['id'] ? ' selected' : '') . '>' . e(date('d/m H:i', strtotime($j['fecha'])) . ' · ' . (AGENDA_TIPOS[$j['tipo']] ?? $j['tipo']) . ($j['acusado'] ? ' · ' . $j['acusado'] : '') . ($j['lugar'] ? ' · ' . $j['lugar'] : '')) . '</option>';
    $h .= '</select><span class="ayuda">Si eliges un juicio y dejas vacías la fecha o la sala, se toman del juicio.</span></div>';
    $h .= '<div class="fila-campos"><div class="campo"><label>Citado (personaje)</label><input name="citado" required maxlength="120" list="l-citados" value="' . $v('citado') . '"></div>';
    $h .= '<div class="campo"><label>Su Discord (ID o mención)</label><input name="discord" maxlength="60" value="' . $v('discord_id') . '" placeholder="Opcional: se le menciona y se le avisa por MD"></div>';
    $h .= '<div class="campo"><label>En calidad de</label><select name="calidad">';
    foreach (CITACION_CALIDADES as $k => $t) $h .= '<option value="' . $k . '"' . ($c['calidad'] === $k ? ' selected' : '') . '>' . e($t) . '</option>';
    $h .= '</select></div></div>';
    $h .= '<div class="fila-campos"><div class="campo"><label>Fecha y hora</label><input type="datetime-local" name="fecha" value="' . ($c['fecha'] ? date('Y-m-d\TH:i', strtotime($c['fecha'])) : '') . '"></div>';
    $h .= '<div class="campo"><label>Sala / lugar</label><input name="lugar" list="salas" maxlength="120" value="' . $v('lugar') . '"></div></div>';
    $h .= '<div class="campo"><label>Motivo / instrucciones</label><textarea name="motivo" maxlength="1500" style="min-height:70px" placeholder="Ej.: Comparecer como testigo en la causa… Traer identificación.">' . $v('motivo') . '</textarea></div>';
    return $h . '<button class="btn btn-acento btn-titulo">' . ($c['id'] ? 'Guardar cambios' : 'Emitir citación') . '</button></form>';
};
?>
<div class="mando-cab"><div><span class="kicker">Juzgado</span><h1 class="h-lg titulo-pag">Citaciones</h1>
  <p class="intro" style="margin-bottom:0">Citaciones a acusados, testigos y partes. Se publican en <b>📢・citaciones</b> de Discord mencionando al citado, que además recibe un MD.</p></div></div>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<datalist id="salas"><?php foreach (SALAS_JUZGADO as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
<datalist id="l-citados"><?php foreach ($miembros as $m): ?><option value="<?= e($m['personaje']) ?>"><?php endforeach; ?></datalist>
<?php if ($puede): ?>
<details class="editable"<?= $agendaPre ? ' open' : '' ?>><summary><?= icono('editar') ?> Emitir una citación</summary><div><?= $formulario(null) ?></div></details>
<?php else: ?>
<p class="muted" style="font-size:14px">Emiten citaciones: <?= e(implode(', ', rangos_permiso('citaciones_emitir')) ?: 'nadie todavía (se configura en Ajustes)') ?>.</p>
<?php endif; ?>
<nav class="pestanas" style="margin:18px 0 12px" aria-label="Vistas de citaciones">
<?php foreach ($tabs as $k => $l): ?><a class="chip<?= $ver === $k ? ' activo' : '' ?>" href="<?= e(url('manual/citaciones' . ($k === 'pendientes' ? '' : "?ver=$k"))) ?>"><?= e($l) ?></a><?php endforeach; ?>
</nav>
<?php if (!$lista): ?><div class="panel muted"><?= ['pendientes' => 'No hay citaciones pendientes.', 'mias' => 'No tienes citaciones.', 'anteriores' => 'Aún no hay citaciones anteriores.'][$ver] ?></div><?php endif; ?>
<div class="agenda">
<?php foreach ($lista as $c): $t = strtotime($c['fecha']); ?>
  <article class="panel agenda-item<?= $c['estado'] === 'anulada' ? ' agenda-cancelada' : '' ?>" id="c<?= (int)$c['id'] ?>">
    <div class="agenda-fecha"><b><?= date('d', $t) ?></b><span><?= ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', $t) - 1] ?></span><small><?= date('H:i', $t) ?></small></div>
    <div class="agenda-cuerpo">
      <div class="agenda-cab"><h2 class="h-sm"><?= e($c['citado']) ?> · <?= e(CITACION_CALIDADES[$c['calidad']] ?? $c['calidad']) ?></h2>
        <span class="tag <?= $tagEstado[$c['estado']] ?? '' ?>"><?= e(CITACION_ESTADOS[$c['estado']] ?? $c['estado']) ?></span>
        <?php if (!$c['discord_msg_id']): ?><span class="tag" title="El bot aún no la ha publicado">Pendiente en Discord</span><?php endif; ?></div>
      <p class="muted agenda-meta"><?= e(fecha_hora_es($c['fecha'])) ?><?= $c['lugar'] ? ' · ' . e($c['lugar']) : '' ?><?= $c['agenda_id'] ? ' · <a href="' . e(url('manual/agenda#s' . (int)$c['agenda_id'])) . '">ver juicio</a>' : '' ?> · emitida por <?= e($c['emitida_por']) ?></p>
      <?php if ($c['motivo']): ?><p><?= nl2br(e($c['motivo'])) ?></p><?php endif; ?>
      <?php if ($puede): ?>
      <div class="agenda-acciones">
        <?php foreach (['comparecio' => 'Compareció', 'no_comparecio' => 'No compareció', 'anulada' => 'Anular', 'emitida' => 'Volver a pendiente'] as $k => $l): if ($k === $c['estado']) continue; ?>
          <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="estado" value="<?= $k ?>">
            <button class="btn btn-sm"<?= $k === 'anulada' ? " onclick=\"return confirm('¿Anular esta citación? Se marcará como anulada también en Discord.')\"" : '' ?>><?= $l ?></button></form>
        <?php endforeach; ?>
        <details class="editable"><summary><?= icono('editar') ?> Editar</summary><div><?= $formulario($c) ?></div></details>
      </div>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php manual_fin();
