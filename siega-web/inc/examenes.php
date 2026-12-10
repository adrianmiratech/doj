<?php
/* Exámenes oficiales: mientras hay uno en curso, el miembro no puede ver nada más del manual.
 * Las respuestas correctas solo están en el servidor.
 *
 * Un examen mezcla:
 *  - Preguntas propias que escribe el mando (tabla examen_preguntas), de varios tipos y con sus puntos.
 *  - Preguntas automáticas tipo test sacadas del manual (num_preguntas, 0 = ninguna), 1 punto cada una.
 * Las de desarrollo (y las cortas sin respuestas aceptadas) las corrige un mando a mano. */

const EXAMEN_MAX_MINUTOS = 120;
const EXAMEN_MAX_AVISOS  = 3;
const EXAMEN_MARGEN_SEG  = 15;   // margen por la latencia al entregar justo al final
const EXAMEN_TIPOS = [
    'test'  => 'Tipo test',
    'vf'    => 'Verdadero / Falso',
    'corta' => 'Respuesta corta',
    'larga' => 'Desarrollo (respuesta larga)',
];
const EXAMEN_MAX_CORTA = 300;
const EXAMEN_MAX_LARGA = 6000;

/** Intento en curso del usuario (lo cierra si ya se le acabó el tiempo). */
function examen_en_curso(int $uid): ?array {
    $i = fila("SELECT * FROM examen_intentos WHERE usuario_id = ? AND estado = 'en_curso' ORDER BY id DESC", [$uid]);
    if (!$i) return null;
    if (time() > strtotime($i['limite']) + EXAMEN_MARGEN_SEG) { examen_cerrar($i, 'tiempo'); return null; }
    return $i;
}

function examen_log(array &$i, string $evento): void {
    $ev = json_decode($i['eventos'] ?: '[]', true) ?: [];
    $ev[] = [date('H:i:s'), $evento];
    $i['eventos'] = json_encode(array_slice($ev, -100), JSON_UNESCAPED_UNICODE);
}

/** Texto comparable para respuestas cortas: sin mayúsculas, tildes, signos ni espacios dobles. */
function examen_normaliza_txt(string $s): string {
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', '', normaliza($s))));
}

/** Tipo de una pregunta guardada. Las automáticas y las de intentos antiguos (proc, cp, cod…) son tipo test. */
function examen_tipo(array $p): string { $t = $p['tipo'] ?? 'test'; return isset(EXAMEN_TIPOS[$t]) ? $t : 'test'; }

/** Puntos de una pregunta. null = la tiene que corregir un mando. */
function examen_puntos_pregunta(array $p, $r, $manual = null): ?float {
    $pts = (float)($p['puntos'] ?? 1);
    if ($manual !== null && $manual !== '') return max(0.0, min($pts, (float)$manual));
    $tipo = examen_tipo($p);
    if ($tipo === 'test' || $tipo === 'vf') return ($r !== null && $r !== '' && (int)$r === (int)$p['correcta']) ? $pts : 0.0;
    if ($r === null || trim((string)$r) === '') return 0.0;
    if ($tipo === 'corta' && !empty($p['aceptadas']))
        return in_array(examen_normaliza_txt((string)$r), array_map('examen_normaliza_txt', $p['aceptadas']), true) ? $pts : 0.0;
    return null;
}

/** Puntúa un intento. $corr = correcciones manuales [nº pregunta => puntos]. */
function examen_puntuar(array $pregs, array $resp, array $corr = []): array {
    $obt = 0.0; $max = 0.0; $pend = 0; $ok = 0;
    foreach ($pregs as $k => $p) {
        $pts = (float)($p['puntos'] ?? 1); $max += $pts;
        $s = examen_puntos_pregunta($p, $resp[$k] ?? null, $corr[$k] ?? null);
        if ($s === null) { $pend++; continue; }
        $obt += $s;
        if ($pts > 0 && $s >= $pts) $ok++;
    }
    return ['puntos' => round($obt, 2), 'max' => round($max, 2), 'pendientes' => $pend, 'aciertos' => $ok];
}

