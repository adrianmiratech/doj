<?php
/* Exporta los resultados de un examen a CSV (se abre en Excel). ?respuestas=1 añade cada respuesta. */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = exigir_mando();
$ex = fila('SELECT * FROM examenes WHERE id = ?', [(int)($_GET['examen'] ?? 0)]);
if (!$ex) { http_response_code(404); exit('Ese examen no existe.'); }
$conResp = !empty($_GET['respuestas']);
$estados = ['en_curso' => 'En curso', 'entregado' => 'Entregado', 'tiempo' => 'Fuera de tiempo', 'expulsado' => 'Expulsado'];
$ints = filas('SELECT i.*, u.personaje, u.discord, u.rango FROM examen_intentos i LEFT JOIN usuarios u ON u.id = i.usuario_id WHERE i.examen_id = ? ORDER BY u.personaje, i.id', [$ex['id']]);
actividad('Exportar resultados', $ex['titulo'] . ($conResp ? ' (con respuestas)' : ''));

$nombre = 'resultados_' . preg_replace('/[^a-z0-9]+/i', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ex['titulo']) ?: 'examen') . '_' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea bien las tildes
$sep = ';';
$cab = ['Miembro', 'Discord', 'Rango', 'Inicio', 'Fin', 'Estado', 'Avisos', 'Puntos', 'Puntos máx.', 'Nota %', 'Nota a mano', 'Resultado', 'Comentario'];
if ($conResp) $cab = array_merge($cab, ['Pregunta', 'Tipo', 'Respuesta', 'Puntos pregunta', 'Puntos obtenidos']);
fputcsv($out, $cab, $sep);
foreach ($ints as $it) {
    $res = $it['estado'] === 'en_curso' ? 'En curso' : (examen_pendiente($it) ? 'Por corregir' : (examen_aprobado($it, $ex) ? 'Apto' : 'No apto'));
    $base = [$it['personaje'] ?? ('#' . $it['usuario_id']), $it['discord'] ?? '', $it['rango'] ?? '', $it['inicio'], $it['fin'] ?? '', $estados[$it['estado']] ?? $it['estado'],
             (int)$it['avisos'], fmt_puntos($it['puntos'] ?? 0), fmt_puntos($it['puntos_max'] ?? 0), examen_nota($it), $it['nota_manual'] ?? '', $res, (string)($it['comentario'] ?? '')];
    if (!$conResp) { fputcsv($out, $base, $sep); continue; }
    $pr = json_decode($it['preguntas'] ?: '[]', true) ?: []; $rs = json_decode($it['respuestas'] ?: '{}', true) ?: []; $cr = json_decode(($it['correccion'] ?? '') ?: '{}', true) ?: [];
    if (!$pr) fputcsv($out, $base, $sep);
    foreach ($pr as $k => $p) {
        $t = examen_tipo($p); $r = $rs[$k] ?? null;
        $txt = $r === null ? '' : (in_array($t, ['test', 'vf'], true) ? ($p['opciones'][(int)$r] ?? '?') : (string)$r);
        $obt = $cr[$k] ?? examen_puntos_pregunta($p, $r);
        fputcsv($out, array_merge($base, [$p['pregunta'], EXAMEN_TIPOS[$t] ?? $t, $txt, fmt_puntos($p['puntos'] ?? 1), $obt === null ? 'Por corregir' : fmt_puntos($obt)]), $sep);
    }
}
fclose($out);
