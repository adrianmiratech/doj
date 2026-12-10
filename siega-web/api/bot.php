<?php
/* API privada para el bot de Discord (Alfonso Miler).
 * Autenticación: cabecera «X-Bot-Token: <clave de Panel de mando › Ajustes>».
 *
 *  POST {accion:"contratar", discord_id, usuario, personaje, rango, mando:bool}
 *    Busca la cuenta por discord_id; si no, por nombre de Discord (y la vincula).
 *    - Si existe: la activa, le pone el rango y, si procede, rol de mando.
 *    - Si no existe: la crea activa con un PIN aleatorio que se devuelve UNA vez.
 *    Respuesta: {ok, resultado: creada|vinculada|actualizada, id, usuario, pin?}
 *
 *  Otras acciones (todas POST JSON):
 *   config        {departamentos}                      el bot manda sus departamentos/cargos al arrancar
 *   cola          {}                                   avisos pendientes para Discord (los marca como entregados)
 *   cola_hecho    {id, error?}                         confirma (o informa del fallo) de un aviso
 *   miembro       {discord_id}                         datos web de un miembro (rango, estado, sanciones activas)
 *   sync_discord  {discord_id, usuario, antes[], ahora[], por?}   cambios de cargo hechos en Discord
 *   baja          {discord_id, motivo, por}            despido o salida del servidor → suspende la cuenta (no la borra)
 *   rango         {discord_id, rango, por, motivo?}    /ascender /degradar
 *   sancion       {discord_id, usuario, nombre, tipo, motivo, dias?, por}
 *   oposicion_nueva {discord_id, usuario, nombre_ic, puesto, respuestas{}}
 *   oposicion     {id}                                 datos de una oposición
 *   contratado    {oposicion_id, ok, error?}           resultado de una contratación pedida desde la web
 */
const DOJ_SIN_SESION = true;   // el bot no usa cookies: sin sesión (en Vercel cada petición crearía una fila)
require_once __DIR__ . '/../inc/bootstrap.php';

$token = bot_token();
// X-Bot-Token: Apache/hostings compartidos suelen quitar la cabecera Authorization antes de llegar a PHP
$auth  = $_SERVER['HTTP_X_BOT_TOKEN'] ?? preg_replace('/^Bearer\s+/', '', $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (strlen($token) < 32 || !hash_equals($token, (string)$auth)) json_out(['ok' => false, 'error' => 'No autorizado'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'Usa POST'], 405);

$in = entrada_json();
$txt = fn($k, $max = 60) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);

// Envíos del bot sin duplicar: si la web no respondía, el bot los guarda y los reenvía después con el mismo _idem.
// Si ya se había recibido (p. ej. llegó pero la respuesta se perdió), se devuelve la misma respuesta sin repetir nada.
$idem = preg_match('/^[\w-]{8,64}$/', (string)($in['_idem'] ?? '')) ? $in['_idem'] : null;
if ($idem) {
    $ya = fila('SELECT respuesta FROM bot_envios WHERE idem = ?', [$idem]);
    if ($ya) { $r = json_decode((string)$ya['respuesta'], true) ?: ['ok' => true]; $r['repetido'] = true; json_out($r); }
    ob_start();
    register_shutdown_function(function () use ($idem, $in) {
        $salida = (string)ob_get_contents();
        $r = json_decode($salida, true);
        if (!is_array($r) || empty($r['ok'])) return;     // los errores no se guardan: el bot puede reintentar
        unset($r['pin']);                                 // el PIN de una cuenta nueva no se guarda en claro
        try {
            q('INSERT INTO bot_envios (idem, accion, respuesta, fecha) VALUES (?,?,?,?)', [$idem, mb_substr((string)($in['accion'] ?? ''), 0, 60), json_encode($r, JSON_UNESCAPED_UNICODE), time()]);
        } catch (Throwable) { }
    });
}

