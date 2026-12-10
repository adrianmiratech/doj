<?php
/* Sentencias públicas. Consultarlas es común a todo el personal; lo demás depende del trabajo (inc/juzgado.php):
     · dictar (jueces): publicar, editar, marcar firme o anular;
     · recurrir (fiscales, abogados): presentar un recurso, que deja la sentencia «Recurrida».
   Cada sentencia se publica (y se actualiza) en 📃・sentencias-públicas de Discord. */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = usuario();

if ($yo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (!puede_gestionar('sentencias_ver', $yo)) { http_response_code(403); exit('Tu rango no tiene acceso a esta sección.'); }
    if ($yo['estado'] !== 'activa') { http_response_code(403); exit('Cuenta no activa.'); }
    $dicta = puede_gestionar('sentencias_dictar', $yo);
    $P = fn($k, $max = 190) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $id = (int)($_POST['id'] ?? 0);
    $ya = $id ? fila('SELECT * FROM sentencias WHERE id = ?', [$id]) : null;
    if ($id && !$ya) { flash('Esa sentencia ya no existe.', 'error'); redirigir('manual/sentencias'); }
    try {
        $accion = $_POST['accion'] ?? '';
        if (in_array($accion, ['guardar', 'estado'], true) && !$dicta) throw new RuntimeException('Tu rango no dicta sentencias.');
        switch ($accion) {
            case 'guardar':
                $ag = (int)($_POST['agenda_id'] ?? 0) ? fila('SELECT * FROM agenda WHERE id = ?', [(int)$_POST['agenda_id']]) : null;
                $fallo = isset(SENTENCIA_FALLOS[$_POST['fallo'] ?? '']) ? $_POST['fallo'] : 'condenatoria';
                $t = strtotime($P('fecha', 20)) ?: time();
                // Lo que se deja vacío se completa con el juicio de la agenda elegido
                $d = [
                    $P('expediente', 60) ?: ($ag['expediente'] ?? null),
                    $P('tribunal', 120) ?: ($ag['lugar'] ?? ''),
                    $P('juez', 120) ?: ($ag['juez'] ?? $yo['personaje']),
                    $P('acusado', 120) ?: ($ag['acusado'] ?? ''),
                    $P('delitos', 1500) ?: ($ag['cargos'] ?? null),
                    $fallo, $P('penas', 1500) ?: null, $P('resumen', 3800) ?: null, date('Y-m-d', $t), $ag ? (int)$ag['id'] : null,
                ];
                if ($d[1] === '') throw new RuntimeException('Indica el tribunal.');
                if ($d[3] === '') throw new RuntimeException('Indica el acusado o las partes.');
                if ($ya) {
                    q('UPDATE sentencias SET expediente=?, tribunal=?, juez=?, acusado=?, delitos=?, fallo=?, penas=?, resumen=?, fecha=?, agenda_id=?, actualizado=? WHERE id=?', [...$d, ahora(), $id]);
                    actividad('Editar sentencia', "#$id · {$d[3]} · " . SENTENCIA_FALLOS[$fallo]);
                    flash('Sentencia actualizada. El bot edita el mensaje de Discord en unos segundos.');
                } else {
                    q('INSERT INTO sentencias (expediente, tribunal, juez, acusado, delitos, fallo, penas, resumen, fecha, agenda_id, estado, publicado_por, creado) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                      [...$d, 'firme', $yo['personaje'] . ' · ' . $yo['rango'], ahora()]);
                    $id = (int)db()->lastInsertId();
                    actividad('Publicar sentencia', "#$id · {$d[3]} · " . SENTENCIA_FALLOS[$fallo]);
                    flash('Sentencia registrada. El bot la publica en 📃・sentencias-públicas en unos segundos.');
                }
                discord_encolar('sentencia', ['id' => $id, 'por' => $yo['personaje']]);
                // El juicio del que sale la sentencia queda como celebrado
                if ($ag && in_array($ag['estado'], ['programada', 'aplazada'], true)) {
                    q("UPDATE agenda SET estado = 'celebrada', actualizado = ? WHERE id = ?", [ahora(), $ag['id']]);
                    discord_encolar('agenda', ['id' => (int)$ag['id'], 'por' => $yo['personaje']]);
                }
                break;
            case 'estado':
                $estado = $_POST['estado'] ?? '';
                if (!$ya || !isset(SENTENCIA_ESTADOS[$estado])) throw new RuntimeException('Estado no válido.');
                q('UPDATE sentencias SET estado = ?, actualizado = ? WHERE id = ?', [$estado, ahora(), $id]);
                actividad('Estado de sentencia', "#$id → " . SENTENCIA_ESTADOS[$estado]);
                discord_encolar('sentencia', ['id' => $id, 'por' => $yo['personaje']]);
                flash('Sentencia marcada como «' . SENTENCIA_ESTADOS[$estado] . '». Se actualiza también en Discord.');
                break;
            case 'recurrir':
                if (!puede_gestionar('sentencias_recurrir', $yo)) throw new RuntimeException('Tu rango no puede recurrir sentencias.');
                if (!$ya || $ya['estado'] === 'anulada') throw new RuntimeException('Esa sentencia no se puede recurrir.');
                $motivo = $P('motivo', 1500);
                if ($motivo === '') throw new RuntimeException('Explica el motivo del recurso.');
                $linea = '[' . date('d/m/Y H:i') . "] {$yo['personaje']} ({$yo['rango']}): $motivo";
                q("UPDATE sentencias SET estado = 'recurrida', recurso = ?, actualizado = ? WHERE id = ?", [trim(($ya['recurso'] ? $ya['recurso'] . "\n" : '') . $linea), ahora(), $id]);
                actividad('Recurrir sentencia', "#$id · $motivo");
                discord_encolar('sentencia', ['id' => $id]);
                flash('Recurso presentado: la sentencia queda como «Recurrida», también en Discord.');
                break;
            default: throw new RuntimeException('Acción desconocida.');
        }
    } catch (RuntimeException $ex) { flash($ex->getMessage(), 'error'); }
    redirigir('manual/sentencias' . ($id ? "#n$id" : ''));
}

$u = manual_inicio('Sentencias', 'sentencias');
exigir_ver_juzgado('sentencias', $u);
$puede = puede_gestionar('sentencias_dictar', $u);
$recurre = puede_gestionar('sentencias_recurrir', $u);
$f = flash();
$busca = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
$lista = $busca === ''
    ? filas('SELECT * FROM sentencias ORDER BY fecha DESC, id DESC LIMIT 100')
    : filas('SELECT * FROM sentencias WHERE acusado LIKE ? OR expediente LIKE ? OR delitos LIKE ? OR juez LIKE ? ORDER BY fecha DESC, id DESC LIMIT 100', array_fill(0, 4, "%$busca%"));
$juicios = $puede ? filas("SELECT * FROM agenda WHERE estado <> 'cancelada' AND fecha >= ? ORDER BY fecha DESC LIMIT 40", [date('Y-m-d', strtotime('-60 days'))]) : [];
$tagFallo = ['condenatoria' => 'tag-bad', 'absolutoria' => 'tag-ok', 'parcial' => 'tag-acento', 'sobreseimiento' => '', 'otro' => ''];

$formulario = function (?array $s) use ($u, $juicios): string {
    $s ??= ['id' => 0, 'expediente' => '', 'tribunal' => '', 'juez' => preg_match('/^Juez/u', $u['rango']) ? $u['personaje'] : '', 'acusado' => '', 'delitos' => '',
            'fallo' => 'condenatoria', 'penas' => '', 'resumen' => '', 'fecha' => date('Y-m-d'), 'agenda_id' => null];
    $v = fn($k) => e((string)($s[$k] ?? ''));
    $h = '<form method="post">' . csrf_campo() . '<input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="' . (int)$s['id'] . '">';
    if ($juicios) {
        $h .= '<div class="campo"><label>Juicio de la agenda (opcional)</label><select name="agenda_id"><option value="">— Ninguno —</option>';
        foreach ($juicios as $j) $h .= '<option value="' . (int)$j['id'] . '"' . ((int)$s['agenda_id'] === (int)$j['id'] ? ' selected' : '') . '>' . e(date('d/m', strtotime($j['fecha'])) . ' · ' . (AGENDA_TIPOS[$j['tipo']] ?? $j['tipo']) . ($j['acusado'] ? ' · ' . $j['acusado'] : '') . ($j['expediente'] ? ' · Exp. ' . $j['expediente'] : '')) . '</option>';
        $h .= '</select><span class="ayuda">Los campos que dejes vacíos se rellenan con los datos del juicio, y el juicio queda como «Celebrado».</span></div>';
    }
    $h .= '<div class="fila-campos"><div class="campo"><label>Tribunal</label><input name="tribunal" list="salas" maxlength="120" value="' . $v('tribunal') . '"></div>';
    $h .= '<div class="campo"><label>Juez</label><input name="juez" maxlength="120" value="' . $v('juez') . '"></div>';
    $h .= '<div class="campo"><label>Fecha</label><input type="date" name="fecha" value="' . $v('fecha') . '"></div>';
    $h .= '<div class="campo"><label>Nº de expediente</label><input name="expediente" maxlength="60" value="' . $v('expediente') . '"></div></div>';
    $h .= '<div class="fila-campos"><div class="campo"><label>Acusado / partes</label><input name="acusado" maxlength="120" value="' . $v('acusado') . '"></div>';
    $h .= '<div class="campo"><label>Fallo</label><select name="fallo">';
    foreach (SENTENCIA_FALLOS as $k => $t) $h .= '<option value="' . $k . '"' . ($s['fallo'] === $k ? ' selected' : '') . '>' . e($t) . '</option>';
    $h .= '</select></div></div>';
    $h .= '<div class="campo"><label>Delitos</label><textarea name="delitos" maxlength="1500" style="min-height:60px">' . $v('delitos') . '</textarea></div>';
    $h .= '<div class="campo"><label>Penas impuestas</label><textarea name="penas" maxlength="1500" style="min-height:60px" placeholder="Ej.: 40 meses de prisión y 12.000 $ de multa">' . $v('penas') . '</textarea></div>';
    $h .= '<div class="campo"><label>Fundamentos / resumen</label><textarea name="resumen" maxlength="3800" style="min-height:110px">' . $v('resumen') . '</textarea><span class="ayuda">Admite el formato de Discord: **negrita**, *cursiva*.</span></div>';
    return $h . '<button class="btn btn-acento btn-titulo">' . ($s['id'] ? 'Guardar cambios' : 'Publicar sentencia en Discord') . '</button></form>';
};
?>
<div class="mando-cab"><div><span class="kicker">Juzgado</span><h1 class="h-lg titulo-pag">Sentencias</h1>
  <p class="intro" style="margin-bottom:0">Registro de sentencias. Cada una se publica en <b>📃・sentencias-públicas</b> de Discord; si se edita, se recurre o se anula, se actualiza el mismo mensaje.</p></div>
  <form method="get" class="buscador-mini"><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar acusado, expediente, delito…" aria-label="Buscar sentencias"></form></div>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<datalist id="salas"><?php foreach (SALAS_JUZGADO as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
<?php if ($puede): ?>
<details class="editable"<?= !$lista && $busca === '' ? ' open' : '' ?>><summary><?= icono('editar') ?> Publicar una sentencia</summary><div><?= $formulario(null) ?></div></details>
<?php else: ?>
<p class="muted" style="font-size:14px">Dictan sentencias: <?= e(implode(', ', rangos_permiso('sentencias_dictar')) ?: 'nadie todavía (se configura en Ajustes)') ?>.<?= $recurre ? ' Tú puedes recurrirlas desde cada sentencia.' : '' ?></p>
<?php endif; ?>

<?php if (!$lista): ?><div class="panel muted" style="margin-top:16px"><?= $busca !== '' ? 'Ninguna sentencia coincide con la búsqueda.' : 'Aún no hay sentencias publicadas.' ?></div><?php endif; ?>
<div class="sentencias">
<?php foreach ($lista as $s): ?>
  <article class="panel sentencia<?= $s['estado'] === 'anulada' ? ' sentencia-anulada' : '' ?>" id="n<?= (int)$s['id'] ?>">
    <header class="agenda-cab">
      <h2 class="h-sm">Sentencia nº <?= (int)$s['id'] ?> · <?= e($s['acusado']) ?></h2>
      <span class="tag <?= $tagFallo[$s['fallo']] ?? '' ?>"><?= e(SENTENCIA_FALLOS[$s['fallo']] ?? $s['fallo']) ?></span>
      <?php if ($s['estado'] !== 'firme'): ?><span class="tag<?= $s['estado'] === 'anulada' ? ' tag-bad' : '' ?>"><?= e(SENTENCIA_ESTADOS[$s['estado']] ?? $s['estado']) ?></span><?php endif; ?>
      <?php if (!$s['discord_msg_id']): ?><span class="tag" title="El bot aún no la ha publicado">Pendiente en Discord</span><?php endif; ?>
    </header>
    <p class="muted agenda-meta"><?= fecha_es($s['fecha']) ?> · <?= e($s['tribunal']) ?> · <?= e($s['juez']) ?><?= $s['expediente'] ? ' · Exp. ' . e($s['expediente']) : '' ?></p>
    <?php if ($s['delitos']): ?><p><b>Delitos:</b> <?= nl2br(e($s['delitos'])) ?></p><?php endif; ?>
    <?php if ($s['penas']): ?><p><b>Penas:</b> <?= nl2br(e($s['penas'])) ?></p><?php endif; ?>
    <?php if ($s['resumen']): ?><div class="sentencia-txt"><?= formato((string)$s['resumen']) ?></div><?php endif; ?>
    <?php if ($s['recurso']): ?><p class="sentencia-recurso"><b>Recursos:</b><br><?= nl2br(e($s['recurso'])) ?></p><?php endif; ?>
    <?php if ($puede): ?>
      <div class="agenda-acciones">
        <?php foreach (['firme' => 'Marcar firme', 'recurrida' => 'Recurrida', 'anulada' => 'Anular'] as $k => $l): if ($k === $s['estado']) continue; ?>
          <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="estado" value="<?= $k ?>">
            <button class="btn btn-sm"<?= $k === 'anulada' ? " onclick=\"return confirm('¿Anular esta sentencia? Se marcará como anulada también en Discord.')\"" : '' ?>><?= $l ?></button></form>
        <?php endforeach; ?>
        <details class="editable"><summary><?= icono('editar') ?> Editar</summary><div><?= $formulario($s) ?></div></details>
      </div>
    <?php elseif ($recurre && $s['estado'] !== 'anulada'): ?>
      <details class="editable"><summary><?= icono('mazo') ?> Recurrir</summary><div>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="recurrir"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <div class="campo"><label>Motivo del recurso</label><textarea name="motivo" required maxlength="1500" style="min-height:80px"></textarea></div>
          <button class="btn btn-sm btn-acento btn-titulo">Presentar recurso</button></form></div></details>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
<?php manual_fin();