/** Corrige y cierra un intento. $estado: entregado | tiempo | expulsado */
function examen_cerrar(array $i, string $estado): array {
    $pregs = json_decode($i['preguntas'] ?: '[]', true) ?: [];
    $c = examen_puntuar($pregs, json_decode($i['respuestas'] ?: '{}', true) ?: [], json_decode(($i['correccion'] ?? '') ?: '{}', true) ?: []);
    examen_log($i, ['entregado' => 'Entregado', 'tiempo' => 'Se acabó el tiempo', 'expulsado' => 'Expulsado por cambiar de pantalla'][$estado] ?? $estado);
    $fin = min(time(), strtotime($i['limite']));
    q("UPDATE examen_intentos SET estado = ?, fin = ?, aciertos = ?, total = ?, puntos = ?, puntos_max = ?, pendientes = ?, eventos = ? WHERE id = ? AND estado = 'en_curso'",
      [$estado, date('Y-m-d H:i:s', $estado === 'tiempo' ? strtotime($i['limite']) : max($fin, strtotime($i['inicio']))),
       $c['aciertos'], count($pregs), $c['puntos'], $c['max'], $c['pendientes'], $i['eventos'], $i['id']]);
    $f = fila('SELECT * FROM examen_intentos WHERE id = ?', [$i['id']]);
    examen_avisar($f, true);
    return $f;
}

/** Avisos al entregar o corregir: a la dirección si hay que corregir, al miembro con su nota, y a la oposición si la hay. */
function examen_avisar(array $i, bool $alEntregar): void {
    try {
        $ex = fila('SELECT * FROM examenes WHERE id = ?', [$i['examen_id']]);
        $u = fila('SELECT * FROM usuarios WHERE id = ?', [$i['usuario_id']]);
        if (!$ex || !$u) return;
        $enlace = 'manual/mando?t=examenes#ex-' . $ex['id'];
        if (examen_pendiente($i)) {
            if ($alEntregar) discord_encolar('aviso_direccion', ['ajuste' => 'aviso_examenes', 'titulo' => '📝 Examen por corregir',
                'texto' => "**{$u['personaje']}** ha entregado «{$ex['titulo']}» y tiene {$i['pendientes']} pregunta(s) para corregir a mano.", 'enlace' => $enlace]);
        } else {
            $ap = examen_aprobado($i, $ex);
            $visible = (int)$ex['mostrar_resultado'] === 1 || !$alEntregar;
            if ($u['discord_id'] && $visible && $i['estado'] !== 'en_curso')
                discord_encolar('md', ['discord_id' => $u['discord_id'], 'titulo' => $ap ? '✅ Examen aprobado' : '❌ Examen no superado',
                    'texto' => "Resultado de «{$ex['titulo']}»: **" . examen_nota($i) . '%** (' . examen_puntos_txt($i) . '). Hacía falta un ' . (int)$ex['nota_minima'] . '%.'
                        . (trim((string)($i['comentario'] ?? '')) !== '' ? "\n\n**Comentario del mando:** " . $i['comentario'] : ''), 'enlace' => 'manual/examen']);
            if ($alEntregar && !$visible) discord_encolar('aviso_direccion', ['ajuste' => 'aviso_examenes', 'titulo' => '📝 Examen entregado',
                'texto' => "**{$u['personaje']}** ha entregado «{$ex['titulo']}» (" . examen_nota($i) . '%). La nota está oculta hasta que guardes la corrección.', 'enlace' => $enlace]);
        }
        // Oposiciones: el examen de acceso decide el siguiente paso
        $op = fila("SELECT * FROM oposiciones WHERE usuario_id = ? AND examen_id = ? AND estado IN ('examen','examen_hecho') ORDER BY id DESC", [$u['id'], $ex['id']]);
        if ($op && !examen_pendiente($i)) {
            $nuevo = examen_aprobado($i, $ex) ? 'apto' : 'no_apto';
            q('UPDATE oposiciones SET estado = ?, actualizada = ? WHERE id = ?', [$nuevo, ahora(), $op['id']]);
            discord_encolar('oposicion', ['id' => (int)$op['id']]);
        } elseif ($op && $op['estado'] === 'examen') {
            q("UPDATE oposiciones SET estado = 'examen_hecho', actualizada = ? WHERE id = ?", [ahora(), $op['id']]);
            discord_encolar('oposicion', ['id' => (int)$op['id']]);
        }
    } catch (Throwable) { }
}