switch ($in['accion'] ?? '') {
    case 'contratar':
        $did     = $txt('discord_id', 32);
        $usuario = $txt('usuario');
        $pj      = $txt('personaje') ?: $usuario;
        $rango   = $txt('rango', 80);
        $mando   = !empty($in['mando']);
        if (!preg_match('/^\d{15,25}$/', $did)) json_out(['ok' => false, 'error' => 'discord_id no válido'], 400);
        if (mb_strlen($usuario) < 2) json_out(['ok' => false, 'error' => 'Falta el nombre de Discord'], 400);
        if (!in_array($rango, rangos(), true)) json_out(['ok' => false, 'error' => "El rango «{$rango}» no existe en la web: añádelo en Panel de mando › Ajustes"], 400);

        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$did]);
        $resultado = 'actualizada';
        if (!$u) {
            // Cuenta creada a mano en la web con el mismo nombre de Discord y aún sin vincular
            $u = fila('SELECT * FROM usuarios WHERE LOWER(discord) = LOWER(?) AND discord_id IS NULL', [$usuario]);
            if ($u) { q('UPDATE usuarios SET discord_id = ? WHERE id = ?', [$did, $u['id']]); $resultado = 'vinculada'; }
        }

        if ($u) {
            $rol = $u['rol'] === 'admin' ? 'admin' : ($mando ? 'mando' : $u['rol']);
            q("UPDATE usuarios SET rango = ?, rol = ?, estado = 'activa' WHERE id = ?", [$rango, $rol, $u['id']]);
            actividad('Contratación (acceso al panel)', "{$u['personaje']} → $rango ($resultado)", 'discord', $txt('por', 120) ?: 'Bot');
            json_out(['ok' => true, 'resultado' => $resultado, 'id' => (int)$u['id'], 'usuario' => $u['discord']]);
        }

        // Nueva cuenta. Si el nombre ya lo usa otra cuenta vinculada a otro Discord, se usa el ID.
        $login = valor('SELECT COUNT(*) FROM usuarios WHERE LOWER(discord) = LOWER(?)', [$usuario]) ? $did : $usuario;
        $pin = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        q('INSERT INTO usuarios (discord, discord_id, personaje, pin_hash, rango, estado, rol, alta) VALUES (?,?,?,?,?,?,?,?)',
          [$login, $did, $pj, password_hash($pin, PASSWORD_DEFAULT), $rango, 'activa', $mando ? 'mando' : 'miembro', ahora()]);
        actividad('Contratación (acceso al panel)', "$pj → $rango (cuenta nueva)", 'discord', $txt('por', 120) ?: 'Bot');
        json_out(['ok' => true, 'resultado' => 'creada', 'id' => (int)db()->lastInsertId(), 'usuario' => $login, 'pin' => $pin]);

    case 'ticket_config':
        json_out(['ok' => true, 'config' => ticket_config(), 'version' => ticket_config_version()]);

    case 'ticket_abrir':
        $did = $txt('discord_id', 32);
        if (!preg_match('/^\d{15,25}$/', $did)) json_out(['ok' => false, 'error' => 'discord_id no válido'], 400);
        $tipo = $txt('tipo', 40);
        if (!in_array($tipo, array_column(ticket_tipos(), 'clave'), true)) json_out(['ok' => false, 'error' => 'Ese tipo de ticket ya no existe.']);
        $max = ticket_config()['max_abiertos'];
        $abiertos = (int)valor("SELECT COUNT(*) FROM tickets WHERE discord_id = ? AND estado = 'abierto'", [$did]);
        if ($abiertos >= $max) json_out(['ok' => false, 'error' => "Ya tienes $abiertos ticket(s) abierto(s). Ciérralo(s) antes de abrir otro."]);
        q('INSERT INTO tickets (discord_id, usuario, tipo, asunto, descripcion, estado, abierto) VALUES (?,?,?,?,?,?,?)',
          [$did, $txt('usuario'), $tipo, $txt('asunto', 120) ?: 'Sin asunto', $txt('descripcion', 2000), 'abierto', ahora()]);
        $id = (int)db()->lastInsertId();
        actividad('Ticket abierto', "#$id · " . ticket_tipo_nombre($tipo) . ' · ' . $txt('asunto', 120), 'discord', $txt('usuario'));
        json_out(['ok' => true, 'id' => $id]);

    case 'ticket_canal':
        q('UPDATE tickets SET canal_id = ? WHERE id = ?', [$txt('canal_id', 32), (int)($in['id'] ?? 0)]);
        json_out(['ok' => true]);

    case 'ticket_reclamar':
        $t = fila('SELECT * FROM tickets WHERE id = ?', [(int)($in['id'] ?? 0)]);
        if (!$t) json_out(['ok' => false, 'error' => 'Ticket no encontrado']);
        q('UPDATE tickets SET reclamado_por = ? WHERE id = ?', [$txt('por', 120), $t['id']]);
        actividad('Ticket reclamado', "#{$t['id']}", 'discord', $txt('por', 120));
        json_out(['ok' => true]);

    case 'ticket_cerrar':
        $t = fila('SELECT * FROM tickets WHERE id = ?', [(int)($in['id'] ?? 0)]);
        if (!$t) json_out(['ok' => false, 'error' => 'Ticket no encontrado']);
        $tr = is_array($in['transcripcion'] ?? null) ? $in['transcripcion'] : [];
        q("UPDATE tickets SET estado = 'cerrado', cerrado = ?, cerrado_por = ?, motivo_cierre = ?, mensajes = ?, transcripcion = ? WHERE id = ?",
          [ahora(), $txt('por', 120), $txt('motivo', 1000), count($tr), json_encode($tr, JSON_UNESCAPED_UNICODE), $t['id']]);
        actividad('Ticket cerrado', "#{$t['id']} · " . count($tr) . ' mensajes' . ($txt('motivo', 300) ? ' · ' . $txt('motivo', 300) : ''), 'discord', $txt('por', 120));
        json_out(['ok' => true, 'enlace' => url_publica() . '/manual/ticket?id=' . $t['id']]);

    // Anuncios internos: espejo del canal 📌・anuncios-internos
    case 'anuncio_sync':
        $mid = $txt('msg_id', 32);
        if (!preg_match('/^\d{15,25}$/', $mid)) json_out(['ok' => false, 'error' => 'msg_id no válido'], 400);
        $d = [$txt('autor', 120) ?: '?', $txt('avatar', 300) ?: null, $txt('titulo', 190) ?: null, mb_substr((string)($in['contenido'] ?? ''), 0, 8000),
              json_encode(array_slice(array_values(array_filter((array)($in['adjuntos'] ?? []), 'is_string')), 0, 10)), $txt('fecha', 30) ?: ahora()];
        if ($ya = fila('SELECT id FROM anuncios WHERE discord_msg_id = ?', [$mid])) {
            q('UPDATE anuncios SET autor=?, autor_avatar=?, titulo=?, contenido=?, adjuntos=?, fecha=?, editado=? WHERE id=?', [...$d, !empty($in['editado']) ? ahora() : null, $ya['id']]);
        } else q('INSERT INTO anuncios (autor, autor_avatar, titulo, contenido, adjuntos, fecha, discord_msg_id) VALUES (?,?,?,?,?,?,?)', [...$d, $mid]);
        json_out(['ok' => true]);

    case 'anuncio_borrar':
        $a = fila('SELECT * FROM anuncios WHERE discord_msg_id = ?', [$txt('msg_id', 32)]);
        if ($a) { papelera_guardar('Anuncio', mb_strimwidth((string)($a['titulo'] ?: $a['contenido']), 0, 80, '…'), ['anuncios' => ['SELECT * FROM anuncios WHERE id = ?', [$a['id']]]]);
                  q('DELETE FROM anuncios WHERE id = ?', [$a['id']]); actividad('Anuncio borrado en Discord', (string)($a['titulo'] ?: mb_substr((string)$a['contenido'], 0, 80)), 'discord', 'Discord'); }
        json_out(['ok' => true]);

    case 'config':
        $deps = [];
        foreach ((array)($in['departamentos'] ?? []) as $k => $d) {
            if (!preg_match('/^[a-z_]{2,30}$/', (string)$k) || !is_array($d)) continue;
            $deps[$k] = ['nombre' => mb_substr((string)($d['nombre'] ?? $k), 0, 60), 'emoji' => mb_substr((string)($d['emoji'] ?? ''), 0, 8),
                         'cargos' => array_values(array_map(fn($c) => mb_substr((string)$c, 0, 80), (array)($d['cargos'] ?? []))), 'oposiciones' => !empty($d['oposiciones'])];
        }
        guardar_ajuste('discord_departamentos', json_encode($deps, JSON_UNESCAPED_UNICODE));
        if (is_array($in['roles'] ?? null)) guardar_ajuste('discord_roles', json_encode(array_values(array_map(fn($r) => mb_substr((string)$r, 0, 100), $in['roles'])), JSON_UNESCAPED_UNICODE));
        $faltan = [];
        foreach ($deps as $d) foreach ($d['cargos'] as $c) if (!in_array($c, rangos(), true)) $faltan[] = $c;
        json_out(['ok' => true, 'url' => url_publica(), 'cargos_sin_rango' => $faltan]);

    case 'cola':
        guardar_ajuste('bot_visto', ahora());
        sanciones_vencidas();
        $items = filas('SELECT * FROM discord_cola WHERE procesado IS NULL ORDER BY id LIMIT 20');
        $out = [];
        foreach ($items as $it) {
            $d = json_decode($it['datos'] ?: '{}', true) ?: [];
            // Datos completos para que el bot no tenga que preguntar
            if ($it['tipo'] === 'sync_miembro' && ($u = fila('SELECT * FROM usuarios WHERE id = ?', [$d['usuario_id'] ?? 0]))) $d['miembro'] = ficha_miembro($u);
            if (in_array($it['tipo'], ['sancion', 'sancion_fin'], true) && ($sn = fila('SELECT * FROM sanciones WHERE id = ?', [$d['id'] ?? 0]))) $d['sancion'] = $sn + ['tipo_txt' => SANCION_TIPOS[$sn['tipo']] ?? $sn['tipo']];
            if ($it['tipo'] === 'oposicion' && ($op = fila('SELECT * FROM oposiciones WHERE id = ?', [$d['id'] ?? 0]))) $d['oposicion'] = ficha_oposicion($op);
            if ($it['tipo'] === 'agenda' && ($ag = fila('SELECT * FROM agenda WHERE id = ?', [$d['id'] ?? 0]))) $d['agenda'] = ficha_agenda($ag) + ['enlace' => url_publica() . '/manual/agenda#s' . $ag['id']];
            if ($it['tipo'] === 'citacion' && ($ci = fila('SELECT * FROM citaciones WHERE id = ?', [$d['id'] ?? 0]))) $d['citacion'] = ficha_citacion($ci) + ['enlace' => url_publica() . '/manual/citaciones#c' . $ci['id']];
            if ($it['tipo'] === 'sentencia' && ($st = fila('SELECT * FROM sentencias WHERE id = ?', [$d['id'] ?? 0]))) $d['sentencia'] = ficha_sentencia($st) + ['enlace' => url_publica() . '/manual/sentencias#n' . $st['id']];
            if (!empty($d['enlace'])) $d['enlace'] = url_publica() . '/' . ltrim($d['enlace'], '/');
            $out[] = ['id' => (int)$it['id'], 'tipo' => $it['tipo'], 'datos' => $d];
            // Marca como entregado y borra el PIN de la cola (solo viaja una vez)
            unset($d['pin']);
            q('UPDATE discord_cola SET procesado = ?, datos = ? WHERE id = ?', [ahora(), json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $it['id']]);
        }
        json_out(['ok' => true, 'items' => $out, 'url' => url_publica(), 'ticket_version' => ticket_config_version()]);

    case 'cola_hecho':
        if (!empty($in['error'])) {
            q('UPDATE discord_cola SET error = ? WHERE id = ?', [mb_substr((string)$in['error'], 0, 1000), (int)($in['id'] ?? 0)]);
            actividad('Aviso de Discord fallido', "#" . (int)($in['id'] ?? 0) . ': ' . mb_substr((string)$in['error'], 0, 300), 'discord', 'Bot');
        }
        json_out(['ok' => true]);

    case 'publicado':
        // El bot avisa del mensaje (y del evento, en la agenda) que ha creado en Discord, para editarlos después
        $tabla = ['agenda' => 'agenda', 'sentencia' => 'sentencias', 'citacion' => 'citaciones'][$in['tabla'] ?? ''] ?? null;
        if (!$tabla) json_out(['ok' => false, 'error' => 'Tabla no válida'], 400);
        $sets = []; $vals = [];
        foreach (['msg_id' => 'discord_msg_id', 'evento_id' => 'discord_evento_id'] as $k => $col) {
            if (!array_key_exists($k, $in) || ($tabla !== 'agenda' && $k === 'evento_id')) continue;
            $v = $txt($k, 32); if ($v !== '' && !preg_match('/^\d{15,25}$/', $v)) continue;
            $sets[] = "$col = ?"; $vals[] = $v ?: null;
        }
        if ($sets) q("UPDATE $tabla SET " . implode(', ', $sets) . ' WHERE id = ?', [...$vals, (int)($in['id'] ?? 0)]);
        json_out(['ok' => true]);

    case 'miembro':
        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$txt('discord_id', 32)]);
        json_out(['ok' => true, 'miembro' => $u ? ficha_miembro($u) : null]);

    case 'sync_discord':
        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$txt('discord_id', 32)]);
        if (!$u) json_out(['ok' => true, 'cambio' => false, 'motivo' => 'sin cuenta']);
        $antes = array_values(array_filter((array)($in['antes'] ?? []), 'is_string'));
        $ahora = array_values(array_filter((array)($in['ahora'] ?? []), 'is_string'));
        $por = $txt('por', 120) ?: 'Discord';
        $cambios = [];
        // Cargo más alto que tiene ahora y que exista como rango en la web
        $nuevo = null;
        foreach (array_reverse(rangos()) as $r) if (in_array($r, $ahora, true)) { $nuevo = $r; break; }
        if ($nuevo && $nuevo !== $u['rango']) { q('UPDATE usuarios SET rango = ? WHERE id = ?', [$nuevo, $u['id']]); $cambios[] = "rango {$u['rango']} → $nuevo"; }
        if (!$ahora && $antes && $u['estado'] === 'activa' && $u['rol'] !== 'admin') { q("UPDATE usuarios SET estado = 'suspendida' WHERE id = ?", [$u['id']]); $cambios[] = 'cuenta suspendida (ya no tiene cargo en Discord)'; }
        if ($ahora && !$antes && $u['estado'] === 'suspendida'
            && !valor("SELECT COUNT(*) FROM sanciones WHERE usuario_id = ? AND estado = 'activa' AND tipo IN ('suspension','expulsion')", [$u['id']])) {
            q("UPDATE usuarios SET estado = 'activa' WHERE id = ?", [$u['id']]); $cambios[] = 'cuenta reactivada';
        }
        if ($cambios) actividad('Sincronización desde Discord', "{$u['personaje']}: " . implode(', ', $cambios), 'discord', $por);
        json_out(['ok' => true, 'cambio' => (bool)$cambios, 'cambios' => $cambios]);

    case 'baja':
        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$txt('discord_id', 32)]);
        if (!$u) json_out(['ok' => true, 'cambio' => false]);
        if ($u['rol'] === 'admin') json_out(['ok' => false, 'error' => 'Es administración de la web: no se suspende automáticamente.']);
        $cambio = $u['estado'] !== 'suspendida';
        if ($cambio) q("UPDATE usuarios SET estado = 'suspendida' WHERE id = ?", [$u['id']]);
        actividad('Baja', "{$u['personaje']}: " . $txt('motivo', 500), 'discord', $txt('por', 120) ?: 'Discord');
        json_out(['ok' => true, 'cambio' => $cambio, 'usuario' => $u['discord']]);

    case 'rango':
        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$txt('discord_id', 32)]);
        $rango = $txt('rango', 80);
        if (!$u) json_out(['ok' => true, 'cambio' => false, 'motivo' => 'Sin cuenta en el panel']);
        if (!in_array($rango, rangos(), true)) json_out(['ok' => false, 'error' => "El rango «{$rango}» no existe en la web"]);
        $mando = array_key_exists('mando', $in) ? (bool)$in['mando'] : null;
        $rol = $u['rol'] === 'admin' ? 'admin' : ($mando === null ? $u['rol'] : ($mando ? 'mando' : 'miembro'));
        q('UPDATE usuarios SET rango = ?, rol = ? WHERE id = ?', [$rango, $rol, $u['id']]);
        actividad('Cambio de rango', "{$u['personaje']}: {$u['rango']} → $rango" . ($txt('motivo', 300) ? ' · ' . $txt('motivo', 300) : ''), 'discord', $txt('por', 120) ?: 'Discord');
        json_out(['ok' => true, 'cambio' => true]);

    case 'sancion':
        $tipo = $txt('tipo', 20);
        if (!isset(SANCION_TIPOS[$tipo])) json_out(['ok' => false, 'error' => 'Tipo de sanción no válido'], 400);
        $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$txt('discord_id', 32)]);
        $m = $u ?: ['discord_id' => $txt('discord_id', 32), 'nombre' => $txt('nombre', 80) ?: $txt('usuario')];
        $sid = sancion_crear($m, $tipo, $txt('motivo', 1500), (int)($in['dias'] ?? 0), $txt('por', 120), false);
        $sn = fila('SELECT * FROM sanciones WHERE id = ?', [$sid]);
        $prev = (int)valor('SELECT COUNT(*) FROM sanciones WHERE discord_id = ? AND id <> ?', [$m['discord_id'], $sid]);
        json_out(['ok' => true, 'id' => $sid, 'hasta' => $sn['hasta'], 'con_cuenta' => (bool)$u, 'anteriores' => $prev]);

    case 'oposicion_nueva':
        $did = $txt('discord_id', 32);
        if (!preg_match('/^\d{15,25}$/', $did)) json_out(['ok' => false, 'error' => 'discord_id no válido'], 400);
        if ($ab = fila("SELECT * FROM oposiciones WHERE discord_id = ? AND estado IN ('pendiente','revision','examen','examen_hecho','apto','contratando')", [$did]))
            json_out(['ok' => false, 'error' => 'Ya tienes una solicitud abierta (#' . $ab['id'] . ', ' . (OPOSICION_ESTADOS[$ab['estado']] ?? $ab['estado']) . ').']);
        $resp = [];
        foreach ((array)($in['respuestas'] ?? []) as $k => $v) $resp[mb_substr((string)$k, 0, 80)] = mb_substr((string)$v, 0, 2000);
        q('INSERT INTO oposiciones (discord_id, discord_nombre, nombre_ic, puesto, respuestas, estado, creada, actualizada) VALUES (?,?,?,?,?,?,?,?)',
          [$did, $txt('usuario'), $txt('nombre_ic', 60), $txt('puesto', 40), json_encode($resp, JSON_UNESCAPED_UNICODE), 'pendiente', ahora(), ahora()]);
        $id = (int)db()->lastInsertId();
        actividad('Oposición presentada', $txt('nombre_ic', 60) . ' · ' . $txt('puesto', 40), 'discord', $txt('usuario'));
        json_out(['ok' => true, 'id' => $id, 'enlace' => url_publica() . '/manual/mando?t=oposiciones#op-' . $id]);

    case 'oposicion':
        $op = fila('SELECT * FROM oposiciones WHERE id = ?', [(int)($in['id'] ?? 0)]);
        json_out(['ok' => (bool)$op, 'oposicion' => $op ? ficha_oposicion($op) : null]);

    case 'contratado':
        $op = fila('SELECT * FROM oposiciones WHERE id = ?', [(int)($in['oposicion_id'] ?? 0)]);
        if ($op) {
            $ok = !empty($in['ok']);
            q('UPDATE oposiciones SET estado = ?, actualizada = ?, nota_interna = ? WHERE id = ?',
              [$ok ? 'contratado' : 'apto', ahora(), (string)$op['nota_interna'] . ($ok ? '' : "\n[" . ahora() . '] Error al contratar: ' . $txt('error', 500)), $op['id']]);
            if ($ok && ($u = fila('SELECT id FROM usuarios WHERE discord_id = ?', [$op['discord_id']]))) q('UPDATE oposiciones SET usuario_id = ? WHERE id = ?', [$u['id'], $op['id']]);
            actividad($ok ? 'Opositor contratado' : 'Error al contratar opositor', $op['nombre_ic'] . ($ok ? '' : ': ' . $txt('error', 300)), 'discord', 'Bot');
        }
        json_out(['ok' => true]);

    default:
        json_out(['ok' => false, 'error' => 'Acción desconocida'], 400);
}

function ficha_miembro(array $u): array {
    return ['id' => (int)$u['id'], 'discord_id' => $u['discord_id'], 'usuario' => $u['discord'], 'personaje' => $u['personaje'], 'rango' => $u['rango'],
            'rol' => $u['rol'], 'estado' => $u['estado'],
            'sanciones_activas' => filas("SELECT id, tipo, motivo, hasta FROM sanciones WHERE usuario_id = ? AND estado = 'activa'", [$u['id']])];
}
function ficha_oposicion(array $op): array {
    $op['estado_txt'] = OPOSICION_ESTADOS[$op['estado']] ?? $op['estado'];
    $op['examen'] = $op['examen_id'] ? valor('SELECT titulo FROM examenes WHERE id = ?', [$op['examen_id']]) : null;
    $op['usuario'] = $op['usuario_id'] ? valor('SELECT discord FROM usuarios WHERE id = ?', [$op['usuario_id']]) : null;
    unset($op['nota_interna']);
    return $op;
}
