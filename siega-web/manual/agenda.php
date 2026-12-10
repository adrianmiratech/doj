<?php
/* Agenda judicial. Consultarla es común a todo el personal; lo demás depende del trabajo (inc/juzgado.php):
     · gestionar (jueces, secretaría): programar, editar, cambiar estado, aprobar o rechazar solicitudes;
     · solicitar (fiscales, abogados): pedir fecha para un juicio y ver en qué quedó su petición.
   Lo programado se publica (y se actualiza) en 📅・agenda-judicial de Discord. Las solicitudes no salen en Discord. */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = usuario();

if ($yo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (!puede_gestionar('agenda_ver', $yo)) { http_response_code(403); exit('Tu rango no tiene acceso a esta sección.'); }
    if ($yo['estado'] !== 'activa') { http_response_code(403); exit('Cuenta no activa.'); }
    $gestiona = puede_gestionar('agenda_gestionar', $yo);
    $P = fn($k, $max = 190) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $accion = $_POST['accion'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $ya = $id ? fila('SELECT * FROM agenda WHERE id = ?', [$id]) : null;
    $volver = 'manual/agenda';
    try {
        if ($id && !$ya) throw new RuntimeException('Ese señalamiento ya no existe.');
        $datos = function () use ($P): array {
            $t = strtotime(str_replace('T', ' ', $P('fecha', 20)));
            if (!$t) throw new RuntimeException('Pon la fecha y la hora.');
            return [isset(AGENDA_TIPOS[$_POST['tipo'] ?? '']) ? $_POST['tipo'] : 'juicio', date('Y-m-d H:i:00', $t), $P('lugar', 120) ?: null,
                    $P('expediente', 60) ?: null, $P('acusado', 120) ?: null, $P('cargos', 1500) ?: null, $P('juez', 120) ?: null,
                    $P('fiscal', 120) ?: null, $P('defensa', 120) ?: null, $P('notas', 1500) ?: null];
        };
        switch ($accion) {
            // ── Gestionar la agenda ──
            case 'guardar':
                if (!$gestiona) throw new RuntimeException('Tu rango no gestiona la agenda.');
                $d = $datos();
                if ($ya) {
                    $aprobada = $ya['estado'] === 'solicitada';
                    q('UPDATE agenda SET tipo=?, fecha=?, lugar=?, expediente=?, acusado=?, cargos=?, juez=?, fiscal=?, defensa=?, notas=?, actualizado=?' . ($aprobada ? ", estado='programada'" : '') . ' WHERE id=?', [...$d, ahora(), $id]);
                    if ($aprobada) {
                        actividad('Aprobar solicitud de señalamiento', "#$id · " . AGENDA_TIPOS[$d[0]] . ' · ' . fecha_hora_es($d[1]));
                        md_juzgado((int)$ya['solicitante_id'], '📅 Señalamiento aprobado', '**' . AGENDA_TIPOS[$d[0]] . ($d[4] ? " · {$d[4]}" : '') . "**\n" . fecha_hora_es($d[1]) . ($d[2] ? " · {$d[2]}" : '') . "\nAprobado por {$yo['personaje']}.", "manual/agenda#s$id");
                        flash('Solicitud aprobada: ya está en la agenda y el bot la publica en Discord.');
                    } else {
                        actividad('Editar señalamiento', "#$id · " . AGENDA_TIPOS[$d[0]] . ' · ' . fecha_hora_es($d[1]));
                        flash('Señalamiento actualizado. El bot edita el mensaje de Discord en unos segundos.');
                    }
                } else {
                    q('INSERT INTO agenda (tipo, fecha, lugar, expediente, acusado, cargos, juez, fiscal, defensa, notas, estado, creado_por, creado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                      [...$d, 'programada', "{$yo['personaje']} · {$yo['rango']}", ahora()]);
                    $id = (int)db()->lastInsertId();
                    actividad('Programar señalamiento', "#$id · " . AGENDA_TIPOS[$d[0]] . ' · ' . fecha_hora_es($d[1]));
                    flash('Señalamiento programado. El bot lo publica en 📅・agenda-judicial en unos segundos.');
                }
                discord_encolar('agenda', ['id' => $id]);
                $volver .= "#s$id";
                break;
            case 'estado':
                if (!$gestiona) throw new RuntimeException('Tu rango no gestiona la agenda.');
                $estado = $_POST['estado'] ?? '';
                if (!in_array($estado, ['programada', 'aplazada', 'celebrada', 'cancelada'], true) || in_array($ya['estado'], ['solicitada', 'rechazada'], true)) throw new RuntimeException('Estado no válido.');
                q('UPDATE agenda SET estado = ?, actualizado = ? WHERE id = ?', [$estado, ahora(), $id]);
                actividad('Estado de señalamiento', "#$id → " . AGENDA_ESTADOS[$estado]);
                discord_encolar('agenda', ['id' => $id]);
                flash('Señalamiento marcado como «' . AGENDA_ESTADOS[$estado] . '». Se actualiza también en Discord.');
                $volver .= "#s$id";
                break;
            case 'rechazar':
                if (!$gestiona) throw new RuntimeException('Tu rango no gestiona la agenda.');
                if ($ya['estado'] !== 'solicitada') throw new RuntimeException('Esa solicitud ya está resuelta.');
                $motivo = $P('respuesta', 1000);
                q("UPDATE agenda SET estado = 'rechazada', respuesta = ?, actualizado = ? WHERE id = ?", [$motivo ?: null, ahora(), $id]);
                actividad('Rechazar solicitud de señalamiento', "#$id" . ($motivo ? " · $motivo" : ''));
                md_juzgado((int)$ya['solicitante_id'], '📅 Solicitud de señalamiento rechazada', '**' . (AGENDA_TIPOS[$ya['tipo']] ?? $ya['tipo']) . ($ya['acusado'] ? " · {$ya['acusado']}" : '') . "**\nRechazada por {$yo['personaje']}." . ($motivo ? "\n**Motivo:** $motivo" : ''), 'manual/agenda?ver=solicitudes');
                flash('Solicitud rechazada. Se avisa por MD a quien la pidió.');
                $volver .= '?ver=solicitudes';
                break;
            // ── Solicitar señalamientos (fiscalía, abogacía) ──
            case 'solicitar':
                if (!puede_gestionar('agenda_solicitar', $yo)) throw new RuntimeException('Tu rango no puede solicitar señalamientos.');
                $d = $datos();
                q('INSERT INTO agenda (tipo, fecha, lugar, expediente, acusado, cargos, juez, fiscal, defensa, notas, estado, creado_por, creado, solicitante_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                  [...$d, 'solicitada', "{$yo['personaje']} · {$yo['rango']}", ahora(), $yo['id']]);
                actividad('Solicitar señalamiento', '#' . db()->lastInsertId() . ' · ' . AGENDA_TIPOS[$d[0]] . ' · ' . fecha_hora_es($d[1]));
                flash('Solicitud enviada. Te llegará un MD cuando la aprueben o la rechacen.');
                $volver .= '?ver=solicitudes';
                break;
            case 'retirar':
                if ($ya['estado'] !== 'solicitada' || (int)$ya['solicitante_id'] !== (int)$yo['id']) throw new RuntimeException('Solo puedes retirar tus solicitudes pendientes.');
                q("UPDATE agenda SET estado = 'rechazada', respuesta = ?, actualizado = ? WHERE id = ?", ['Retirada por quien la pidió', ahora(), $id]);
                actividad('Retirar solicitud de señalamiento', "#$id");
                flash('Solicitud retirada.');
                $volver .= '?ver=solicitudes';
                break;
            default: throw new RuntimeException('Acción desconocida.');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirigir($volver);
}

$u = manual_inicio('Agenda judicial', 'agenda');
exigir_ver_juzgado('agenda', $u);
$gestiona = puede_gestionar('agenda_gestionar', $u);
$solicita = !$gestiona && puede_gestionar('agenda_solicitar', $u);   // quien gestiona programa directamente
$f = flash();
$limite = date('Y-m-d H:i:s', strtotime('-3 hours'));
$pend = (int)valor("SELECT COUNT(*) FROM agenda WHERE estado = 'solicitada'" . ($gestiona ? '' : ' AND solicitante_id = ?'), $gestiona ? [] : [$u['id']]);
$tabs = ['proximos' => 'Próximos', 'mios' => 'Mis juicios'];
if ($gestiona || $solicita) $tabs['solicitudes'] = $gestiona ? 'Solicitudes' : 'Mis solicitudes';
$tabs['anteriores'] = 'Anteriores';
$ver = isset($tabs[$_GET['ver'] ?? '']) ? $_GET['ver'] : 'proximos';
$yoLike = '%' . $u['personaje'] . '%';
$lista = match ($ver) {
    'mios' => filas("SELECT * FROM agenda WHERE estado IN ('programada', 'aplazada', 'celebrada') AND (juez LIKE ? OR fiscal LIKE ? OR defensa LIKE ?) AND fecha >= ? ORDER BY fecha, id", [$yoLike, $yoLike, $yoLike, date('Y-m-d', strtotime('-30 days'))]),
    'solicitudes' => $gestiona
        ? filas("SELECT * FROM agenda WHERE estado = 'solicitada' ORDER BY fecha, id")
        : filas("SELECT * FROM agenda WHERE solicitante_id = ? ORDER BY (estado = 'solicitada') DESC, creado DESC LIMIT 40", [$u['id']]),
    'anteriores' => filas("SELECT * FROM agenda WHERE estado IN ('programada', 'aplazada', 'celebrada', 'cancelada') AND NOT (fecha >= ? AND estado IN ('programada', 'aplazada')) ORDER BY fecha DESC, id DESC LIMIT 80", [$limite]),
    default => filas("SELECT * FROM agenda WHERE fecha >= ? AND estado IN ('programada', 'aplazada') ORDER BY fecha, id", [$limite]),
};
$tagEstado = ['programada' => 'tag-acento', 'celebrada' => 'tag-ok', 'cancelada' => 'tag-bad', 'rechazada' => 'tag-bad'];
$jueces = personal_juzgado('/^Juez/u'); $fiscales = personal_juzgado('/^Fiscal/u'); $abogados = personal_juzgado('/^Abogado/u');

/** Formulario de señalamiento. $modo: 'programar' (nuevo), 'editar', 'aprobar' (solicitud) o 'solicitar'. */
$formulario = function (?array $a, string $modo) use ($u): string {
    $a ??= ['id' => 0, 'tipo' => 'juicio', 'fecha' => '', 'lugar' => '', 'expediente' => '', 'acusado' => '', 'cargos' => '', 'juez' => '', 'fiscal' => '', 'defensa' => '', 'notas' => ''];
    if (!$a['id']) {
        if ($modo === 'solicitar') $a[papel_juzgado($u)] = $u['personaje'];
        elseif (preg_match('/^Juez/u', $u['rango'])) $a['juez'] = $u['personaje'];
    }
    $v = fn($k) => e((string)($a[$k] ?? ''));
    $h = '<form method="post">' . csrf_campo() . '<input type="hidden" name="accion" value="' . ($modo === 'solicitar' ? 'solicitar' : 'guardar') . '"><input type="hidden" name="id" value="' . (int)$a['id'] . '">';
    $h .= '<div class="fila-campos"><div class="campo"><label>Tipo</label><select name="tipo">';
    foreach (AGENDA_TIPOS as $k => $t) $h .= '<option value="' . $k . '"' . ($a['tipo'] === $k ? ' selected' : '') . '>' . e($t) . '</option>';
    $h .= '</select></div><div class="campo"><label>' . ($modo === 'solicitar' ? 'Fecha y hora que propones' : 'Fecha y hora') . '</label><input type="datetime-local" name="fecha" required value="' . ($a['fecha'] ? date('Y-m-d\TH:i', strtotime($a['fecha'])) : '') . '"></div>';
    $h .= '<div class="campo"><label>Sala</label><input name="lugar" list="salas" maxlength="120" value="' . $v('lugar') . '"></div>';
    $h .= '<div class="campo"><label>Nº de expediente</label><input name="expediente" maxlength="60" value="' . $v('expediente') . '"></div></div>';
    $h .= '<div class="fila-campos"><div class="campo"><label>Acusado / partes</label><input name="acusado" maxlength="120" value="' . $v('acusado') . '"></div>';
    $h .= '<div class="campo"><label>Juez</label><input name="juez" list="l-jueces" maxlength="120" value="' . $v('juez') . '"></div>';
    $h .= '<div class="campo"><label>Fiscal</label><input name="fiscal" list="l-fiscales" maxlength="120" value="' . $v('fiscal') . '"></div>';
    $h .= '<div class="campo"><label>Defensa</label><input name="defensa" list="l-abogados" maxlength="120" value="' . $v('defensa') . '"></div></div>';
    $h .= '<div class="campo"><label>Cargos / motivo</label><textarea name="cargos" maxlength="1500" style="min-height:70px">' . $v('cargos') . '</textarea></div>';
    $h .= '<div class="campo"><label>' . ($modo === 'solicitar' ? 'Notas para quien lleva la agenda' : 'Notas (se publican también)') . '</label><textarea name="notas" maxlength="1500" style="min-height:60px">' . $v('notas') . '</textarea></div>';
    $boton = ['programar' => 'Programar y publicar en Discord', 'editar' => 'Guardar cambios', 'aprobar' => 'Aprobar y publicar en Discord', 'solicitar' => 'Enviar solicitud'][$modo];
    return $h . '<button class="btn btn-acento btn-titulo">' . $boton . '</button></form>';
};

$cita = puede_gestionar('citaciones_emitir', $u);
$nCitas = []; foreach (filas('SELECT agenda_id, COUNT(*) n FROM citaciones WHERE agenda_id IS NOT NULL AND estado <> ? GROUP BY agenda_id', ['anulada']) as $r) $nCitas[(int)$r['agenda_id']] = (int)$r['n'];
$tarjeta = function (array $a) use ($gestiona, $tagEstado, $formulario, $u, $cita, $nCitas): void {
    $t = strtotime($a['fecha']); $esSolicitud = in_array($a['estado'], ['solicitada', 'rechazada'], true); ?>
  <article class="panel agenda-item<?= in_array($a['estado'], ['cancelada', 'rechazada'], true) ? ' agenda-cancelada' : '' ?>" id="s<?= (int)$a['id'] ?>">
    <div class="agenda-fecha"><b><?= date('d', $t) ?></b><span><?= ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', $t) - 1] ?></span><small><?= date('H:i', $t) ?></small></div>
    <div class="agenda-cuerpo">
      <div class="agenda-cab"><h2 class="h-sm"><?= e(AGENDA_TIPOS[$a['tipo']] ?? $a['tipo']) ?><?= $a['acusado'] ? ' · ' . e($a['acusado']) : '' ?></h2>
        <span class="tag <?= $tagEstado[$a['estado']] ?? '' ?>"><?= e(AGENDA_ESTADOS[$a['estado']] ?? $a['estado']) ?></span>
        <?php if (!$esSolicitud && !$a['discord_msg_id']): ?><span class="tag" title="El bot aún no lo ha publicado">Pendiente en Discord</span><?php endif; ?></div>
      <p class="muted agenda-meta"><?= e(fecha_hora_es($a['fecha'])) ?><?= $a['lugar'] ? ' · ' . e($a['lugar']) : '' ?><?= $a['expediente'] ? ' · Exp. ' . e($a['expediente']) : '' ?><?= $esSolicitud ? ' · pedida por ' . e($a['creado_por']) : '' ?></p>
      <?php if ($a['cargos']): ?><p><?= nl2br(e($a['cargos'])) ?></p><?php endif; ?>
      <p class="agenda-partes"><?php foreach (['juez' => 'Juez', 'fiscal' => 'Fiscal', 'defensa' => 'Defensa'] as $k => $l) if ($a[$k]) echo '<span><small>' . $l . '</small>' . e($a[$k]) . '</span>'; ?></p>
      <?php if ($a['notas']): ?><p class="muted"><?= nl2br(e($a['notas'])) ?></p><?php endif; ?>
      <?php if ($a['estado'] === 'rechazada' && $a['respuesta']): ?><p><b>Respuesta:</b> <?= nl2br(e($a['respuesta'])) ?></p><?php endif; ?>
      <?php if (!empty($nCitas[(int)$a['id']])): ?><p class="muted" style="font-size:13px;margin:0">📢 <?= $nCitas[(int)$a['id']] ?> citación(es) · <a href="<?= e(url('manual/citaciones')) ?>">ver citaciones</a></p><?php endif; ?>
      <div class="agenda-acciones">
      <?php if ($cita && in_array($a['estado'], ['programada', 'aplazada'], true)): ?><a class="btn btn-sm" href="<?= e(url('manual/citaciones?agenda=' . (int)$a['id'])) ?>"><?= icono('persona') ?> Citar a alguien</a><?php endif; ?>
      <?php if ($gestiona && $a['estado'] === 'solicitada'): ?>
        <details class="editable" open><summary><?= icono('check') ?> Revisar y aprobar</summary><div><?= $formulario($a, 'aprobar') ?></div></details>
        <details class="editable"><summary><?= icono('cerrar') ?> Rechazar</summary><div>
          <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="rechazar"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <div class="campo"><label>Motivo (se envía por MD)</label><textarea name="respuesta" maxlength="1000" style="min-height:60px"></textarea></div>
            <button class="btn btn-sm">Rechazar solicitud</button></form></div></details>
      <?php elseif ($gestiona && !$esSolicitud): ?>
        <?php foreach (['celebrada' => 'Celebrada', 'aplazada' => 'Aplazar', 'cancelada' => 'Cancelar', 'programada' => 'Reactivar'] as $k => $l): if ($k === $a['estado']) continue; ?>
          <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="estado" value="<?= $k ?>">
            <button class="btn btn-sm"<?= $k === 'cancelada' ? " onclick=\"return confirm('¿Cancelar este señalamiento? Se marcará como cancelado también en Discord.')\"" : '' ?>><?= $l ?></button></form>
        <?php endforeach; ?>
        <details class="editable"><summary><?= icono('editar') ?> Editar</summary><div><?= $formulario($a, 'editar') ?></div></details>
      <?php elseif ($a['estado'] === 'solicitada' && (int)$a['solicitante_id'] === (int)$u['id']): ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="retirar"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm" onclick="return confirm('¿Retirar esta solicitud?')">Retirar solicitud</button></form>
      <?php endif; ?>
      </div>
    </div>
  </article>
<?php };
$opciones = fn(string $id, array $l) => '<datalist id="' . $id . '">' . implode('', array_map(fn($n) => '<option value="' . e($n) . '">', $l)) . '</datalist>';
?>
<div class="mando-cab"><div><span class="kicker">Juzgado</span><h1 class="h-lg titulo-pag">Agenda judicial</h1>
  <p class="intro" style="margin-bottom:0">Juicios y vistas señalados. Lo programado se publica en <b>📅・agenda-judicial</b> de Discord y, si cambia, se actualiza el mismo mensaje.</p></div></div>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<?= $opciones('salas', SALAS_JUZGADO) . $opciones('l-jueces', $jueces) . $opciones('l-fiscales', $fiscales) . $opciones('l-abogados', $abogados) ?>

<?php if ($gestiona): ?>
<details class="editable"><summary><?= icono('editar') ?> Programar un señalamiento</summary><div><?= $formulario(null, 'programar') ?></div></details>
<?php elseif ($solicita): ?>
<details class="editable"><summary><?= icono('editar') ?> Solicitar un señalamiento</summary><div>
  <p class="muted" style="font-size:14px;margin-top:0">La revisa quien lleva la agenda (<?= e(implode(', ', rangos_permiso('agenda_gestionar')) ?: 'nadie todavía: se configura en Ajustes') ?>): puede ajustar la fecha antes de aprobarla. Te llega un MD con la respuesta.</p>
  <?= $formulario(null, 'solicitar') ?></div></details>
<?php endif; ?>

<nav class="pestanas" style="margin:18px 0 12px" aria-label="Vistas de la agenda">
<?php foreach ($tabs as $k => $l): ?>
  <a class="chip<?= $ver === $k ? ' activo' : '' ?>" href="<?= e(url('manual/agenda' . ($k === 'proximos' ? '' : "?ver=$k"))) ?>"><?= e($l) ?><?= $k === 'solicitudes' && $pend ? " ($pend)" : '' ?></a>
<?php endforeach; ?>
</nav>
<?php if (!$lista): ?><div class="panel muted"><?= [
    'proximos' => 'No hay juicios ni vistas señalados.', 'mios' => 'No figuras como juez, fiscal ni defensa en ningún juicio reciente.',
    'solicitudes' => $gestiona ? 'No hay solicitudes pendientes.' : 'No has enviado solicitudes.', 'anteriores' => 'Aún no hay juicios celebrados.'][$ver] ?></div><?php endif; ?>
<div class="agenda"><?php foreach ($lista as $a) $tarjeta($a); ?></div>
<?php manual_fin();