/** Nota en %: la manual si el mando la ha puesto; si no, por puntos (o aciertos en intentos antiguos). */
function examen_nota(array $i): int {
    if (($i['nota_manual'] ?? null) !== null && $i['nota_manual'] !== '') return (int)$i['nota_manual'];
    if ((float)($i['puntos_max'] ?? 0) > 0) return (int)round((float)$i['puntos'] * 100 / (float)$i['puntos_max']);
    return $i['total'] ? (int)round($i['aciertos'] * 100 / $i['total']) : 0;
}
function examen_tiene_nota_manual(array $i): bool { return ($i['nota_manual'] ?? null) !== null && $i['nota_manual'] !== ''; }
/** Entregado pero con preguntas por corregir y sin nota manual. */
function examen_pendiente(array $i): bool {
    return $i['estado'] !== 'en_curso' && $i['estado'] !== 'expulsado' && (int)($i['pendientes'] ?? 0) > 0 && !examen_tiene_nota_manual($i);
}
function examen_aprobado(array $i, array $ex): bool {
    if ($i['estado'] === 'en_curso' || examen_pendiente($i)) return false;
    if ($i['estado'] === 'expulsado' && !examen_tiene_nota_manual($i)) return false;
    return examen_nota($i) >= (int)$ex['nota_minima'];
}
function fmt_puntos($n): string { return rtrim(rtrim(number_format((float)$n, 2, ',', ''), '0'), ','); }
/** «7,5/10 pts» o «14/20» en intentos antiguos. */
function examen_puntos_txt(array $i): string {
    return (float)($i['puntos_max'] ?? 0) > 0 ? fmt_puntos($i['puntos']) . '/' . fmt_puntos($i['puntos_max']) . ' pts' : (int)$i['aciertos'] . '/' . (int)$i['total'];
}

/** Exámenes activos que puede hacer el usuario: para él, dentro de plazo y con intentos libres. */
function examenes_disponibles(int $uid): array {
    $out = [];
    foreach (filas('SELECT * FROM examenes WHERE activo = 1 ORDER BY id DESC') as $ex) {
        $dest = $ex['destinatarios'] ?: 'todos';
        if ($dest !== 'todos' && !in_array($uid, array_map('intval', json_decode($dest, true) ?: []), true)) continue;
        if (!empty($ex['fecha_limite']) && strtotime($ex['fecha_limite']) < time()) continue;
        $hechos = (int)valor('SELECT COUNT(*) FROM examen_intentos WHERE examen_id = ? AND usuario_id = ?', [$ex['id'], $uid]);
        $max = max(1, (int)($ex['intentos_max'] ?? 1));
        if ($hechos >= $max) continue;
        // Si ya lo ha aprobado, o tiene un intento sin corregir, no puede empezar otro
        foreach (filas("SELECT * FROM examen_intentos WHERE examen_id = ? AND usuario_id = ? AND estado <> 'en_curso'", [$ex['id'], $uid]) as $it)
            if (examen_aprobado($it, $ex) || examen_pendiente($it)) continue 2;
        $ex['intentos_hechos'] = $hechos;
        $out[] = $ex;
    }
    return $out;
}

/** Preguntas propias de un examen, tal y como se guardan en el intento. */
function examen_preguntas_propias(int $exid): array {
    return array_map(function ($q) {
        $op = json_decode($q['opciones'] ?: '[]', true) ?: [];
        $e = ['tipo' => $q['tipo'], 'grupo' => 'Pregunta del examen', 'clave' => 'exq:' . $q['id'], 'pregunta' => (string)$q['enunciado'],
              'cita' => (string)$q['contexto'], 'puntos' => (float)$q['puntos']];
        if ($q['tipo'] === 'test') $e += ['opciones' => $op, 'correcta' => (int)$q['correcta']];
        elseif ($q['tipo'] === 'vf') $e += ['opciones' => ['Verdadero', 'Falso'], 'correcta' => (int)$q['correcta']];
        else $e += ['aceptadas' => $q['tipo'] === 'corta' ? $op : [], 'criterios' => (string)$q['criterios']];
        return $e;
    }, filas('SELECT * FROM examen_preguntas WHERE examen_id = ? ORDER BY orden, id', [$exid]));
}

/** Nº total de preguntas que tendrá el examen (propias + automáticas). */
function examen_num_preguntas(array $ex): int {
    return (int)valor('SELECT COUNT(*) FROM examen_preguntas WHERE examen_id = ?', [$ex['id']]) + (int)$ex['num_preguntas'];
}

function examen_empezar(array $ex, int $uid): ?string {
    if (examen_en_curso($uid)) return 'Ya tienes un examen en curso.';
    if (!in_array((int)$ex['id'], array_map(fn($e) => (int)$e['id'], examenes_disponibles($uid)), true)) return 'Este examen no está disponible para ti.';
    $barajar = (int)($ex['barajar'] ?? 1) === 1;

    $propias = examen_preguntas_propias((int)$ex['id']);
    if ($barajar) foreach ($propias as &$p) {
        if ($p['tipo'] !== 'test') continue;
        $buena = $p['opciones'][$p['correcta']] ?? null;
        $orden = array_keys($p['opciones']); shuffle($orden);
        $p['opciones'] = array_map(fn($k) => $p['opciones'][$k], $orden);
        $p['correcta'] = (int)array_search($p['correcta'], $orden, true);
        if ($buena === null) $p['correcta'] = 0;
    }
    unset($p);

    // Preguntas automáticas del manual (tipo test, 1 punto)
    $auto = [];
    if ((int)$ex['num_preguntas'] > 0) {
        $grupos = json_decode($ex['grupos'] ?: '[]', true) ?: [];
        $banco = array_values(array_filter(banco_preguntas(), fn($q) => !$grupos || in_array($q['grupo'], $grupos, true)));
        shuffle($banco);
        $vistas = [];
        foreach ($banco as $q) {                       // evita repetir la misma pregunta sobre el mismo apartado
            $k = $q['clave'] . '|' . $q['pregunta'];
            if (isset($vistas[$k]) && count($banco) > $ex['num_preguntas'] * 2) continue;
            $vistas[$k] = 1; $auto[] = array_merge($q, ['tipo' => 'test', 'origen' => $q['tipo'] ?? '', 'puntos' => 1]);
            if (count($auto) >= (int)$ex['num_preguntas']) break;
        }
    }
    $elegidas = array_merge($propias, $auto);
    if ($barajar) shuffle($elegidas);
    if (!$elegidas) return 'Este examen no tiene preguntas. Avisa a un mando.';

    $min = max(1, min(EXAMEN_MAX_MINUTOS, (int)$ex['minutos']));
    $ini = time();
    $ev = json_encode([[date('H:i:s'), 'Empieza el examen']], JSON_UNESCAPED_UNICODE);
    q('INSERT INTO examen_intentos (examen_id, usuario_id, preguntas, respuestas, inicio, limite, estado, avisos, total, eventos) VALUES (?,?,?,?,?,?,?,?,?,?)',
      [$ex['id'], $uid, json_encode($elegidas, JSON_UNESCAPED_UNICODE), '{}', date('Y-m-d H:i:s', $ini), date('Y-m-d H:i:s', $ini + $min * 60), 'en_curso', 0, count($elegidas), $ev]);
    return null;
}

/** Preguntas sin las respuestas correctas ni los criterios, para mandarlas al navegador. */
function examen_preguntas_publicas(array $i): array {
    return array_map(fn($p) => ['tipo' => examen_tipo($p), 'grupo' => $p['grupo'], 'pregunta' => $p['pregunta'], 'cita' => $p['cita'] ?? '',
                                'opciones' => $p['opciones'] ?? [], 'puntos' => (float)($p['puntos'] ?? 1)],
        json_decode($i['preguntas'] ?: '[]', true) ?: []);
}
