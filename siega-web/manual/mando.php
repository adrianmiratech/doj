<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = exigir_mando();
$admin = es_admin($yo);
// Pestañas agrupadas: [grupo => [clave => [nombre, icono, soloAdmin]]]
$GRUPOS_TABS = [
    'Personal'  => ['miembros' => ['Miembros', 'grupo', false], 'oposiciones' => ['Oposiciones', 'birrete', false], 'sanciones' => ['Sanciones', 'alerta', false], 'examenes' => ['Exámenes', 'examen', false]],
    'Atención'  => ['tickets' => ['Tickets', 'ticket', false], 'denuncias' => ['Denuncias', 'denuncia', true]],
    'Contenido' => ['temario' => ['Temario', 'libro', true], 'cp' => ['Código Penal', 'balanza', true], 'checklists' => ['Checklists', 'check', true], 'plantillas' => ['Plantillas', 'plantilla', true], 'notas' => ['Notas extras', 'nota', true]],
    'Sistema'   => ['historial' => ['Historial', 'reloj', true], 'papelera' => ['Papelera', 'papelera', true], 'ajustes' => ['Ajustes', 'ajustes', true]],
];
$tabs = [];
foreach ($GRUPOS_TABS as $g => $ts) foreach ($ts as $k => [$n, , $sa]) if (!$sa || $admin) $tabs[$k] = $n;
$tab = isset($tabs[$_GET['t'] ?? '']) ? $_GET['t'] : 'miembros';
$P = fn($k, $d = '') => trim((string)($_POST[$k] ?? $d));

/* ---------------- Acciones ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $a = $P('accion'); $id = (int)$P('id');
    $soloAdmin = !in_array($a, ['aprobar', 'rechazar', 'miembro', 'examen', 'activar_examen', 'borrar_examen', 'repetir_intento', 'cerrar_intento',
                                'pregunta_examen', 'borrar_pregunta_examen', 'corregir_intento', 'corregir_bloque',
                                'oposicion', 'oposicion_examen', 'oposicion_contratar', 'borrar_oposicion', 'sancion', 'sancion_revocar'], true);
    if ($soloAdmin && !$admin) { http_response_code(403); exit('Solo administración.'); }
    // Antes de borrar algo se guarda en la papelera (se puede restaurar desde la pestaña Papelera)
    $tirar = fn(string $tipo, string $etq, array $consultas) => papelera_guardar($tipo, $etq, $consultas);
    $nombreDe = fn(string $sql) => (string)(valor($sql, [$id]) ?? "#$id");
    $detalle = '';
    try {
        switch ($a) {
            // Miembros
            case 'aprobar':
                q("UPDATE usuarios SET estado = 'activa' WHERE id = ?", [$id]);
                $detalle = $nombreDe('SELECT personaje FROM usuarios WHERE id = ?');
                discord_encolar('sync_miembro', ['usuario_id' => $id, 'cambios' => ['estado' => ['pendiente', 'activa']], 'por' => $yo['personaje']]);
                flash('Cuenta aprobada.'); break;
            case 'rechazar':
                $detalle = $nombreDe('SELECT personaje FROM usuarios WHERE id = ?');
                $tirar('Solicitud de cuenta', $detalle, ['usuarios' => ["SELECT * FROM usuarios WHERE id = ? AND estado = 'pendiente'", [$id]]]);
                q("DELETE FROM usuarios WHERE id = ? AND estado = 'pendiente'", [$id]); flash('Solicitud rechazada (está en la papelera).'); break;
            case 'miembro':
                $obj = fila('SELECT * FROM usuarios WHERE id = ?', [$id]);
                if (!$obj || ($obj['rol'] === 'admin' && !$admin)) throw new RuntimeException('No puedes editar esta cuenta.');
                $rango = in_array($P('rango'), rangos(), true) ? $P('rango') : $obj['rango'];
                $rol = $admin && in_array($P('rol'), ['miembro', 'mando', 'admin'], true) ? $P('rol') : $obj['rol'];
                if ($obj['id'] == $yo['id'] && $rol !== $obj['rol']) $rol = $obj['rol']; // nadie se quita su propio rol
                $estado = in_array($P('estado'), ['activa', 'suspendida'], true) ? $P('estado') : $obj['estado'];
                q('UPDATE usuarios SET rango = ?, placa = ?, rol = ?, estado = ? WHERE id = ?', [$rango, mb_substr($P('placa'), 0, 20) ?: null, $rol, $estado, $id]);
                if ($admin && isset($_POST['discord_id']) && $P('discord_id') !== (string)$obj['discord_id']) {
                    $nd = $P('discord_id');
                    if ($nd !== '' && !preg_match('/^\d{15,25}$/', $nd)) throw new RuntimeException('El ID de Discord son 17-20 cifras (en Discord: clic derecho en el usuario › Copiar ID).');
                    if ($nd !== '' && ($otra = fila('SELECT personaje FROM usuarios WHERE discord_id = ? AND id <> ?', [$nd, $id]))) throw new RuntimeException("Ese ID de Discord ya está vinculado a «{$otra['personaje']}».");
                    q('UPDATE usuarios SET discord_id = ? WHERE id = ?', [$nd !== '' ? $nd : null, $id]);
                    actividad($nd !== '' ? 'Cuenta vinculada a Discord' : 'Cuenta desvinculada de Discord', $obj['personaje'] . ($nd !== '' ? " ↔ $nd" : ''));
                }
                if ($admin && preg_match('/^\d{4}$/', $P('pin'))) q('UPDATE usuarios SET pin_hash = ?, pin_fallos = 0, pin_bloqueo = NULL WHERE id = ?', [password_hash($P('pin'), PASSWORD_DEFAULT), $id]);
                $cambios = [];
                foreach (['rango' => $rango, 'rol' => $rol, 'estado' => $estado] as $k => $v) if ($obj[$k] !== $v) $cambios[$k] = [$obj[$k], $v];
                $detalle = $obj['personaje'] . ($cambios ? ': ' . implode(', ', array_map(fn($k, $c) => "$k {$c[0]} → {$c[1]}", array_keys($cambios), $cambios)) : '') . (preg_match('/^\d{4}$/', $P('pin')) ? ' (PIN reseteado)' : '');
                if (isset($cambios['rango']) || isset($cambios['estado'])) discord_encolar('sync_miembro', ['usuario_id' => $id, 'cambios' => $cambios, 'por' => $yo['personaje']]);
                flash('Miembro actualizado.' . ((isset($cambios['rango']) || isset($cambios['estado'])) && $obj['discord_id'] ? ' Discord se actualizará en unos segundos.' : '')); break;
            case 'borrar_miembro':
                if ($id == $yo['id']) throw new RuntimeException('No puedes borrar tu propia cuenta.');
                $detalle = $nombreDe('SELECT personaje FROM usuarios WHERE id = ?');
                $tirar('Miembro', $detalle, ['usuarios' => ['SELECT * FROM usuarios WHERE id = ?', [$id]], 'dominados' => ['SELECT * FROM dominados WHERE usuario_id = ?', [$id]],
                    'repaso' => ['SELECT * FROM repaso WHERE usuario_id = ?', [$id]], 'intentos' => ['SELECT * FROM intentos WHERE usuario_id = ?', [$id]], 'fallos' => ['SELECT * FROM fallos WHERE usuario_id = ?', [$id]]]);
                foreach (['dominados', 'repaso', 'intentos', 'fallos'] as $t) q("DELETE FROM $t WHERE usuario_id = ?", [$id]);
                q('DELETE FROM usuarios WHERE id = ?', [$id]); flash('Cuenta borrada (está en la papelera).'); break;
            // Exámenes
            case 'examen':
                $grupos = array_values(array_filter((array)($_POST['grupos'] ?? []), 'is_string'));
                $dest = ($_POST['para'] ?? 'todos') === 'todos' ? 'todos' : json_encode(array_map('intval', (array)($_POST['miembros'] ?? [])));
                if ($dest !== 'todos' && $dest === '[]') throw new RuntimeException('Elige al menos un miembro o marca «Todos».');
                $d = [$P('titulo') ?: 'Examen', $P('descripcion'), json_encode($grupos, JSON_UNESCAPED_UNICODE), max(0, min(100, (int)$P('num_preguntas', '20'))),
                      max(1, min(EXAMEN_MAX_MINUTOS, (int)$P('minutos', '40'))), max(0, min(100, (int)$P('nota_minima', '70'))), $dest,
                      isset($_POST['barajar']) ? 1 : 0, isset($_POST['mostrar_resultado']) ? 1 : 0,
                      max(1, min(20, (int)$P('intentos_max', '1'))), ($fl = $P('fecha_limite')) !== '' && strtotime($fl) ? date('Y-m-d H:i:s', strtotime($fl)) : null];
                if ($id) q('UPDATE examenes SET titulo=?, descripcion=?, grupos=?, num_preguntas=?, minutos=?, nota_minima=?, destinatarios=?, barajar=?, mostrar_resultado=?, intentos_max=?, fecha_limite=? WHERE id=?', [...$d, $id]);
                else q('INSERT INTO examenes (titulo, descripcion, grupos, num_preguntas, minutos, nota_minima, destinatarios, barajar, mostrar_resultado, intentos_max, fecha_limite, activo, creado) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?)', [...$d, ahora()]);
                $detalle = $d[0];
                flash($id ? 'Examen guardado.' : 'Examen creado. Ahora puedes añadirle preguntas propias.'); break;
            case 'activar_examen': q('UPDATE examenes SET activo = 1 - activo WHERE id = ?', [$id]); flash('Examen actualizado.'); break;
            case 'borrar_examen':
                if (valor("SELECT COUNT(*) FROM examen_intentos WHERE examen_id = ? AND estado = 'en_curso'", [$id])) throw new RuntimeException('Hay alguien haciendo este examen ahora mismo.');
                $detalle = $nombreDe('SELECT titulo FROM examenes WHERE id = ?');
                $tirar('Examen', $detalle, ['examenes' => ['SELECT * FROM examenes WHERE id = ?', [$id]], 'examen_preguntas' => ['SELECT * FROM examen_preguntas WHERE examen_id = ?', [$id]],
                    'examen_intentos' => ['SELECT * FROM examen_intentos WHERE examen_id = ?', [$id]]]);
                q('DELETE FROM examen_intentos WHERE examen_id = ?', [$id]); q('DELETE FROM examen_preguntas WHERE examen_id = ?', [$id]); q('DELETE FROM examenes WHERE id = ?', [$id]); flash('Examen borrado (está en la papelera, con sus preguntas e intentos).'); break;
            // Preguntas propias de un examen (los intentos ya empezados guardan su copia y no cambian)
            case 'pregunta_examen':
                $exid = (int)$P('examen_id');
                if (!valor('SELECT COUNT(*) FROM examenes WHERE id = ?', [$exid])) throw new RuntimeException('Ese examen no existe.');
                $tipo = isset(EXAMEN_TIPOS[$P('tipo')]) ? $P('tipo') : 'test';
                if ($P('enunciado') === '') throw new RuntimeException('Escribe el enunciado de la pregunta.');
                $opc = []; $cor = 0;
                if ($tipo === 'test') {
                    $marcada = false;
                    foreach (preg_split('/\R/u', (string)($_POST['opciones_test'] ?? '')) as $l) {
                        $l = trim($l); if ($l === '') continue;
                        if (str_starts_with($l, '*')) { $cor = count($opc); $marcada = true; $l = trim(substr($l, 1)); }
                        if ($l !== '') $opc[] = $l;
                    }
                    if (count($opc) < 2) throw new RuntimeException('Una pregunta tipo test necesita al menos dos opciones.');
                    if (!$marcada) throw new RuntimeException('Marca la opción correcta poniendo un * delante.');
                } elseif ($tipo === 'vf') $cor = $P('correcta_vf') === '1' ? 1 : 0;
                elseif ($tipo === 'corta') $opc = array_values(array_filter(array_map('trim', explode('|', $P('aceptadas'))), 'strlen'));
                $pts = max(0.25, min(100, round((float)str_replace(',', '.', $P('puntos', '1')) * 4) / 4));
                $orden = $P('orden') === '' ? (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM examen_preguntas WHERE examen_id = ?', [$exid]) : (int)$P('orden');
                $d = [$tipo, $P('enunciado'), $P('contexto'), json_encode($opc, JSON_UNESCAPED_UNICODE), $cor, $P('criterios'), $pts, $orden];
                if ($id) q('UPDATE examen_preguntas SET tipo=?, enunciado=?, contexto=?, opciones=?, correcta=?, criterios=?, puntos=?, orden=? WHERE id=? AND examen_id=?', [...$d, $id, $exid]);
                else q('INSERT INTO examen_preguntas (tipo, enunciado, contexto, opciones, correcta, criterios, puntos, orden, examen_id) VALUES (?,?,?,?,?,?,?,?,?)', [...$d, $exid]);
                flash('Pregunta guardada.'); break;
            case 'borrar_pregunta_examen':
                $detalle = mb_substr($nombreDe('SELECT enunciado FROM examen_preguntas WHERE id = ?'), 0, 120);
                $tirar('Pregunta de examen', $detalle, ['examen_preguntas' => ['SELECT * FROM examen_preguntas WHERE id = ?', [$id]]]);
                q('DELETE FROM examen_preguntas WHERE id = ?', [$id]); flash('Pregunta borrada.'); break;
            // Corrección manual: puntos por pregunta, nota final y comentario para el miembro
            case 'corregir_intento':
                $it = fila("SELECT * FROM examen_intentos WHERE id = ? AND estado <> 'en_curso'", [$id]);
                if (!$it) throw new RuntimeException('Ese intento no existe o sigue en curso.');
                $pregs = json_decode($it['preguntas'] ?: '[]', true) ?: [];
                $corr = [];
                foreach ((array)($_POST['pts'] ?? []) as $k => $v) {
                    $v = trim(str_replace(',', '.', (string)$v));
                    if ($v === '' || !is_numeric($v) || !isset($pregs[(int)$k])) continue;
                    $corr[(int)$k] = max(0, min((float)($pregs[(int)$k]['puntos'] ?? 1), round((float)$v * 4) / 4));
                }
                $nm = $P('nota_manual'); $nm = $nm === '' ? null : max(0, min(100, (int)$nm));
                $c = examen_puntuar($pregs, json_decode($it['respuestas'] ?: '{}', true) ?: [], $corr);
                examen_log($it, 'Corregido por ' . $yo['personaje']);
                q('UPDATE examen_intentos SET correccion = ?, nota_manual = ?, comentario = ?, aciertos = ?, puntos = ?, puntos_max = ?, pendientes = ?, eventos = ? WHERE id = ?',
                  [json_encode((object)$corr), $nm, mb_substr($P('comentario'), 0, 2000), $c['aciertos'], $c['puntos'], $c['max'], $c['pendientes'], $it['eventos'], $id]);
                $detalle = 'Intento #' . $id;
                if (!$c['pendientes'] || $nm !== null) examen_avisar(fila('SELECT * FROM examen_intentos WHERE id = ?', [$id]), false);
                flash($c['pendientes'] && $nm === null ? "Corrección guardada. Quedan {$c['pendientes']} preguntas por puntuar." : 'Corrección guardada. El miembro ya puede ver su nota' . ' (se le avisa por Discord).'); break;
            // Corrección en bloque: la misma pregunta en todos los intentos de un examen
            case 'corregir_bloque':
                $n = 0;
                foreach ((array)($_POST['bloque'] ?? []) as $iid => $porPreg) {
                    $it = fila("SELECT * FROM examen_intentos WHERE id = ? AND examen_id = ? AND estado <> 'en_curso'", [(int)$iid, $id]);
                    if (!$it) continue;
                    $pregs = json_decode($it['preguntas'] ?: '[]', true) ?: [];
                    $corr = json_decode($it['correccion'] ?: '{}', true) ?: [];
                    $cambio = false;
                    foreach ((array)$porPreg as $k => $v) {
                        $v = trim(str_replace(',', '.', (string)$v));
                        if ($v === '' || !is_numeric($v) || !isset($pregs[(int)$k])) continue;
                        $corr[(int)$k] = max(0, min((float)($pregs[(int)$k]['puntos'] ?? 1), round((float)$v * 4) / 4)); $cambio = true;
                    }
                    if (!$cambio) continue;
                    $antes = examen_pendiente($it);
                    $c = examen_puntuar($pregs, json_decode($it['respuestas'] ?: '{}', true) ?: [], $corr);
                    examen_log($it, 'Corregido en bloque por ' . $yo['personaje']);
                    q('UPDATE examen_intentos SET correccion = ?, aciertos = ?, puntos = ?, puntos_max = ?, pendientes = ?, eventos = ? WHERE id = ?',
                      [json_encode((object)$corr), $c['aciertos'], $c['puntos'], $c['max'], $c['pendientes'], $it['eventos'], $it['id']]);
                    $nuevo = fila('SELECT * FROM examen_intentos WHERE id = ?', [$it['id']]);
                    if ($antes && !examen_pendiente($nuevo)) examen_avisar($nuevo, false);
                    $n++;
                }
                $detalle = $nombreDe('SELECT titulo FROM examenes WHERE id = ?') . " ($n intentos)";
                flash("Corrección guardada en $n intento(s)."); break;
            case 'repetir_intento':
                $detalle = 'Intento #' . $id;
                $tirar('Intento de examen', 'Intento #' . $id, ['examen_intentos' => ["SELECT * FROM examen_intentos WHERE id = ? AND estado <> 'en_curso'", [$id]]]);
                q("DELETE FROM examen_intentos WHERE id = ? AND estado <> 'en_curso'", [$id]); flash('Intento borrado: el miembro puede volver a hacer el examen.'); break;
            case 'cerrar_intento':
                $it = fila("SELECT * FROM examen_intentos WHERE id = ? AND estado = 'en_curso'", [$id]);
                if ($it) { examen_log($it, 'Cerrado por un mando'); examen_cerrar($it, 'entregado'); }
                flash('Examen cerrado y corregido.'); break;
            // Denuncias
            case 'denuncia':
                q('UPDATE denuncias SET estado = ?, nota_interna = ? WHERE id = ?', [in_array($P('estado'), ['nueva', 'en revisión', 'resuelta', 'archivada'], true) ? $P('estado') : 'nueva', $P('nota_interna'), $id]);
                $detalle = "Denuncia #$id → " . $P('estado');
                flash('Denuncia actualizada.'); break;
            // Temario
            case 'normativa':
                if ($id) q('UPDATE normativas SET titulo = ?, ambito = ?, orden = ? WHERE id = ?', [$P('titulo'), $P('ambito') === 'OOC' ? 'OOC' : 'IC', (int)$P('orden'), $id]);
                else q('INSERT INTO normativas (titulo, ambito, orden) VALUES (?,?,?)', [$P('titulo') ?: 'Nueva normativa', $P('ambito') === 'OOC' ? 'OOC' : 'IC', (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM normativas')]);
                flash('Normativa guardada.'); break;
            case 'borrar_normativa':
                $tirar('Normativa', $nombreDe('SELECT titulo FROM normativas WHERE id = ?'), ['normativas' => ['SELECT * FROM normativas WHERE id = ?', [$id]],
                    'apartados' => ['SELECT * FROM apartados WHERE normativa_id = ?', [$id]],
                    'dominados' => ['SELECT * FROM dominados WHERE apartado_id IN (SELECT id FROM apartados WHERE normativa_id = ?)', [$id]]]);
                q('DELETE FROM dominados WHERE apartado_id IN (SELECT id FROM apartados WHERE normativa_id = ?)', [$id]);
                $detalle = $nombreDe('SELECT titulo FROM normativas WHERE id = ?');
                // (dominados ya se ha guardado arriba)
                q('DELETE FROM apartados WHERE normativa_id = ?', [$id]); q('DELETE FROM normativas WHERE id = ?', [$id]); flash('Normativa borrada (está en la papelera).'); break;
            case 'apartado':
                $d = [(int)$P('normativa_id'), $P('numero') ?: null, $P('titulo') ?: 'Sin título', $_POST['contenido'] ?? '', max(1, min(3, (int)$P('nivel', '1'))), (int)$P('orden')];
                if ($id) q('UPDATE apartados SET normativa_id=?, numero=?, titulo=?, contenido=?, nivel=?, orden=? WHERE id=?', [...$d, $id]);
                else { $d[5] = (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM apartados WHERE normativa_id = ?', [$d[0]]); q('INSERT INTO apartados (normativa_id, numero, titulo, contenido, nivel, orden) VALUES (?,?,?,?,?,?)', $d); }
                flash('Apartado guardado.'); break;
            case 'borrar_apartado': $detalle = $nombreDe("SELECT titulo FROM apartados WHERE id = ?"); $tirar('Apartado', $detalle, ['apartados' => ['SELECT * FROM apartados WHERE id = ?', [$id]], 'dominados' => ['SELECT * FROM dominados WHERE apartado_id = ?', [$id]]]); q('DELETE FROM dominados WHERE apartado_id = ?', [$id]); q('DELETE FROM apartados WHERE id = ?', [$id]); flash('Apartado borrado.'); break;
            case 'importar_temario':
                [$nn, $na] = importar_temario($_POST['texto'] ?? ''); flash("Importadas $nn normativas con $na apartados."); break;
            // Código Penal
            case 'articulo':
                $d = [$P('capitulo') ?: 'Sin capítulo', $P('codigo'), $P('titulo'), $P('descripcion'), (int)$P('multa'), (int)$P('meses'), $P('gravedad') ?: 'Leve', (int)$P('orden')];
                if ($id) q('UPDATE articulos SET capitulo=?, codigo=?, titulo=?, descripcion=?, multa=?, meses=?, gravedad=?, orden=? WHERE id=?', [...$d, $id]);
                else { $d[7] = (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM articulos'); q('INSERT INTO articulos (capitulo, codigo, titulo, descripcion, multa, meses, gravedad, orden) VALUES (?,?,?,?,?,?,?,?)', $d); }
                flash('Artículo guardado.'); break;
            case 'borrar_articulo': $detalle = $nombreDe("SELECT titulo FROM articulos WHERE id = ?"); $tirar('Artículo del CP', $detalle, ['articulos' => ['SELECT * FROM articulos WHERE id = ?', [$id]]]); q('DELETE FROM articulos WHERE id = ?', [$id]); flash('Artículo borrado.'); break;
            case 'importar_cp':
                [$n, $err] = importar_codigo_penal($_POST['texto'] ?? '', !empty($_POST['reemplazar']));
                flash("Importados $n artículos." . ($err ? ' Avisos: ' . implode(' · ', array_slice($err, 0, 5)) : ''), $n ? 'ok' : 'error'); break;
            // Checklists
            case 'checklist':
                $pasos = json_encode(array_values(array_filter(array_map('trim', preg_split('/\R/u', $_POST['pasos'] ?? '')))), JSON_UNESCAPED_UNICODE);
                $d = [$P('categoria') ?: 'Servicio', $P('codigo') ?: null, $P('titulo') ?: 'Sin título', $pasos, (int)$P('orden')];
                if ($id) q('UPDATE checklists SET categoria=?, codigo=?, titulo=?, pasos=?, orden=? WHERE id=?', [...$d, $id]);
                else { $d[4] = (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM checklists'); q('INSERT INTO checklists (categoria, codigo, titulo, pasos, orden) VALUES (?,?,?,?,?)', $d); }
                flash('Checklist guardado.'); break;
            case 'borrar_checklist': $detalle = $nombreDe("SELECT titulo FROM checklists WHERE id = ?"); $tirar('Checklist', $detalle, ['checklists' => ['SELECT * FROM checklists WHERE id = ?', [$id]]]); q('DELETE FROM checklists WHERE id = ?', [$id]); flash('Checklist borrado.'); break;
            // Códigos
            case 'codigo':
                $d = [$P('grupo') ?: 'General', $P('codigo'), $P('significado'), (int)$P('orden')];
                if ($id) q('UPDATE codigos SET grupo=?, codigo=?, significado=?, orden=? WHERE id=?', [...$d, $id]);
                else { $d[3] = (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM codigos'); q('INSERT INTO codigos (grupo, codigo, significado, orden) VALUES (?,?,?,?)', $d); }
                flash('Código guardado.'); break;
            case 'borrar_codigo': q('DELETE FROM codigos WHERE id = ?', [$id]); flash('Código borrado.'); break;
            // Plantillas
            case 'plantilla':
                $d = [$P('grupo') ?: 'General', $P('titulo') ?: 'Sin título', $P('descripcion'), $_POST['cuerpo'] ?? '', (int)$P('orden')];
                if ($id) q('UPDATE plantillas SET grupo=?, titulo=?, descripcion=?, cuerpo=?, orden=? WHERE id=?', [...$d, $id]);
                else { $d[4] = (int)valor('SELECT COALESCE(MAX(orden),0)+1 FROM plantillas'); q('INSERT INTO plantillas (grupo, titulo, descripcion, cuerpo, orden) VALUES (?,?,?,?,?)', $d); }
                flash('Plantilla guardada.'); break;
            case 'borrar_plantilla': $detalle = $nombreDe("SELECT titulo FROM plantillas WHERE id = ?"); $tirar('Plantilla', $detalle, ['plantillas' => ['SELECT * FROM plantillas WHERE id = ?', [$id]]]); q('DELETE FROM plantillas WHERE id = ?', [$id]); flash('Plantilla borrada.'); break;
            // Notas
            case 'nota':
                if ($id) q('UPDATE notas SET titulo = ?, contenido = ? WHERE id = ?', [$P('titulo'), $_POST['contenido'] ?? '', $id]);
                else q('INSERT INTO notas (titulo, contenido, creada) VALUES (?,?,?)', [$P('titulo') ?: 'Nota', $_POST['contenido'] ?? '', ahora()]);
                flash('Nota guardada.'); break;
            case 'borrar_nota': $detalle = $nombreDe("SELECT titulo FROM notas WHERE id = ?"); $tirar('Nota', $detalle, ['notas' => ['SELECT * FROM notas WHERE id = ?', [$id]]]); q('DELETE FROM notas WHERE id = ?', [$id]); flash('Nota borrada.'); break;
            // Ajustes
            case 'rangos':
                $lista = [];
                foreach (preg_split('/\R/u', (string)($_POST['rangos'] ?? '')) as $l) { $l = mb_substr(trim($l), 0, 80); if ($l !== '' && !in_array($l, $lista, true)) $lista[] = $l; }
                if (!$lista) throw new RuntimeException('Tiene que haber al menos un rango.');
                guardar_ajuste('rangos', json_encode($lista, JSON_UNESCAPED_UNICODE));
                $sueltos = array_column(array_filter(filas('SELECT personaje, rango FROM usuarios'), fn($m) => !in_array($m['rango'], $lista, true)), 'personaje');
                flash('Rangos guardados.' . ($sueltos ? ' Ojo: estos miembros tienen un rango que ya no está en la lista y conviene cambiárselo: ' . implode(', ', $sueltos) . '.' : '')); break;
            case 'nuevo_bot_token':
                $tk = bin2hex(random_bytes(24));
                guardar_ajuste('bot_token', $tk);
                $_SESSION['bot_token_nuevo'] = $tk;
                flash('Clave nueva generada. La anterior ya no funciona: copia esta en el bot.'); break;
            case 'codigo_mando_nuevo':
                if (!$admin) throw new RuntimeException('Solo administración.');
                guardar_ajuste('codigo_mando', generar_codigo_mando());
                $detalle = 'Código de mando regenerado';
                flash('Código de mando nuevo generado. El anterior ya no sirve.'); break;
            case 'codigo_mando_quitar':
                if (!$admin) throw new RuntimeException('Solo administración.');
                guardar_ajuste('codigo_mando', ''); $detalle = 'Código de mando desactivado (vuelve al de config, si hay)';
                flash('Código de mando generado borrado.'); break;
            case 'calc_modificadores':
                $lista = [];
                foreach ((array)($_POST['mods'] ?? []) as $mo) {
                    if (!is_array($mo) || !empty($mo['borrar'])) continue;
                    $nom = mb_substr(trim((string)($mo['nombre'] ?? '')), 0, 80);
                    if ($nom === '') continue;
                    $lista[] = ['nombre' => $nom, 'pct' => max(-100, min(500, round((float)str_replace(',', '.', (string)($mo['pct'] ?? 0)), 2))),
                                'aplica' => in_array($mo['aplica'] ?? '', ['ambos', 'prision', 'multa'], true) ? $mo['aplica'] : 'ambos'];
                }
                guardar_ajuste('calc_modificadores', json_encode($lista, JSON_UNESCAPED_UNICODE));
                $detalle = implode(', ', array_map(fn($x) => "{$x['nombre']} {$x['pct']}%", $lista)) ?: 'sin modificadores';
                flash('Modificadores de la calculadora guardados.'); break;
            case 'permisos_juzgado':
                $marcados = (array)($_POST['perm'] ?? []);
                $partes = [];
                foreach (FUNCIONES_JUZGADO as $fn => [$nombre]) {
                    $lista = array_values(array_intersect(rangos(), array_map('strval', (array)($marcados[$fn] ?? []))));
                    guardar_ajuste("permiso_$fn", json_encode($lista, JSON_UNESCAPED_UNICODE));
                    $partes[] = "$nombre: " . (implode(', ', $lista) ?: 'solo mandos');
                }
                $detalle = implode(' · ', $partes);
                flash('Permisos del juzgado guardados.'); break;
            case 'ajustes_web':
                $url = rtrim($P('url_publica'), '/');
                if ($url !== '' && !preg_match('#^https?://[^\s]+$#', $url)) throw new RuntimeException('La URL pública tiene que empezar por http:// o https://');
                guardar_ajuste('url_publica', $url);
                guardar_ajuste('nombre_portal', mb_substr($P('nombre_portal'), 0, 30));
                guardar_ajuste('discord_client_id', preg_replace('/\D/', '', $P('discord_client_id')));
                if ($P('discord_client_secret') !== '') guardar_ajuste('discord_client_secret', $P('discord_client_secret'));
                if (isset($_POST['quitar_secret'])) guardar_ajuste('discord_client_secret', '');
                guardar_ajuste('registro_manual', isset($_POST['registro_manual']) ? '1' : '0');
                guardar_ajuste('papelera_dias', (string)max(0, min(3650, (int)$P('papelera_dias', '0'))));
                foreach (['aviso_denuncias', 'aviso_examenes', 'aviso_cuentas', 'md_resultados'] as $k) guardar_ajuste($k, isset($_POST[$k]) ? '1' : '0');
                $detalle = 'Ajustes generales';
                flash('Ajustes guardados.'); break;
            // Copias de seguridad
            case 'copia_crear': $detalle = copia_crear('manual'); flash("Copia creada: $detalle"); break;
            case 'copia_subir': $detalle = copia_subir($_FILES['archivo'] ?? []); flash("Copia subida: $detalle. Ya puedes restaurarla desde la lista."); break;
            case 'copia_restaurar':
                $detalle = $P('copia');
                if ($P('confirmar') !== 'RESTAURAR') throw new RuntimeException('Escribe RESTAURAR para confirmar.');
                if ($e = copia_restaurar($detalle, $P('con_ajustes') === '1')) throw new RuntimeException($e);
                flash('Copia restaurada. Antes se ha guardado otra copia del estado anterior por si quieres volver.'); break;
            // Papelera
            case 'papelera_restaurar':
                $detalle = (string)valor('SELECT etiqueta FROM papelera WHERE id = ?', [$id]);
                if ($e = papelera_restaurar($id)) throw new RuntimeException($e);
                flash("Restaurado: $detalle"); break;
            // Oposiciones
            case 'oposicion':
                $op = fila('SELECT * FROM oposiciones WHERE id = ?', [$id]);
                if (!$op) throw new RuntimeException('Esa oposición no existe.');
                $estado = isset(OPOSICION_ESTADOS[$P('estado')]) ? $P('estado') : $op['estado'];
                q('UPDATE oposiciones SET estado = ?, nota_interna = ?, actualizada = ? WHERE id = ?', [$estado, $P('nota_interna'), ahora(), $id]);
                if ($estado !== $op['estado']) discord_encolar('oposicion', ['id' => $id, 'por' => $yo['personaje'], 'mensaje' => $P('mensaje')]);
                $detalle = "{$op['nombre_ic']}: {$op['estado']} → $estado";
                flash('Oposición actualizada.' . ($estado !== $op['estado'] ? ' Se le avisa por Discord.' : '')); break;
            case 'oposicion_examen':
                $op = fila('SELECT * FROM oposiciones WHERE id = ?', [$id]);
                $ex = fila('SELECT * FROM examenes WHERE id = ?', [(int)$P('examen_id')]);
                if (!$op || !$ex) throw new RuntimeException('Elige un examen.');
                [$uidOp, $pin] = oposicion_cuenta($op);
                $dest = $ex['destinatarios'] ?: 'todos';
                if ($dest !== 'todos') { $ids = array_map('intval', json_decode($dest, true) ?: []); if (!in_array($uidOp, $ids, true)) { $ids[] = $uidOp; q('UPDATE examenes SET destinatarios = ? WHERE id = ?', [json_encode($ids), $ex['id']]); } }
                q("UPDATE oposiciones SET estado = 'examen', examen_id = ?, usuario_id = ?, actualizada = ? WHERE id = ?", [$ex['id'], $uidOp, ahora(), $id]);
                if (!(int)$ex['activo']) q('UPDATE examenes SET activo = 1 WHERE id = ?', [$ex['id']]);
                discord_encolar('oposicion', ['id' => $id, 'por' => $yo['personaje'], 'pin' => $pin, 'mensaje' => $P('mensaje')]);
                $detalle = "{$op['nombre_ic']}: examen «{$ex['titulo']}»";
                flash("Examen asignado a {$op['nombre_ic']}. Le llegan por Discord las instrucciones" . ($pin ? ' y su acceso al panel.' : '.')); break;
            case 'oposicion_contratar':
                $op = fila('SELECT * FROM oposiciones WHERE id = ?', [$id]);
                $deps = departamentos_discord();
                $dep = $P('departamento'); $cargo = $P('cargo');
                if (!$op) throw new RuntimeException('Esa oposición no existe.');
                if (!isset($deps[$dep]) || !in_array($cargo, $deps[$dep]['cargos'], true)) throw new RuntimeException('Elige un departamento y un cargo válidos.');
                discord_encolar('contratar', ['oposicion_id' => $id, 'discord_id' => $op['discord_id'], 'departamento' => $dep, 'cargo' => $cargo,
                    'nombre_ic' => $op['nombre_ic'], 'por' => $yo['personaje'], 'por_discord_id' => $yo['discord_id']]);
                q("UPDATE oposiciones SET estado = 'contratando', actualizada = ? WHERE id = ?", [ahora(), $id]);
                $detalle = "{$op['nombre_ic']} → {$deps[$dep]['nombre']} · $cargo";
                flash("Contratación enviada al bot: {$op['nombre_ic']} como $cargo. En unos segundos tendrá sus roles y su acceso."); break;
            case 'borrar_oposicion':
                $op = fila('SELECT * FROM oposiciones WHERE id = ?', [$id]);
                if (!$op) throw new RuntimeException('Esa candidatura ya no existe.');
                if ($op['estado'] === 'contratando') throw new RuntimeException('Se está contratando ahora mismo: espera unos segundos.');
                $detalle = "#{$op['id']} {$op['nombre_ic']} (@{$op['discord_nombre']})";
                $tirar('Candidatura', $detalle, ['oposiciones' => ['SELECT * FROM oposiciones WHERE id = ?', [$id]]]);
                q('DELETE FROM oposiciones WHERE id = ?', [$id]);
                flash('Candidatura borrada' . ($admin ? ' (está en la Papelera).' : '.') . ' Su cuenta del panel, si tenía, no se toca.'); break;
            // Tickets: tipos y opciones (el bot los lee de aquí)
            case 'ticket_tipos':
                $lista = []; $vistas = [];
                foreach ((array)($_POST['tipos'] ?? []) as $t) {
                    if (!is_array($t) || !empty($t['borrar'])) continue;
                    $nombre = mb_substr(trim((string)($t['nombre'] ?? '')), 0, 80);
                    if ($nombre === '') continue;
                    $clave = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($t['clave'] ?? ''))) ?: substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre) ?: 'tipo')), 0, 30);
                    while (isset($vistas[$clave])) $clave .= '_2';
                    $vistas[$clave] = 1;
                    $lista[] = ['clave' => $clave, 'nombre' => $nombre, 'emoji' => mb_substr(trim((string)($t['emoji'] ?? '')), 0, 8) ?: '🎫',
                                'descripcion' => mb_substr(trim((string)($t['descripcion'] ?? '')), 0, 100), 'roles' => array_values(array_filter((array)($t['roles'] ?? []), 'is_string'))];
                }
                if (!$lista) throw new RuntimeException('Tiene que haber al menos un tipo de ticket.');
                if (count($lista) > 25) throw new RuntimeException('Discord admite como mucho 25 tipos.');
                guardar_ajuste('ticket_tipos', json_encode($lista, JSON_UNESCAPED_UNICODE));
                guardar_ajuste('ticket_max_abiertos', (string)max(1, min(10, (int)$P('max_abiertos', '2'))));
                guardar_ajuste('ticket_bienvenida', mb_substr($P('bienvenida'), 0, 1500));
                $detalle = count($lista) . ' tipos';
                flash('Tickets guardados. El menú de Discord se actualiza solo en unos segundos.'); break;
            // Sanciones (las mismas que /sancionar en Discord)
            case 'sancion':
                $m = fila('SELECT * FROM usuarios WHERE id = ?', [(int)$P('usuario_id')]);
                if (!$m) throw new RuntimeException('Elige a un miembro.');
                if ($m['rol'] === 'admin' && !$admin) throw new RuntimeException('No puedes sancionar a la administración.');
                $tipo = isset(SANCION_TIPOS[$P('tipo')]) ? $P('tipo') : null;
                if (!$tipo || mb_strlen($P('motivo')) < 5) throw new RuntimeException('Elige el tipo y escribe el motivo.');
                $sid = sancion_crear($m, $tipo, $P('motivo'), (int)$P('dias'), $yo['personaje'] . ' (web)');
                $detalle = "{$m['personaje']}: " . SANCION_TIPOS[$tipo] . ' · ' . $P('motivo');
                flash('Sanción registrada (#' . $sid . '). Queda en el log de Discord y se le avisa por MD.'); break;
            case 'sancion_revocar':
                $sn = fila("SELECT * FROM sanciones WHERE id = ? AND estado = 'activa'", [$id]);
                if (!$sn) throw new RuntimeException('Esa sanción ya no está activa.');
                sancion_finalizar($sn, 'revocada', $yo['personaje']);
                $detalle = "Sanción #$id de {$sn['nombre']}";
                flash('Sanción revocada.'); break;
        }
        if ($a !== '') actividad(ACCIONES_MANDO[$a] ?? $a, $detalle);
    } catch (Throwable $ex) {
        if (db()->inTransaction()) db()->rollBack();
        flash('Error: ' . $ex->getMessage(), 'error');
    }
    header('Location: ' . url('manual/mando?t=' . $tab) . (($ancla = $P('ancla')) ? '#' . rawurlencode($ancla) : '')); exit;
}

/* ---------------- Vista ---------------- */
manual_inicio('Panel de mando', 'mando');
$f = flash();
$borrar = fn($accion, $id, $txt = 'Borrar') => '<form method="post" style="display:inline" onsubmit="return confirm(\'¿Borrar? ' . ($admin ? 'Podrás recuperarlo desde la Papelera.' : 'La administración puede recuperarlo desde la Papelera.') . '\')">' . csrf_campo() . '<input type="hidden" name="accion" value="' . $accion . '"><input type="hidden" name="id" value="' . (int)$id . '"><button class="btn btn-sm" style="color:var(--bad)">' . $txt . '</button></form>';
$campo = fn($label, $name, $val = '', $extra = '') => '<div class="campo"><label>' . e($label) . '</label><input name="' . $name . '" value="' . e((string)$val) . '" ' . $extra . '></div>';
$area = fn($label, $name, $val = '', $ayuda = '') => '<div class="campo editor"><label>' . e($label) . '</label><textarea name="' . $name . '">' . e((string)$val) . '</textarea>' . ($ayuda ? '<span class="ayuda">' . $ayuda . '</span>' : '') . '</div>';
$ini = fn($accion, $id = 0) => '<form method="post">' . csrf_campo() . '<input type="hidden" name="accion" value="' . $accion . '"><input type="hidden" name="id" value="' . (int)$id . '">';
$guardar = '<button class="btn btn-sm btn-acento btn-titulo">Guardar</button>';
$ayudaFormato = 'Formato: línea en blanco = párrafo nuevo · «- » al inicio = lista · **negrita** · «> » al inicio = aviso destacado.';
?>
<?php
  // Contadores de cosas pendientes de cada pestaña
  $pend = [
      'miembros' => (int)valor("SELECT COUNT(*) FROM usuarios WHERE estado='pendiente'"),
      'oposiciones' => (int)valor("SELECT COUNT(*) FROM oposiciones WHERE estado IN ('pendiente','examen_hecho','apto')"),
      'examenes' => (int)valor("SELECT COUNT(*) FROM examen_intentos WHERE estado NOT IN ('en_curso','expulsado') AND pendientes > 0 AND nota_manual IS NULL"),
      'tickets' => (int)valor("SELECT COUNT(*) FROM tickets WHERE estado='abierto'"),
      'denuncias' => $admin ? (int)valor("SELECT COUNT(*) FROM denuncias WHERE estado='nueva'") : 0,
      'sanciones' => (int)valor("SELECT COUNT(*) FROM sanciones WHERE estado='activa'"),
  ];
  $resumen = [
      ['miembros', 'Cuentas por aprobar', 'grupo', (int)valor("SELECT COUNT(*) FROM usuarios WHERE estado='activa'") . ' miembros activos'],
      ['oposiciones', 'Candidaturas por mover', 'birrete', (int)valor("SELECT COUNT(*) FROM oposiciones WHERE estado NOT IN ('contratado','rechazada','no_apto')") . ' abiertas'],
      ['examenes', 'Exámenes por corregir', 'examen', (int)valor("SELECT COUNT(*) FROM examenes WHERE activo = 1") . ' exámenes abiertos'],
      ['tickets', 'Tickets abiertos', 'ticket', (int)valor("SELECT COUNT(*) FROM tickets WHERE estado='cerrado' AND cerrado >= ?", [date('Y-m-d', strtotime('-7 days'))]) . ' cerrados esta semana'],
  ];
  if ($admin) $resumen[] = ['denuncias', 'Denuncias nuevas', 'denuncia', (int)valor('SELECT COUNT(*) FROM denuncias') . ' en total'];
  else $resumen[] = ['sanciones', 'Sanciones activas', 'alerta', (int)valor('SELECT COUNT(*) FROM sanciones') . ' registradas'];
  $visto = ajuste('bot_visto'); $botOn = $visto && strtotime($visto) > time() - 60;
?>
<div class="mando-cab">
  <div>
    <span class="kicker">Dirección · <?= e(cfg('siglas')) ?></span>
    <h1 class="h-lg titulo-pag">Panel de mando</h1>
    <p class="intro" style="margin-bottom:0"><?= $admin ? 'Personal, atención al ciudadano, normativa y sistema, todo desde aquí.' : 'Aprueba cuentas, gestiona candidaturas, tickets y sanciones de tu equipo.' ?></p>
  </div>
  <span class="bot-estado <?= $botOn ? 'on' : 'off' ?>" title="<?= $visto ? 'Última conexión: ' . e(date('d/m H:i:s', strtotime($visto))) : 'Nunca conectado' ?>"><?= icono('discord') ?> Bot <?= $botOn ? 'conectado' : 'desconectado' ?></span>
</div>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<div class="kpis">
  <?php foreach ($resumen as [$k, $txt, $ic, $sub]): $n = $pend[$k] ?? 0; ?>
    <a class="kpi<?= $n ? ' hay' : '' ?><?= $tab === $k ? ' activo' : '' ?>" href="?t=<?= $k ?>">
      <span class="kpi-ico"><?= icono($ic) ?></span>
      <span class="kpi-txt"><b><?= $n ?></b><span><?= e($txt) ?></span><small><?= e($sub) ?></small></span>
    </a>
  <?php endforeach; ?>
</div>
<nav class="mando-nav" aria-label="Secciones del panel de mando">
  <?php foreach ($GRUPOS_TABS as $g => $ts): $vis = array_filter($ts, fn($x) => !$x[2] || $admin); if (!$vis) continue; ?>
    <div class="mando-grupo">
      <span class="mando-grupo-tit"><?= e($g) ?></span>
      <div class="mando-grupo-items">
        <?php foreach ($vis as $k => [$n, $ic]): ?>
          <a class="mando-tab<?= $tab === $k ? ' activo' : '' ?>" href="?t=<?= $k ?>"><?= icono($ic) ?><span><?= e($n) ?></span><?php if (!empty($pend[$k])): ?><span class="n"><?= $pend[$k] ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'miembros'):
  $pend = filas("SELECT * FROM usuarios WHERE estado = 'pendiente' ORDER BY alta");
  $miem = filas("SELECT * FROM usuarios WHERE estado <> 'pendiente' ORDER BY personaje");
  $conTexto = (int)valor("SELECT COUNT(*) FROM apartados WHERE contenido IS NOT NULL AND contenido <> ''");
  $stats = [];
  foreach (filas('SELECT usuario_id, COUNT(*) n FROM dominados GROUP BY usuario_id') as $r) $stats[$r['usuario_id']]['dom'] = $r['n'];
  foreach (filas('SELECT usuario_id, SUM(aciertos) a, SUM(total) t FROM intentos GROUP BY usuario_id') as $r) $stats[$r['usuario_id']]['ac'] = $r['t'] ? round($r['a'] * 100 / $r['t']) . '%' : '—';
?>
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:12px">Solicitudes pendientes (<?= count($pend) ?>)</h2>
    <?php if (!$pend): ?><p class="muted">No hay solicitudes.</p><?php endif; ?>
    <?php foreach ($pend as $p): ?>
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 0;border-bottom:1px dashed #ccc">
        <span><b><?= e($p['personaje']) ?></b> · @<?= e($p['discord']) ?> <span class="muted" style="font-size:13px">· <?= fecha_es($p['alta']) ?></span></span>
        <span class="acciones-fila"><?= $ini('aprobar', $p['id']) ?><button class="btn btn-sm btn-acento">Aprobar</button></form><?= $borrar('rechazar', $p['id'], 'Rechazar') ?></span>
      </div>
    <?php endforeach; ?>
  </section>
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:12px">Miembros (<?= count($miem) ?>)</h2>
    <div style="overflow-x:auto"><table class="tabla">
      <thead><tr><th>Miembro</th><th>Rango</th><th>Nº</th><?php if ($admin): ?><th>Rol</th><?php endif; ?><th>Estado</th><th class="num">Temario</th><th class="num">Acierto</th><th class="num">Racha</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($miem as $m): $s = $stats[$m['id']] ?? []; $bloq = $m['rol'] === 'admin' && !$admin; $fid = 'fm' . $m['id']; ?>
        <tr>
          <td><b><?= e($m['personaje']) ?></b><br><small class="muted">@<?= e($m['discord']) ?></small> <?= $m['discord_id'] ? '<small title="Cuenta vinculada a Discord: rango y estado se sincronizan">🔗</small>' : '<small class="muted" title="Sin vincular a Discord: se vincula al entrar con Discord o al contratarle con /contratar">⛓️‍💥</small>' ?></td>
          <td><select class="inp" name="rango" form="<?= $fid ?>" <?= $bloq ? 'disabled' : '' ?>><?php foreach (rangos() as $r): ?><option<?= $r === $m['rango'] ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></td>
          <td><input class="inp" name="placa" form="<?= $fid ?>" value="<?= e((string)$m['placa']) ?>" style="width:80px" <?= $bloq ? 'disabled' : '' ?>></td>
          <?php if ($admin): ?><td><select class="inp" name="rol" form="<?= $fid ?>"><?php foreach (['miembro', 'mando', 'admin'] as $r): ?><option<?= $r === $m['rol'] ? ' selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></td><?php endif; ?>
          <td><select class="inp" name="estado" form="<?= $fid ?>" <?= $bloq ? 'disabled' : '' ?>><option<?= $m['estado'] === 'activa' ? ' selected' : '' ?>>activa</option><option<?= $m['estado'] === 'suspendida' ? ' selected' : '' ?>>suspendida</option></select></td>
          <td class="num"><?= $conTexto ? round(($s['dom'] ?? 0) * 100 / $conTexto) : 0 ?>%</td>
          <td class="num"><?= $s['ac'] ?? '—' ?></td>
          <td class="num"><?= $m['ultimo_dia'] >= date('Y-m-d', strtotime('-1 day')) ? (int)$m['racha'] : 0 ?> d</td>
          <td style="white-space:nowrap"><?php if (!$bloq): ?>
            <form method="post" id="<?= $fid ?>" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="miembro"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <?php if ($admin): ?><input class="inp" name="discord_id" value="<?= e((string)$m['discord_id']) ?>" placeholder="ID de Discord" inputmode="numeric" style="width:150px" title="ID numérico de Discord (clic derecho en el usuario › Copiar ID). Vacío = sin vincular">
              <input class="inp" name="pin" placeholder="PIN nuevo" maxlength="4" style="width:90px" title="Solo si quieres resetear su PIN"><?php endif; ?>
              <button class="btn btn-sm btn-acento">Guardar</button></form>
            <?php if ($admin && $m['id'] != $yo['id']) echo $borrar('borrar_miembro', $m['id']); ?>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </section>

<?php elseif ($tab === 'examenes'):
  $gruposBanco = array_keys(array_count_values(array_column(banco_preguntas(), 'grupo')));
  $miembrosAct = filas("SELECT id, personaje, rango FROM usuarios WHERE estado = 'activa' ORDER BY personaje");
  $nombres = array_column(filas('SELECT id, personaje FROM usuarios'), 'personaje', 'id');
  $estados = ['en_curso' => 'En curso', 'entregado' => 'Entregado', 'tiempo' => 'Fuera de tiempo', 'expulsado' => 'Expulsado'];
  $formExamen = function (array $ex) use ($ini, $campo, $gruposBanco, $miembrosAct, $guardar) {
      $g = json_decode($ex['grupos'] ?: '[]', true) ?: []; $dest = $ex['destinatarios'] ?: 'todos'; $ids = $dest === 'todos' ? [] : (json_decode($dest, true) ?: []);
      $h = $ini('examen', $ex['id']) . '<input type="hidden" name="ancla" value="ex-' . (int)$ex['id'] . '">';
      $h .= '<div class="fila-campos">' . $campo('Título', 'titulo', $ex['titulo'], 'required') . $campo('Preguntas automáticas (0 = ninguna)', 'num_preguntas', $ex['num_preguntas'], 'type="number" min="0" max="100"')
          . $campo('Minutos (máx. ' . EXAMEN_MAX_MINUTOS . ')', 'minutos', $ex['minutos'], 'type="number" min="1" max="' . EXAMEN_MAX_MINUTOS . '"') . $campo('Nota para aprobar (%)', 'nota_minima', $ex['nota_minima'], 'type="number" min="0" max="100"') . '</div>';
      $h .= '<div class="fila-campos">' . $campo('Intentos por miembro', 'intentos_max', $ex['intentos_max'] ?? 1, 'type="number" min="1" max="20"')
          . $campo('Disponible hasta (opcional)', 'fecha_limite', !empty($ex['fecha_limite']) ? date('Y-m-d\TH:i', strtotime($ex['fecha_limite'])) : '', 'type="datetime-local"') . '</div>'
          . '<p class="ayuda muted" style="font-size:12px;margin-top:-6px">Quien ya lo ha aprobado o tiene un intento por corregir no puede volver a empezarlo. Pasada la fecha, desaparece de la lista del miembro.</p>';
      $h .= '<div class="campo"><label>Instrucciones (opcional)</label><textarea name="descripcion" style="min-height:60px">' . e((string)$ex['descripcion']) . '</textarea></div>';
      $h .= '<div class="campo"><label>Opciones</label><div class="pestanas">'
          . '<label class="chip"><input type="checkbox" name="barajar" value="1"' . ((int)($ex['barajar'] ?? 1) ? ' checked' : '') . '> Barajar preguntas y opciones</label>'
          . '<label class="chip"><input type="checkbox" name="mostrar_resultado" value="1"' . ((int)($ex['mostrar_resultado'] ?? 1) ? ' checked' : '') . '> Enseñar la nota al entregar</label></div>'
          . '<span class="ayuda">Si no enseñas la nota, el miembro la verá cuando guardes su corrección.</span></div>';
      $h .= '<div class="campo"><label>Preguntas automáticas: de qué temas salen (sin marcar nada = todo)</label><div class="pestanas">';
      foreach ($gruposBanco as $gr) $h .= '<label class="chip"><input type="checkbox" name="grupos[]" value="' . e($gr) . '"' . (in_array($gr, $g, true) ? ' checked' : '') . '> ' . e($gr) . '</label>';
      $h .= '</div></div><div class="campo"><label>Para quién</label><div class="pestanas"><label class="chip"><input type="radio" name="para" value="todos"' . ($dest === 'todos' ? ' checked' : '') . '> Todos los miembros</label>'
          . '<label class="chip"><input type="radio" name="para" value="algunos"' . ($dest !== 'todos' ? ' checked' : '') . '> Solo estos:</label></div><div class="pestanas">';
      foreach ($miembrosAct as $m) $h .= '<label class="chip" style="font-family:var(--body);text-transform:none;font-weight:500"><input type="checkbox" name="miembros[]" value="' . (int)$m['id'] . '"' . (in_array((int)$m['id'], array_map('intval', $ids), true) ? ' checked' : '') . '> ' . e($m['personaje']) . '</label>';
      return $h . '</div></div>' . $guardar . '</form>';
  };
  // Formulario de una pregunta propia (nueva si $q['id'] = 0)
  $formPregunta = function (array $q, int $exid) use ($ini, $campo, $guardar) {
      $t = $q['tipo'] ?: 'test'; $op = json_decode($q['opciones'] ?: '[]', true) ?: [];
      $lineas = $t === 'test' ? implode("\n", array_map(fn($k) => ($k === (int)$q['correcta'] ? '*' : '') . $op[$k], array_keys($op))) : '';
      $h = $ini('pregunta_examen', $q['id']) . '<input type="hidden" name="examen_id" value="' . $exid . '"><input type="hidden" name="ancla" value="preg-' . $exid . '">';
      $h .= '<div class="fila-campos"><div class="campo"><label>Tipo de pregunta</label><select name="tipo" data-tipo-pregunta>';
      foreach (EXAMEN_TIPOS as $k => $n) $h .= '<option value="' . $k . '"' . ($k === $t ? ' selected' : '') . '>' . e($n) . '</option>';
      $h .= '</select></div>' . $campo('Puntos', 'puntos', fmt_puntos($q['puntos']), 'type="number" min="0.25" max="100" step="0.25" required')
          . $campo('Orden', 'orden', $q['id'] ? $q['orden'] : '', 'type="number" placeholder="Al final"') . '</div>';
      $h .= '<div class="campo"><label>Enunciado</label><textarea name="enunciado" required style="min-height:60px">' . e((string)$q['enunciado']) . '</textarea></div>';
      $h .= '<div class="campo"><label>Texto de apoyo (opcional)</label><textarea name="contexto" style="min-height:40px">' . e((string)$q['contexto']) . '</textarea><span class="ayuda">Un caso práctico, una cita o un artículo sobre el que se pregunta.</span></div>';
      $h .= '<div class="campo" data-solo-tipo="test"><label>Opciones (una por línea; pon * delante de la correcta)</label><textarea name="opciones_test" style="min-height:100px" placeholder="*Respuesta correcta&#10;Otra opción&#10;Otra opción">' . e($lineas) . '</textarea></div>';
      $h .= '<div class="campo" data-solo-tipo="vf"><label>Respuesta correcta</label><select name="correcta_vf"><option value="0"' . ($t === 'vf' && (int)$q['correcta'] === 0 ? ' selected' : '') . '>Verdadero</option><option value="1"' . ($t === 'vf' && (int)$q['correcta'] === 1 ? ' selected' : '') . '>Falso</option></select></div>';
      $h .= '<div class="campo" data-solo-tipo="corta"><label>Respuestas que se dan por buenas (separadas por |, opcional)</label><input name="aceptadas" value="' . e($t === 'corta' ? implode(' | ', $op) : '') . '"><span class="ayuda">Si coincide (sin importar mayúsculas, tildes ni signos) se corrige sola; si no, cuenta 0 y puedes cambiarlo al corregir. Si lo dejas vacío, la corrige siempre un mando.</span></div>';
      $h .= '<div class="campo" data-solo-tipo="corta larga"><label>Criterios de corrección o respuesta modelo (solo lo ve el mando)</label><textarea name="criterios" style="min-height:60px">' . e((string)$q['criterios']) . '</textarea></div>';
      return $h . $guardar . '</form>';
  };
  $preguntaVacia = ['id' => 0, 'tipo' => 'test', 'enunciado' => '', 'contexto' => '', 'opciones' => '[]', 'correcta' => 0, 'criterios' => '', 'puntos' => 1, 'orden' => ''];
?>
  <p class="muted" style="font-size:14px">Mientras un miembro hace un examen no puede abrir el resto del portal. Cada cambio de pantalla es un aviso y al <?= EXAMEN_MAX_AVISOS ?>º queda expulsado. Máximo <?= EXAMEN_MAX_MINUTOS ?> minutos.
    Cada examen puede llevar <b>preguntas propias</b> (tipo test, verdadero/falso, respuesta corta o desarrollo, con los puntos que quieras) y <b>preguntas automáticas</b> tipo test sacadas del temario y el Código Penal (1 punto cada una). Las de desarrollo las corriges tú desde «Ver respuestas y corregir».</p>
  <details class="editable"><summary>+ Nuevo examen</summary><div><?= $formExamen(['id' => 0, 'titulo' => '', 'descripcion' => '', 'grupos' => '[]', 'num_preguntas' => 20, 'minutos' => 40, 'nota_minima' => 70, 'destinatarios' => 'todos', 'barajar' => 1, 'mostrar_resultado' => 1, 'intentos_max' => 1, 'fecha_limite' => null]) ?></div></details>
  <?php foreach (filas('SELECT * FROM examenes ORDER BY id DESC') as $ex):
    $ints = filas('SELECT * FROM examen_intentos WHERE examen_id = ? ORDER BY id DESC', [$ex['id']]);
    $propias = filas('SELECT * FROM examen_preguntas WHERE examen_id = ? ORDER BY orden, id', [$ex['id']]);
    $ptsPropias = array_sum(array_map(fn($q) => (float)$q['puntos'], $propias)); ?>
    <section class="panel" id="ex-<?= (int)$ex['id'] ?>">
      <div class="panel-cab">
        <div><span class="tag <?= $ex['activo'] ? 'tag-ok' : '' ?>"><?= $ex['activo'] ? 'Abierto' : 'Cerrado' ?></span>
          <h2 class="h-sm" style="display:inline;margin-left:6px"><?= e($ex['titulo']) ?></h2>
          <div class="muted" style="font-size:13px;margin-top:4px"><?= count($propias) ?> propias + <?= (int)$ex['num_preguntas'] ?> automáticas · <?= fmt_puntos($ptsPropias + (int)$ex['num_preguntas']) ?> puntos · <?= (int)$ex['minutos'] ?> min · aprueba con <?= (int)$ex['nota_minima'] ?>% · <?= max(1, (int)$ex['intentos_max']) ?> intento<?= (int)$ex['intentos_max'] > 1 ? 's' : '' ?><?= !empty($ex['fecha_limite']) ? ' · hasta ' . date('d/m H:i', strtotime($ex['fecha_limite'])) . (strtotime($ex['fecha_limite']) < time() ? ' (vencido)' : '') : '' ?> · <?= ($ex['destinatarios'] ?: 'todos') === 'todos' ? 'todos los miembros' : count(json_decode($ex['destinatarios'], true) ?: []) . ' miembros' ?><?= (int)$ex['mostrar_resultado'] ? '' : ' · nota oculta hasta corregir' ?></div></div>
        <span class="acciones-fila"><?= $ini('activar_examen', $ex['id']) ?><input type="hidden" name="ancla" value="ex-<?= (int)$ex['id'] ?>"><button class="btn btn-sm"><?= $ex['activo'] ? 'Cerrar' : 'Abrir' ?></button></form><?= $borrar('borrar_examen', $ex['id']) ?></span>
      </div>
      <details class="editable"><summary><?= icono('editar') ?> Editar examen</summary><div><?= $formExamen($ex) ?></div></details>
      <details class="editable" id="preg-<?= (int)$ex['id'] ?>"><summary><?= icono('editar') ?> Preguntas propias (<?= count($propias) ?>)</summary><div>
        <?php if (!$propias): ?><p class="muted" style="font-size:14px">Este examen aún no tiene preguntas propias.</p><?php endif; ?>
        <?php foreach ($propias as $n => $q): $opq = json_decode($q['opciones'] ?: '[]', true) ?: []; ?>
          <div style="border-bottom:1px dashed var(--punteado);padding:8px 0">
            <div style="display:flex;gap:8px;align-items:flex-start;justify-content:space-between">
              <div style="font-size:14px"><span class="tag"><?= e(EXAMEN_TIPOS[$q['tipo']] ?? $q['tipo']) ?></span> <span class="muted"><?= fmt_puntos($q['puntos']) ?> pts</span><br>
                <b style="white-space:pre-line"><?= ($n + 1) . '. ' . e($q['enunciado']) ?></b>
                <?php if ($q['tipo'] === 'test'): ?><br><span class="muted">Correcta: <?= e($opq[(int)$q['correcta']] ?? '?') ?> (de <?= count($opq) ?> opciones)</span>
                <?php elseif ($q['tipo'] === 'vf'): ?><br><span class="muted">Correcta: <?= (int)$q['correcta'] ? 'Falso' : 'Verdadero' ?></span>
                <?php elseif ($q['tipo'] === 'corta'): ?><br><span class="muted"><?= $opq ? 'Se da por buena: ' . e(implode(' | ', $opq)) : 'La corrige un mando' ?></span>
                <?php else: ?><br><span class="muted">La corrige un mando</span><?php endif; ?></div>
              <?= $borrar('borrar_pregunta_examen', $q['id']) ?>
            </div>
            <details><summary class="muted" style="font-size:13px;cursor:pointer">Editar pregunta</summary><?= $formPregunta($q, (int)$ex['id']) ?></details>
          </div>
        <?php endforeach; ?>
        <details style="margin-top:12px"><summary class="btn btn-sm btn-titulo" style="display:inline-flex;cursor:pointer;list-style:none">+ Añadir pregunta</summary>
          <div style="margin-top:10px"><?= $formPregunta($preguntaVacia, (int)$ex['id']) ?></div></details>
        <?php if ($ints): ?><p class="muted" style="font-size:12px;margin-top:8px">Los cambios solo afectan a quien empiece el examen a partir de ahora.</p><?php endif; ?>
      </div></details>
      <?php if (!$ints): ?><p class="muted" style="font-size:14px">Nadie lo ha hecho todavía.</p><?php else:
        // Corrección por pregunta: agrupa la misma pregunta escrita (corta/desarrollo) de todos los intentos
        $bloques = [];
        foreach ($ints as $it) {
            if ($it['estado'] === 'en_curso') continue;
            $pr = json_decode($it['preguntas'] ?: '[]', true) ?: []; $rs = json_decode($it['respuestas'] ?: '{}', true) ?: []; $cr = json_decode(($it['correccion'] ?? '') ?: '{}', true) ?: [];
            foreach ($pr as $k => $p) {
                $t = examen_tipo($p); if (!in_array($t, ['corta', 'larga'], true)) continue;
                $clave = md5($t . '|' . $p['pregunta']);
                $bloques[$clave]['p'] = $p; $bloques[$clave]['t'] = $t;
                $bloques[$clave]['r'][] = ['it' => $it, 'k' => $k, 'r' => $rs[$k] ?? null, 'man' => $cr[$k] ?? null, 'auto' => examen_puntos_pregunta($p, $rs[$k] ?? null)];
            }
        }
        $sinCorregir = fn($b) => count(array_filter($b['r'], fn($x) => $x['man'] === null && $x['auto'] === null)); ?>
      <div class="botonera" style="margin:6px 0 10px">
        <a class="btn btn-sm" href="<?= e(url('manual/exportar?examen=' . (int)$ex['id'])) ?>">⬇ Exportar resultados (CSV)</a>
        <a class="btn btn-sm" href="<?= e(url('manual/exportar?examen=' . (int)$ex['id'] . '&respuestas=1')) ?>">⬇ Con todas las respuestas</a>
      </div>
      <?php if ($bloques): ?>
      <details class="editable"<?= array_sum(array_map($sinCorregir, $bloques)) ? '' : '' ?>><summary><?= icono('editar') ?> Corregir por pregunta (<?= count($bloques) ?> preguntas escritas<?= ($n = array_sum(array_map($sinCorregir, $bloques))) ? " · $n respuestas sin puntuar" : '' ?>)</summary><div>
        <?= $ini('corregir_bloque', $ex['id']) ?><input type="hidden" name="ancla" value="ex-<?= (int)$ex['id'] ?>">
        <p class="muted" style="font-size:12px">Corrige la misma pregunta de todos los miembros de una vez. Deja vacía una casilla para no cambiarla.</p>
        <?php foreach (array_values($bloques) as $bn => $b): $ptsQ = (float)($b['p']['puntos'] ?? 1); ?>
          <div style="border-bottom:1px dashed var(--punteado);padding:10px 0">
            <span class="tag"><?= e(EXAMEN_TIPOS[$b['t']] ?? $b['t']) ?></span> <b style="white-space:pre-line"><?= ($bn + 1) . '. ' . e($b['p']['pregunta']) ?></b> <span class="muted"><?= fmt_puntos($ptsQ) ?> pts</span>
            <?php if (trim((string)($b['p']['criterios'] ?? '')) !== ''): ?><br><span class="muted" style="font-size:13px;white-space:pre-line">Criterios: <?= e($b['p']['criterios']) ?></span><?php endif; ?>
            <?php foreach ($b['r'] as $x): ?>
              <div style="display:flex;gap:10px;align-items:flex-start;margin-top:8px;font-size:13px">
                <div style="min-width:130px"><b><?= e($nombres[$x['it']['usuario_id']] ?? ('#' . $x['it']['usuario_id'])) ?></b><br><span class="muted"><?= date('d/m H:i', strtotime($x['it']['inicio'])) ?></span></div>
                <div style="flex:1;white-space:pre-wrap;background:var(--field);border-radius:8px;padding:6px 10px"><?= ($x['r'] === null || trim((string)$x['r']) === '') ? '<i class="muted">Sin contestar</i>' : e($x['r']) ?></div>
                <input type="number" name="bloque[<?= (int)$x['it']['id'] ?>][<?= (int)$x['k'] ?>]" min="0" max="<?= $ptsQ ?>" step="0.25" style="width:80px;border:var(--edge);border-radius:8px;padding:4px 6px"
                  value="<?= $x['man'] === null ? '' : fmt_puntos($x['man']) ?>" placeholder="<?= $x['auto'] === null ? '?' : fmt_puntos($x['auto']) ?>" title="Puntos (máx. <?= fmt_puntos($ptsQ) ?>)">
              </div>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
        <button class="btn btn-sm btn-acento btn-titulo" style="margin-top:10px">Guardar corrección</button></form>
      </div></details>
      <?php endif; ?>
      <div style="overflow-x:auto"><table class="tabla">
        <thead><tr><th>Miembro</th><th>Fecha</th><th>Estado</th><th class="num">Avisos</th><th class="num">Duración</th><th class="num">Nota</th><th></th><th></th></tr></thead><tbody>
        <?php foreach ($ints as $it): $ap = examen_aprobado($it, $ex); $dur = $it['fin'] ? max(0, strtotime($it['fin']) - strtotime($it['inicio'])) : time() - strtotime($it['inicio']); ?>
          <tr><td><b><?= e($nombres[$it['usuario_id']] ?? ('#' . $it['usuario_id'])) ?></b></td><td><?= date('d/m H:i', strtotime($it['inicio'])) ?></td>
            <td><?= e($estados[$it['estado']] ?? $it['estado']) ?></td><td class="num"><?= (int)$it['avisos'] ?>/<?= EXAMEN_MAX_AVISOS ?></td>
            <td class="num"><?= floor($dur / 60) ?>:<?= str_pad((string)($dur % 60), 2, '0', STR_PAD_LEFT) ?></td>
            <td class="num"><?= $it['estado'] === 'en_curso' ? '…' : e(examen_puntos_txt($it)) . ' · ' . examen_nota($it) . '%' . (examen_tiene_nota_manual($it) ? ' <span class="muted">(manual)</span>' : '') ?></td>
            <td><?php if (examen_pendiente($it)): ?><span class="tag tag-acento">Por corregir (<?= (int)$it['pendientes'] ?>)</span>
              <?php elseif ($it['estado'] !== 'en_curso'): ?><span class="tag <?= $ap ? 'tag-ok' : 'tag-bad' ?>"><?= $ap ? 'Apto' : 'No apto' ?></span><?php endif; ?></td>
            <td style="white-space:nowrap"><?php if ($it['estado'] === 'en_curso'): ?><?= $ini('cerrar_intento', $it['id']) ?><input type="hidden" name="ancla" value="ex-<?= (int)$ex['id'] ?>"><button class="btn btn-sm">Cerrar ya</button></form>
              <?php else: echo $borrar('repetir_intento', $it['id'], 'Dejar repetir'); endif; ?></td></tr>
          <tr><td colspan="8" style="padding-top:0"><details<?= examen_pendiente($it) ? ' open' : '' ?>><summary class="muted" style="font-size:13px;cursor:pointer"><?= $it['estado'] === 'en_curso' ? 'Ver respuestas y registro' : 'Ver respuestas y corregir' ?></summary>
            <?php $pr = json_decode($it['preguntas'] ?: '[]', true) ?: []; $rs = json_decode($it['respuestas'] ?: '{}', true) ?: []; $cr = json_decode(($it['correccion'] ?? '') ?: '{}', true) ?: [];
              $editable = $it['estado'] !== 'en_curso'; if ($editable) echo $ini('corregir_intento', $it['id']) . '<input type="hidden" name="ancla" value="ex-' . (int)$ex['id'] . '">'; ?>
            <ol style="font-size:13px;padding-left:20px">
            <?php foreach ($pr as $k => $p): $t = examen_tipo($p); $r = $rs[$k] ?? null; $ptsQ = (float)($p['puntos'] ?? 1);
              $auto = examen_puntos_pregunta($p, $r); $man = $cr[$k] ?? null; $final = $man ?? $auto; ?>
              <li style="margin-bottom:10px"><span class="tag"><?= e(EXAMEN_TIPOS[$t] ?? $t) ?></span> <b style="white-space:pre-line"><?= e($p['pregunta']) ?></b>
                <?php if (($p['cita'] ?? '') !== ''): ?> «<?= e(mb_strimwidth($p['cita'], 0, 160, '…')) ?>»<?php endif; ?><br>
                <?php if ($t === 'test' || $t === 'vf'): $ok = $auto !== null && $auto >= $ptsQ; ?>
                  <span style="color:<?= $ok ? 'var(--ok-text)' : 'var(--bad-text)' ?>"><?= $ok ? '✓' : '✗' ?> <?= $r === null ? 'Sin contestar' : e($p['opciones'][(int)$r] ?? '?') ?></span><?php if (!$ok): ?> · correcta: <?= e($p['opciones'][$p['correcta']] ?? '?') ?><?php endif; ?>
                <?php else: ?>
                  <div style="white-space:pre-wrap;background:var(--field);border-radius:8px;padding:8px 10px;margin:4px 0"><?= ($r === null || trim((string)$r) === '') ? '<i class="muted">Sin contestar</i>' : e($r) ?></div>
                  <?php if (!empty($p['aceptadas'])): ?><span class="muted">Se da por buena: <?= e(implode(' | ', $p['aceptadas'])) ?></span><br><?php endif; ?>
                  <?php if (trim((string)($p['criterios'] ?? '')) !== ''): ?><span class="muted" style="white-space:pre-line">Criterios: <?= e($p['criterios']) ?></span><br><?php endif; ?>
                <?php endif; ?>
                <?php if ($editable): ?>
                  <label style="font-size:12px;display:inline-flex;gap:6px;align-items:center;margin-top:4px">Puntos
                    <input type="number" name="pts[<?= $k ?>]" min="0" max="<?= $ptsQ ?>" step="0.25" style="width:80px;border:var(--edge);border-radius:8px;padding:4px 6px"
                      value="<?= $man === null ? '' : fmt_puntos($man) ?>" placeholder="<?= $auto === null ? '?' : fmt_puntos($auto) ?>"> / <?= fmt_puntos($ptsQ) ?></label>
                  <?php if ($final === null): ?> <span class="tag tag-acento">Por corregir</span><?php elseif ($man !== null): ?> <span class="muted" style="font-size:12px">(corregida a mano)</span><?php endif; ?>
                <?php endif; ?></li>
            <?php endforeach; ?></ol>
            <?php if ($editable): ?>
              <p class="muted" style="font-size:12px">Deja una casilla vacía para usar la corrección automática (el número gris). Puedes cambiar los puntos de cualquier pregunta, también de las tipo test.</p>
              <div class="fila-campos">
                <?= $campo('Nota final a mano (%, opcional)', 'nota_manual', $it['nota_manual'] ?? '', 'type="number" min="0" max="100" placeholder="Por puntos: ' . examen_nota(['nota_manual' => null] + $it) . '%"') ?>
              </div>
              <div class="campo"><label>Comentario para el miembro (opcional)</label><textarea name="comentario" style="min-height:50px"><?= e((string)($it['comentario'] ?? '')) ?></textarea></div>
              <button class="btn btn-sm btn-acento btn-titulo">Guardar corrección</button></form>
            <?php endif; ?>
            <p class="mono" style="font-size:11px"><?= e(implode(' · ', array_map(fn($ev) => $ev[0] . ' ' . $ev[1], json_decode($it['eventos'] ?: '[]', true) ?: []))) ?></p>
          </details></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
  <script>
  // Preguntas propias: muestra solo los campos del tipo elegido
  document.querySelectorAll('[data-tipo-pregunta]').forEach(sel => {
    const pintar = () => sel.form.querySelectorAll('[data-solo-tipo]').forEach(el => {
      const ver = el.dataset.soloTipo.split(' ').includes(sel.value);
      el.style.display = ver ? '' : 'none';
      el.querySelectorAll('input, textarea, select').forEach(c => { c.disabled = !ver; });
    });
    sel.addEventListener('change', pintar); pintar();
  });
  // Al volver de guardar una pregunta, deja abierto solo el bloque de preguntas de ese examen
  const destino = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
  if (destino && destino.tagName === 'DETAILS') destino.open = true;
  </script>

<?php elseif ($tab === 'denuncias'):
  $dens = filas('SELECT * FROM denuncias ORDER BY id DESC'); ?>
  <?php if (!$dens): ?><div class="panel">No hay denuncias.</div><?php endif; ?>
  <?php foreach ($dens as $d): ?>
    <details class="editable" id="den-<?= (int)$d['id'] ?>" <?= $d['estado'] === 'nueva' ? 'open' : '' ?>>
      <summary><span class="tag <?= $d['estado'] === 'nueva' ? 'tag-acento' : '' ?>"><?= e($d['estado']) ?></span> #<?= (int)$d['id'] ?> · <?= e($d['nombre']) ?> contra <?= e(mb_strimwidth($d['acusados'], 0, 60, '…')) ?> <span class="muted" style="margin-left:auto;font-size:13px"><?= fecha_es($d['creada']) ?></span></summary>
      <div>
        <p><b>Teléfono IC:</b> <?= e($d['telefono']) ?> · <b>Hechos:</b> <?= e($d['fecha_hechos']) ?> · <b>Lugar:</b> <?= e($d['lugar']) ?></p>
        <p><b>Denunciados:</b><br><?= nl2br(e($d['acusados'])) ?></p>
        <p><b>Relato:</b><br><?= nl2br(e($d['relato'])) ?></p>
        <?php if ($d['pruebas']): ?><p><b>Pruebas:</b><br><?= nl2br(e($d['pruebas'])) ?></p><?php endif; ?>
        <?php if ($d['testigos']): ?><p><b>Testigos:</b><br><?= nl2br(e($d['testigos'])) ?></p><?php endif; ?>
        <?= $ini('denuncia', $d['id']) ?><input type="hidden" name="ancla" value="den-<?= (int)$d['id'] ?>">
          <div class="fila-campos"><div class="campo"><label>Estado</label><select name="estado"><?php foreach (['nueva', 'en revisión', 'resuelta', 'archivada'] as $s): ?><option<?= $s === $d['estado'] ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div></div>
          <div class="campo"><label>Nota interna</label><textarea name="nota_interna" style="min-height:70px"><?= e((string)$d['nota_interna']) ?></textarea></div>
          <?= $guardar ?></form>
      </div>
    </details>
  <?php endforeach; ?>

<?php elseif ($tab === 'temario'):
  $tem = temario(); ?>
  <section class="panel">
    <h2 class="h-sm">Importar temario de golpe</h2>
    <p class="muted" style="font-size:14px">Pega el texto con encabezados: <code># Normativa (IC)</code>, <code>## 1 Título</code>, <code>### 1.1 Subapartado</code>. El texto de debajo de cada encabezado es su contenido. Se añade al final (no borra lo que hay).</p>
    <?= $ini('importar_temario') ?><div class="campo editor"><textarea name="texto" placeholder="# Código Penal (IC)&#10;## 1 Delitos contra las personas&#10;### 1.1 Agresión&#10;Golpear o lesionar a otra persona…"></textarea></div><button class="btn btn-sm btn-acento btn-titulo">Importar</button></form>
  </section>
  <details class="editable"><summary>+ Nueva normativa</summary><div><?= $ini('normativa') ?><div class="fila-campos"><?= $campo('Título', 'titulo') ?><div class="campo"><label>Ámbito</label><select name="ambito"><option>IC</option><option>OOC</option></select></div></div><?= $guardar ?></form></div></details>
  <?php foreach ($tem as $n): ?>
    <section class="panel" id="norm-<?= (int)$n['id'] ?>">
      <?= $ini('normativa', $n['id']) ?><input type="hidden" name="ancla" value="norm-<?= (int)$n['id'] ?>">
        <div class="fila-campos"><?= $campo('Normativa', 'titulo', $n['titulo']) ?><div class="campo"><label>Ámbito</label><select name="ambito"><option<?= $n['ambito'] === 'IC' ? ' selected' : '' ?>>IC</option><option<?= $n['ambito'] === 'OOC' ? ' selected' : '' ?>>OOC</option></select></div><?= $campo('Orden', 'orden', $n['orden'], 'type="number"') ?>
        <div class="campo"><span class="acciones-fila"><?= $guardar ?></span></div></div></form>
      <div style="margin:-4px 0 14px"><?= $borrar('borrar_normativa', $n['id'], 'Borrar normativa y sus apartados') ?></div>
      <?php foreach (array_merge($n['apartados'], [['id' => 0, 'numero' => '', 'titulo' => '', 'contenido' => '', 'nivel' => 2, 'orden' => 0]]) as $a): ?>
        <details class="editable" id="ap-<?= (int)$a['id'] ?>-<?= (int)$n['id'] ?>">
          <summary><?= $a['id'] ? '<span class="tag">N' . (int)$a['nivel'] . '</span> ' . e(trim($a['numero'] . ' ' . $a['titulo'])) : '+ Nuevo apartado' ?></summary>
          <div><?= $ini('apartado', $a['id']) ?><input type="hidden" name="normativa_id" value="<?= (int)$n['id'] ?>"><input type="hidden" name="ancla" value="norm-<?= (int)$n['id'] ?>">
            <div class="fila-campos"><?= $campo('Número', 'numero', $a['numero']) ?><?= $campo('Título', 'titulo', $a['titulo']) ?>
              <div class="campo"><label>Nivel</label><select name="nivel"><?php foreach ([1, 2, 3] as $lv): ?><option<?= (int)$a['nivel'] === $lv ? ' selected' : '' ?>><?= $lv ?></option><?php endforeach; ?></select></div>
              <?php if ($a['id']) echo $campo('Orden', 'orden', $a['orden'], 'type="number"'); ?></div>
            <?= $area('Contenido', 'contenido', $a['contenido'], $ayudaFormato) ?>
            <span class="acciones-fila"><?= $guardar ?></span></form>
            <?php if ($a['id']) echo '<div style="margin-top:8px">' . $borrar('borrar_apartado', $a['id']) . '</div>'; ?></div>
        </details>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>

<?php elseif ($tab === 'cp'):
  $arts = filas('SELECT * FROM articulos ORDER BY orden, id'); ?>
  <section class="panel">
    <h2 class="h-sm">Importar Código Penal</h2>
    <p class="muted" style="font-size:14px">Copia las filas desde Excel o Google Sheets (o escribe una por línea separando con <code>;</code>) en este orden:<br><code>capítulo ; artículo ; delito ; descripción ; multa ; meses ; gravedad</code></p>
    <?= $ini('importar_cp') ?>
      <div class="campo editor"><textarea name="texto" placeholder="Título I · Delitos contra las personas;1.1;Agresión;Golpear o lesionar a otra persona;1500;10;Leve"></textarea></div>
      <label class="check-linea"><input type="checkbox" name="reemplazar" value="1" checked> Borrar los artículos actuales antes de importar (los de ejemplo)</label>
      <button class="btn btn-sm btn-acento btn-titulo">Importar</button></form>
  </section>
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:12px">Artículos (<?= count($arts) ?>)</h2>
    <?php foreach (array_merge($arts, [['id' => 0, 'capitulo' => $arts ? end($arts)['capitulo'] : '', 'codigo' => '', 'titulo' => '', 'descripcion' => '', 'multa' => 0, 'meses' => 0, 'gravedad' => 'Leve', 'orden' => 0]]) as $a): ?>
      <details class="editable" id="art-<?= (int)$a['id'] ?>">
        <summary><?= $a['id'] ? '<span class="tag">' . e($a['codigo']) . '</span> ' . e($a['titulo']) . ' <span class="muted" style="margin-left:auto;font-size:13px">' . (int)$a['meses'] . ' m · ' . dinero((int)$a['multa']) . '</span>' : '+ Nuevo artículo' ?></summary>
        <div><?= $ini('articulo', $a['id']) ?><input type="hidden" name="ancla" value="art-<?= (int)$a['id'] ?>">
          <div class="fila-campos"><?= $campo('Capítulo', 'capitulo', $a['capitulo']) ?><?= $campo('Artículo', 'codigo', $a['codigo'], 'required') ?><?= $campo('Delito', 'titulo', $a['titulo'], 'required') ?></div>
          <div class="fila-campos"><?= $campo('Multa ($)', 'multa', $a['multa'], 'type="number" min="0"') ?><?= $campo('Meses', 'meses', $a['meses'], 'type="number" min="0"') ?><?= $campo('Gravedad', 'gravedad', $a['gravedad'], 'list="gravedades"') ?><?php if ($a['id']) echo $campo('Orden', 'orden', $a['orden'], 'type="number"'); ?></div>
          <div class="campo"><label>Descripción</label><textarea name="descripcion" style="min-height:70px"><?= e((string)$a['descripcion']) ?></textarea></div>
          <?= $guardar ?></form>
          <?php if ($a['id']) echo '<div style="margin-top:8px">' . $borrar('borrar_articulo', $a['id']) . '</div>'; ?></div>
      </details>
    <?php endforeach; ?>
    <datalist id="gravedades"><option>Leve</option><option>Menos grave</option><option>Grave</option><option>Muy grave</option></datalist>
  </section>

<?php elseif ($tab === 'checklists'):
  foreach (array_merge(filas('SELECT * FROM checklists ORDER BY orden, id'), [['id' => 0, 'categoria' => '', 'codigo' => '', 'titulo' => '', 'pasos' => '[]', 'orden' => 0]]) as $c): ?>
  <details class="editable" id="chk-<?= (int)$c['id'] ?>">
    <summary><?= $c['id'] ? '<span class="tag">' . e($c['categoria']) . '</span> ' . e($c['titulo']) : '+ Nuevo checklist' ?></summary>
    <div><?= $ini('checklist', $c['id']) ?><input type="hidden" name="ancla" value="chk-<?= (int)$c['id'] ?>">
      <div class="fila-campos"><?= $campo('Categoría', 'categoria', $c['categoria'], 'list="cats"') ?><?= $campo('Código / etiqueta', 'codigo', $c['codigo']) ?><?= $campo('Título', 'titulo', $c['titulo']) ?><?php if ($c['id']) echo $campo('Orden', 'orden', $c['orden'], 'type="number"'); ?></div>
      <?= $area('Pasos (uno por línea)', 'pasos', implode("\n", json_decode($c['pasos'] ?: '[]', true) ?: [])) ?>
      <?= $guardar ?></form><?php if ($c['id']) echo '<div style="margin-top:8px">' . $borrar('borrar_checklist', $c['id']) . '</div>'; ?></div>
  </details>
  <?php endforeach; ?>
  <datalist id="cats"><?php foreach ($GLOBALS['CATEGORIAS_CHECKLIST'] as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></datalist>

<?php elseif ($tab === 'codigos'): ?>
  <section class="panel"><div style="overflow-x:auto"><table class="tabla">
    <thead><tr><th>Grupo</th><th>Código</th><th>Significado</th><th>Orden</th><th></th></tr></thead><tbody>
    <?php foreach (array_merge(filas('SELECT * FROM codigos ORDER BY orden, id'), [['id' => 0, 'grupo' => '', 'codigo' => '', 'significado' => '', 'orden' => '']]) as $c): $fid = 'fc' . $c['id']; ?>
      <tr id="cod-<?= (int)$c['id'] ?>">
        <td><input class="inp" form="<?= $fid ?>" name="grupo" value="<?= e($c['grupo']) ?>" placeholder="Grupo" list="grupos-cod"></td>
        <td><input class="inp" form="<?= $fid ?>" name="codigo" value="<?= e($c['codigo']) ?>" placeholder="Código" style="width:130px"></td>
        <td><input class="inp" form="<?= $fid ?>" name="significado" value="<?= e($c['significado']) ?>" placeholder="Significado"></td>
        <td><input class="inp" form="<?= $fid ?>" name="orden" value="<?= e((string)$c['orden']) ?>" type="number" style="width:70px"></td>
        <td style="white-space:nowrap"><?= str_replace('<form method="post">', '<form method="post" id="' . $fid . '" style="display:inline">', $ini('codigo', $c['id'])) ?><input type="hidden" name="ancla" value="cod-<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-acento"><?= $c['id'] ? 'Guardar' : 'Añadir' ?></button></form>
          <?php if ($c['id']) echo $borrar('borrar_codigo', $c['id'], '✕'); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <datalist id="grupos-cod"><?php foreach (filas('SELECT DISTINCT grupo FROM codigos') as $g): ?><option><?= e($g['grupo']) ?></option><?php endforeach; ?></datalist>
  </section>

<?php elseif ($tab === 'plantillas'): ?>
  <p class="muted" style="font-size:14px">En el texto puedes usar <code>{{RANGO}}</code> <code>{{NOMBRE}}</code> <code>{{PLACA}}</code> <code>{{DESPACHO}}</code> <code>{{EXPEDIENTE}}</code> <code>{{FECHA}}</code> <code>{{HORA}}</code>, que se rellenan solos. Cualquier otro <code>{{Campo}}</code> aparece como casilla para escribir.</p>
  <?php foreach (array_merge(filas('SELECT * FROM plantillas ORDER BY orden, id'), [['id' => 0, 'grupo' => '', 'titulo' => '', 'descripcion' => '', 'cuerpo' => '', 'orden' => 0]]) as $p): ?>
  <details class="editable" id="pl-<?= (int)$p['id'] ?>">
    <summary><?= $p['id'] ? '<span class="tag">' . e($p['grupo']) . '</span> ' . e($p['titulo']) : '+ Nueva plantilla' ?></summary>
    <div><?= $ini('plantilla', $p['id']) ?><input type="hidden" name="ancla" value="pl-<?= (int)$p['id'] ?>">
      <div class="fila-campos"><?= $campo('Grupo', 'grupo', $p['grupo']) ?><?= $campo('Título', 'titulo', $p['titulo']) ?><?php if ($p['id']) echo $campo('Orden', 'orden', $p['orden'], 'type="number"'); ?></div>
      <?= $campo('Descripción corta', 'descripcion', $p['descripcion']) ?>
      <?= $area('Texto de la plantilla', 'cuerpo', $p['cuerpo']) ?>
      <?= $guardar ?></form><?php if ($p['id']) echo '<div style="margin-top:8px">' . $borrar('borrar_plantilla', $p['id']) . '</div>'; ?></div>
  </details>
  <?php endforeach; ?>

<?php elseif ($tab === 'notas'):
  foreach (array_merge(filas('SELECT * FROM notas ORDER BY creada DESC'), [['id' => 0, 'titulo' => '', 'contenido' => '', 'creada' => '']]) as $n): ?>
  <details class="editable" id="nota-<?= (int)$n['id'] ?>" <?= !$n['id'] ? 'open' : '' ?>>
    <summary><?= $n['id'] ? e($n['titulo']) . ' <span class="muted" style="margin-left:auto;font-size:13px">' . fecha_es($n['creada']) . '</span>' : '+ Nueva nota extra' ?></summary>
    <div><?= $ini('nota', $n['id']) ?><input type="hidden" name="ancla" value="nota-<?= (int)$n['id'] ?>">
      <?= $campo('Título', 'titulo', $n['titulo'], 'required') ?><?= $area('Contenido', 'contenido', $n['contenido'], $ayudaFormato) ?>
      <?= $guardar ?></form><?php if ($n['id']) echo '<div style="margin-top:8px">' . $borrar('borrar_nota', $n['id']) . '</div>'; ?></div>
  </details>
  <?php endforeach; ?>

<?php elseif ($tab === 'ajustes'):
  $usados = array_count_values(array_column(filas('SELECT rango FROM usuarios'), 'rango'));
  $tkNuevo = $_SESSION['bot_token_nuevo'] ?? null; unset($_SESSION['bot_token_nuevo']);
  $tk = bot_token(); ?>
  <section class="panel" id="rangos">
    <h2 class="h-sm" style="margin-bottom:6px">Rangos</h2>
    <p class="muted" style="font-size:14px">Uno por línea, <b>de menor a mayor</b>. El primero es el rango con el que entran las cuentas que se registran solas.
      Para que el bot de Discord pueda dar acceso al panel al contratar, cada cargo del Discord tiene que estar aquí escrito exactamente igual.</p>
    <?= $ini('rangos') ?><input type="hidden" name="ancla" value="rangos">
      <div class="campo"><textarea name="rangos" style="min-height:<?= 24 * count(rangos()) + 20 ?>px;font-family:var(--mono, monospace)"><?= e(implode("\n", rangos())) ?></textarea></div>
      <?= $guardar ?></form>
    <p class="muted" style="font-size:13px;margin-top:10px">En uso: <?= $usados ? e(implode(' · ', array_map(fn($r, $n) => "$r ($n)", array_keys($usados), $usados))) : 'nadie' ?></p>
  </section>
  <section class="panel" id="bot">
    <h2 class="h-sm" style="margin-bottom:6px">Conexión con el bot de Discord</h2>
    <p class="muted" style="font-size:14px">El bot usa esta clave para crear el acceso al panel cuando contrata a alguien con <b>/contratar</b>. Si la cambias, hay que poner la nueva en el bot (<span class="mono">DOJ_WEB_TOKEN</span>).</p>
    <?php if ($tkNuevo): ?>
      <div class="alerta alerta-ok">Clave nueva (solo se muestra ahora): <b class="mono" style="user-select:all"><?= e($tkNuevo) ?></b></div>
    <?php else: ?>
      <p>Clave actual: <span class="mono"><?= $tk ? e(substr($tk, 0, 6)) . '••••••••••••' . e(substr($tk, -4)) : 'sin configurar' ?></span></p>
    <?php endif; ?>
    <form method="post" onsubmit="return confirm('¿Generar una clave nueva? El bot dejará de poder crear accesos hasta que le pongas la nueva.')"><?= csrf_campo() ?><input type="hidden" name="accion" value="nuevo_bot_token"><input type="hidden" name="ancla" value="bot">
      <button class="btn btn-sm btn-titulo">Generar clave nueva</button></form>
    <?php $visto = ajuste('bot_visto'); $online = $visto && strtotime($visto) > time() - 60; ?>
    <p style="margin-top:12px">Estado del bot: <span class="tag <?= $online ? 'tag-ok' : 'tag-bad' ?>"><?= $online ? 'Conectado' : 'Desconectado' ?></span>
      <span class="muted" style="font-size:13px"><?= $visto ? 'Última conexión: ' . fecha_es($visto) . ' ' . date('H:i:s', strtotime($visto)) : 'Aún no se ha conectado' ?>
      · Avisos en cola: <?= (int)valor('SELECT COUNT(*) FROM discord_cola WHERE procesado IS NULL') ?></span></p>
  </section>
  <section class="panel" id="web">
    <h2 class="h-sm" style="margin-bottom:6px">Web, acceso y avisos</h2>
    <?= $ini('ajustes_web') ?><input type="hidden" name="ancla" value="web">
      <?= $campo('Nombre del portal (se muestra junto a las siglas: «' . nombre_portal() . ' ' . cfg('siglas') . '»)', 'nombre_portal', ajuste('nombre_portal', ''), 'maxlength="30" placeholder="Gestión"') ?>
      <?= $campo('Dirección pública de la web', 'url_publica', ajuste('url_publica', ''), 'placeholder="https://doj.tudominio.com" type="url"') ?>
      <p class="ayuda muted" style="font-size:12px;margin-top:-6px">La que se pone en los avisos de Discord y en «Entrar con Discord». Vacío = la dirección desde la que abres ahora el panel (<?= e(url_publica()) ?>).</p>
      <h3 style="margin:16px 0 6px">Entrar con Discord</h3>
      <p class="muted" style="font-size:13px">En el <a href="https://discord.com/developers/applications" target="_blank" rel="noopener">Developer Portal</a> › tu aplicación › OAuth2: copia el Client ID y el Client Secret, y en «Redirects» añade exactamente
        <span class="mono" style="user-select:all"><?= e(discord_redirect_uri()) ?></span></p>
      <div class="fila-campos">
        <?= $campo('Client ID', 'discord_client_id', ajuste('discord_client_id', ''), 'inputmode="numeric"') ?>
        <?= $campo('Client Secret' . (ajuste('discord_client_secret') ? ' (guardado: déjalo vacío para no cambiarlo)' : ''), 'discord_client_secret', '', 'type="password" autocomplete="new-password"') ?>
      </div>
      <div class="pestanas">
        <?php if (ajuste('discord_client_secret')): ?><label class="chip"><input type="checkbox" name="quitar_secret" value="1"> Desactivar «Entrar con Discord»</label><?php endif; ?>
        <label class="chip"><input type="checkbox" name="registro_manual" value="1"<?= registro_manual_permitido() ? ' checked' : '' ?>> Permitir crear cuenta escribiendo el nombre de Discord a mano</label>
      </div>
      <p class="ayuda muted" style="font-size:12px">Estado: <?= discord_oauth_listo() ? '<b>activo</b>: aparece el botón «Entrar con Discord». El PIN sigue funcionando como alternativa.' : 'desactivado (solo nombre de Discord + PIN).' ?>
        Tras <?= PIN_MAX_FALLOS ?> PIN incorrectos seguidos la cuenta se bloquea <?= PIN_BLOQUEO_MIN ?> minutos y se avisa a la dirección.</p>
      <h3 style="margin:16px 0 6px">Avisos por Discord</h3>
      <div class="pestanas">
        <label class="chip"><input type="checkbox" name="aviso_denuncias" value="1"<?= ajuste('aviso_denuncias', '1') === '1' ? ' checked' : '' ?>> Denuncias nuevas a la dirección</label>
        <label class="chip"><input type="checkbox" name="aviso_examenes" value="1"<?= ajuste('aviso_examenes', '1') === '1' ? ' checked' : '' ?>> Exámenes por corregir a la dirección</label>
        <label class="chip"><input type="checkbox" name="aviso_cuentas" value="1"<?= ajuste('aviso_cuentas', '1') === '1' ? ' checked' : '' ?>> Cuentas nuevas y bloqueos a la dirección</label>
        <label class="chip"><input type="checkbox" name="md_resultados" value="1"<?= ajuste('md_resultados', '1') === '1' ? ' checked' : '' ?>> Nota del examen por MD al miembro</label>
      </div>
      <h3 style="margin:16px 0 6px">Papelera</h3>
      <?= $campo('Vaciar automáticamente lo que lleve más de… (días, 0 = nunca)', 'papelera_dias', ajuste('papelera_dias', '0'), 'type="number" min="0" max="3650" style="max-width:120px"') ?>
      <?= $guardar ?></form>
  </section>
  <section class="panel" id="codigo-mando">
    <h2 class="h-sm" style="margin-bottom:6px">Código de mando</h2>
    <p class="muted" style="font-size:14px">Quien lo escribe en «Mi expediente» pasa a tener acceso de mando. Compártelo solo con mandos y genera uno nuevo si se filtra (el anterior deja de valer).</p>
    <?php $cm = codigo_mando(); ?>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <?php if ($cm !== ''): ?><code style="font-size:18px;padding:6px 12px;border:var(--edge);border-radius:8px;letter-spacing:.05em" id="cm-val"><?= e($cm) ?></code>
        <button class="btn btn-sm" type="button" onclick="navigator.clipboard.writeText(document.getElementById('cm-val').textContent);this.textContent='¡Copiado!'"><?= icono('copiar') ?> Copiar</button>
      <?php else: ?><span class="muted">No hay código: el acceso de mando por código está desactivado.</span><?php endif; ?>
      <?= $ini('codigo_mando_nuevo') ?><input type="hidden" name="ancla" value="codigo-mando"><button class="btn btn-sm btn-acento btn-titulo" onclick="return confirm('¿Generar un código nuevo? El actual dejará de funcionar.')"><?= $cm !== '' ? 'Generar uno nuevo' : 'Generar código' ?></button></form>
      <?php if (ajuste('codigo_mando', '') !== ''): ?><?= $ini('codigo_mando_quitar') ?><input type="hidden" name="ancla" value="codigo-mando"><button class="btn btn-sm">Quitar</button></form><?php endif; ?>
    </div>
  </section>
  <section class="panel" id="juzgado">
    <h2 class="h-sm" style="margin-bottom:6px">Juzgado: funciones por trabajo</h2>
    <p class="muted" style="font-size:14px">Aquí decides, <b>por rango</b>, qué secciones del juzgado ve cada uno y qué puede hacer en ellas. El rol de la cuenta (miembro, mando, admin) no cuenta aquí: solo el rango.</p>
    <?= $ini('permisos_juzgado') ?><input type="hidden" name="ancla" value="juzgado">
      <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Rango</th>
        <?php foreach (FUNCIONES_JUZGADO as $fn => [$nombre, $desc]): ?><th title="<?= e($desc) ?>" style="text-align:center"><?= e($nombre) ?></th><?php endforeach; ?></tr></thead><tbody>
      <?php $permJ = []; foreach (array_keys(FUNCIONES_JUZGADO) as $fn) $permJ[$fn] = rangos_permiso($fn);
      foreach (rangos() as $r): ?>
        <tr><td><?= e($r) ?></td><?php foreach (array_keys(FUNCIONES_JUZGADO) as $fn): ?><td style="text-align:center"><input type="checkbox" name="perm[<?= $fn ?>][]" value="<?= e($r) ?>"<?= in_array($r, $permJ[$fn], true) ? ' checked' : '' ?> aria-label="<?= e("$r · " . FUNCIONES_JUZGADO[$fn][0]) ?>"></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <ul class="muted" style="font-size:13px;margin:10px 0"><?php foreach (FUNCIONES_JUZGADO as [$nombre, $desc]): ?><li><b><?= e($nombre) ?>:</b> <?= e($desc) ?></li><?php endforeach; ?></ul>
      <?= $guardar ?></form>
  </section>
  <section class="panel" id="calculadora">
    <h2 class="h-sm" style="margin-bottom:6px">Calculadora de condenas</h2>
    <p class="muted" style="font-size:14px">Casillas que aparecen en la calculadora del Código Penal. Porcentaje positivo agrava, negativo atenúa; si se marcan varias, se suman.</p>
    <?= $ini('calc_modificadores') ?><input type="hidden" name="ancla" value="calculadora">
      <table class="tabla"><thead><tr><th>Nombre</th><th>%</th><th>Se aplica a</th><th>Quitar</th></tr></thead><tbody>
      <?php foreach (array_merge(calc_modificadores(), [['nombre' => '', 'pct' => '', 'aplica' => 'ambos']]) as $n => $mo): ?>
        <tr><td><input class="inp" name="mods[<?= $n ?>][nombre]" value="<?= e($mo['nombre']) ?>" placeholder="<?= $mo['nombre'] === '' ? 'Nuevo modificador…' : '' ?>"></td>
          <td><input class="inp" type="number" step="0.5" min="-100" max="500" name="mods[<?= $n ?>][pct]" value="<?= e((string)$mo['pct']) ?>" style="width:100px"></td>
          <td><select class="inp" name="mods[<?= $n ?>][aplica]"><?php foreach (['ambos' => 'Prisión y multa', 'prision' => 'Solo prisión', 'multa' => 'Solo multa'] as $k => $t): ?><option value="<?= $k ?>"<?= $mo['aplica'] === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></td>
          <td><?php if ($mo['nombre'] !== ''): ?><input type="checkbox" name="mods[<?= $n ?>][borrar]" value="1"><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <div style="margin-top:10px"><?= $guardar ?></div></form>
  </section>
  <section class="panel" id="copias">
    <h2 class="h-sm" style="margin-bottom:6px">Copias de seguridad</h2>
    <p class="muted" style="font-size:14px">Se hace una copia automática al día (la primera visita del día) y se guardan las <?= COPIAS_MAX ?> últimas. Restaurar devuelve todo el contenido al momento de la copia, pero <b>conserva los Ajustes actuales</b>; antes de restaurar se hace otra copia por si quieres volver atrás.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <?= $ini('copia_crear') ?><input type="hidden" name="ancla" value="copias"><button class="btn btn-sm btn-acento btn-titulo">Hacer copia ahora</button></form>
    <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center"><?= csrf_campo() ?><input type="hidden" name="accion" value="copia_subir"><input type="hidden" name="ancla" value="copias">
      <input type="file" name="archivo" accept=".gz,application/gzip" required style="max-width:240px"><button class="btn btn-sm">Subir copia</button></form>
    </div>
    <p class="muted" style="font-size:13px;margin-top:6px">«Subir copia» sirve para traer los datos de otra instalación (por ejemplo, de la web en XAMPP a la de Vercel).</p>
    <?php $copias = copias_lista(); if (!$copias): ?><p class="muted" style="margin-top:10px">Aún no hay copias.</p><?php else: ?>
    <div style="overflow-x:auto;margin-top:10px"><table class="tabla"><thead><tr><th>Fecha</th><th>Tipo</th><th class="num">Tamaño</th><th></th></tr></thead><tbody>
    <?php foreach ($copias as $c): $tipoC = str_contains($c['nombre'], '_auto') ? 'Automática' : (str_contains($c['nombre'], 'antesderestaurar') ? 'Antes de restaurar' : 'Manual'); ?>
      <tr><td><?= fecha_es(date('Y-m-d H:i:s', $c['fecha'])) ?> <?= date('H:i', $c['fecha']) ?></td><td><?= $tipoC ?></td><td class="num"><?= number_format($c['tam'] / 1024, 0, ',', '.') ?> KB</td>
        <td style="white-space:nowrap"><a class="btn btn-sm" href="<?= e(url('manual/copia?f=' . rawurlencode($c['nombre']))) ?>">Descargar</a>
          <form method="post" style="display:inline" onsubmit="const v=prompt('Se sustituirá TODO el contenido de la web por el de esta copia. Escribe RESTAURAR para confirmar.');if(v!=='RESTAURAR')return false;this.confirmar.value=v;return true;"><?= csrf_campo() ?>
            <input type="hidden" name="accion" value="copia_restaurar"><input type="hidden" name="copia" value="<?= e($c['nombre']) ?>"><input type="hidden" name="confirmar" value=""><input type="hidden" name="ancla" value="copias">
            <label class="muted" style="font-size:12px" title="Rangos, tickets, calculadora, clave del bot, avisos…"><input type="checkbox" name="con_ajustes" value="1"> con ajustes</label>
            <button class="btn btn-sm" style="color:var(--bad)">Restaurar</button></form></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

<?php elseif ($tab === 'historial'):
  $fq = trim((string)($_GET['q'] ?? '')); $fo = (string)($_GET['o'] ?? '');
  $pag = max(1, (int)($_GET['p'] ?? 1)); $porPag = 50;
  $where = []; $par = [];
  if ($fq !== '') { $where[] = '(quien LIKE ? OR accion LIKE ? OR detalle LIKE ?)'; array_push($par, "%$fq%", "%$fq%", "%$fq%"); }
  if (in_array($fo, ['web', 'discord', 'sistema', 'publico'], true)) { $where[] = 'origen = ?'; $par[] = $fo; }
  $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
  $total = (int)valor("SELECT COUNT(*) FROM actividad $w", $par);
  $filasA = filas("SELECT * FROM actividad $w ORDER BY id DESC LIMIT $porPag OFFSET " . (($pag - 1) * $porPag), $par);
  $origenes = ['web' => 'Panel web', 'discord' => 'Discord', 'sistema' => 'Sistema', 'publico' => 'Web pública']; ?>
  <section class="panel">
    <form method="get" class="fila-campos" style="align-items:flex-end"><input type="hidden" name="t" value="historial">
      <div class="campo"><label>Buscar</label><input name="q" value="<?= e($fq) ?>" placeholder="Persona, acción o detalle"></div>
      <div class="campo"><label>Origen</label><select name="o"><option value="">Todos</option><?php foreach ($origenes as $k => $n): ?><option value="<?= $k ?>"<?= $fo === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
      <div class="campo"><button class="btn btn-sm btn-acento">Filtrar</button></div></form>
    <p class="muted" style="font-size:13px"><?= $total ?> registros. Aquí queda quién hizo qué en el panel, desde Discord (bot) y lo que hace el sistema solo.</p>
    <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Fecha</th><th>Quién</th><th>Origen</th><th>Acción</th><th>Detalle</th></tr></thead><tbody>
    <?php foreach ($filasA as $r): ?>
      <tr><td style="white-space:nowrap"><?= date('d/m/y H:i', strtotime($r['fecha'])) ?></td><td><?= e($r['quien']) ?></td><td><span class="tag"><?= e($origenes[$r['origen']] ?? $r['origen']) ?></span></td>
        <td><b><?= e($r['accion']) ?></b></td><td style="font-size:13px;white-space:pre-line"><?= e(mb_strimwidth((string)$r['detalle'], 0, 300, '…')) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$filasA): ?><tr><td colspan="5" class="muted">Sin registros.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($total > $porPag): $ult = (int)ceil($total / $porPag); $qs = fn($p) => '?' . http_build_query(['t' => 'historial', 'q' => $fq, 'o' => $fo, 'p' => $p]); ?>
      <div class="botonera" style="justify-content:space-between;margin-top:10px">
        <?php if ($pag > 1): ?><a class="btn btn-sm" href="<?= e($qs($pag - 1)) ?>">← Más recientes</a><?php else: ?><span></span><?php endif; ?>
        <span class="muted">Página <?= $pag ?> de <?= $ult ?></span>
        <?php if ($pag < $ult): ?><a class="btn btn-sm" href="<?= e($qs($pag + 1)) ?>">Más antiguos →</a><?php else: ?><span></span><?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

<?php elseif ($tab === 'papelera'):
  $items = filas('SELECT id, fecha, tipo, etiqueta, borrado_por, LENGTH(datos) tam FROM papelera ORDER BY id DESC'); $dias = (int)ajuste('papelera_dias', '0'); ?>
  <section class="panel">
    <p class="muted" style="font-size:14px">Todo lo que se borra desde el panel viene aquí con lo que dependía de ello (preguntas e intentos de un examen, apartados de una normativa, progreso de un miembro…).
      <?= $dias ? "Se vacía sola a los $dias días." : 'No se vacía sola (puedes cambiarlo en Ajustes).' ?></p>
    <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Borrado</th><th>Qué</th><th>Por</th><th></th></tr></thead><tbody>
    <?php foreach ($items as $it): ?>
      <tr><td style="white-space:nowrap"><?= date('d/m/y H:i', strtotime($it['fecha'])) ?></td><td><span class="tag"><?= e($it['tipo']) ?></span> <b><?= e($it['etiqueta']) ?></b></td><td><?= e((string)$it['borrado_por']) ?></td>
        <td><?= $ini('papelera_restaurar', $it['id']) ?><button class="btn btn-sm btn-acento">Restaurar</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$items): ?><tr><td colspan="4" class="muted">La papelera está vacía.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>

<?php elseif ($tab === 'oposiciones'):
  $fe = (string)($_GET['e'] ?? 'abiertas');
  $abiertas = ['pendiente', 'revision', 'examen', 'examen_hecho', 'apto', 'contratando'];
  $ops = $fe === 'todas' ? filas('SELECT * FROM oposiciones ORDER BY id DESC') : filas('SELECT * FROM oposiciones WHERE estado IN (' . implode(',', array_fill(0, count($abiertas), '?')) . ') ORDER BY id DESC', $abiertas);
  $examenesL = filas('SELECT id, titulo, activo FROM examenes ORDER BY id DESC');
  $depsOp = departamentos_discord(true);
  $colorE = ['apto' => 'tag-ok', 'contratado' => 'tag-ok', 'no_apto' => 'tag-bad', 'rechazada' => 'tag-bad', 'pendiente' => 'tag-acento', 'examen_hecho' => 'tag-acento']; ?>
  <p class="muted" style="font-size:14px">Las solicitudes llegan desde el canal de oposiciones de Discord. Desde aquí las revisas, asignas el examen de acceso y contratas: el bot da los roles, crea su acceso al panel y lo deja en el log. Cada cambio de estado se le avisa por MD.</p>
  <nav class="mando-tabs"><a class="chip<?= $fe !== 'todas' ? ' activo' : '' ?>" href="?t=oposiciones">Abiertas</a><a class="chip<?= $fe === 'todas' ? ' activo' : '' ?>" href="?t=oposiciones&e=todas">Todas</a></nav>
  <?php if (!$depsOp): ?><div class="alerta alerta-info">El bot aún no ha enviado la lista de departamentos. Se envía sola cuando el bot arranca.</div><?php endif; ?>
  <?php if (!$ops): ?><div class="panel muted">No hay oposiciones<?= $fe !== 'todas' ? ' abiertas' : '' ?>.</div><?php endif; ?>
  <?php foreach ($ops as $op): $resp = json_decode($op['respuestas'] ?: '{}', true) ?: []; $dep = $depsOp[$op['puesto']] ?? null;
    $intOp = $op['usuario_id'] && $op['examen_id'] ? filas("SELECT * FROM examen_intentos WHERE usuario_id = ? AND examen_id = ? AND estado <> 'en_curso' ORDER BY id DESC", [$op['usuario_id'], $op['examen_id']]) : []; ?>
    <section class="panel" id="op-<?= (int)$op['id'] ?>">
      <div class="panel-cab"><div><span class="tag <?= $colorE[$op['estado']] ?? '' ?>"><?= e(OPOSICION_ESTADOS[$op['estado']] ?? $op['estado']) ?></span>
        <h2 class="h-sm" style="display:inline;margin-left:6px"><?= e($op['nombre_ic']) ?></h2>
        <div class="muted" style="font-size:13px;margin-top:4px">#<?= (int)$op['id'] ?> · @<?= e($op['discord_nombre']) ?> · <?= $dep ? e($dep['emoji'] . ' ' . $dep['nombre']) : e($op['puesto']) ?> · <?= fecha_es($op['creada']) ?></div></div>
        <?= $borrar('borrar_oposicion', $op['id'], 'Borrar candidatura') ?></div>
      <dl style="font-size:14px;margin:8px 0">
        <?php foreach ($resp as $k => $v): ?><dt class="muted" style="font-size:12px;text-transform:uppercase"><?= e($k) ?></dt><dd style="margin:0 0 8px;white-space:pre-line"><?= e($v) ?></dd><?php endforeach; ?>
      </dl>
      <?php foreach ($intOp as $io): ?><p style="font-size:14px">📝 Examen: <b><?= examen_pendiente($io) ? 'por corregir' : examen_nota($io) . '%' ?></b> <a href="?t=examenes#ex-<?= (int)$op['examen_id'] ?>">ver</a></p><?php endforeach; ?>
      <div class="fila-campos" style="align-items:flex-start">
        <?php if (!in_array($op['estado'], ['contratado', 'contratando'], true)): ?>
        <div class="campo"><?= $ini('oposicion_examen', $op['id']) ?><input type="hidden" name="ancla" value="op-<?= (int)$op['id'] ?>">
          <label>Examen de acceso</label><select name="examen_id" required><option value="">Elige…</option><?php foreach ($examenesL as $x): ?><option value="<?= (int)$x['id'] ?>"<?= (int)$op['examen_id'] === (int)$x['id'] ? ' selected' : '' ?>><?= e($x['titulo']) ?><?= $x['activo'] ? '' : ' (cerrado)' ?></option><?php endforeach; ?></select>
          <input name="mensaje" placeholder="Mensaje para el aspirante (opcional)" style="margin-top:6px">
          <button class="btn btn-sm" style="margin-top:6px"><?= $op['examen_id'] ? 'Volver a asignar' : 'Asignar examen' ?></button>
          <span class="ayuda">Si no tiene cuenta en el panel se le crea y le llega el acceso por MD.</span></form></div>
        <div class="campo"><?= $ini('oposicion_contratar', $op['id']) ?><input type="hidden" name="ancla" value="op-<?= (int)$op['id'] ?>">
          <label>Contratar</label>
          <select name="departamento" data-dep required><?php foreach ($depsOp as $k => $d): ?><option value="<?= e($k) ?>"<?= $k === $op['puesto'] ? ' selected' : '' ?>><?= e($d['emoji'] . ' ' . $d['nombre']) ?></option><?php endforeach; ?></select>
          <select name="cargo" data-cargo required style="margin-top:6px"><?php foreach ($depsOp as $k => $d) foreach ($d['cargos'] as $c): ?><option data-de="<?= e($k) ?>"<?= $c === end($d['cargos']) && $k === $op['puesto'] ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
          <button class="btn btn-sm btn-acento" style="margin-top:6px" onclick="return confirm('¿Contratar a <?= e(addslashes($op['nombre_ic'])) ?>? El bot le dará los roles y el acceso al panel.')">Contratar</button></form></div>
        <?php endif; ?>
        <div class="campo" style="flex:1"><?= $ini('oposicion', $op['id']) ?><input type="hidden" name="ancla" value="op-<?= (int)$op['id'] ?>">
          <label>Estado</label><select name="estado"><?php foreach (OPOSICION_ESTADOS as $k => $n): ?><option value="<?= $k ?>"<?= $k === $op['estado'] ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
          <input name="mensaje" placeholder="Mensaje para el aspirante si cambias el estado (opcional)" style="margin-top:6px">
          <textarea name="nota_interna" placeholder="Notas internas (no las ve el aspirante)" style="min-height:50px;margin-top:6px"><?= e((string)$op['nota_interna']) ?></textarea>
          <button class="btn btn-sm" style="margin-top:6px">Guardar</button></form></div>
      </div>
    </section>
  <?php endforeach; ?>
  <script>
  document.querySelectorAll('[data-dep]').forEach(dep => {
    const cargo = dep.form.querySelector('[data-cargo]');
    const pintar = () => { let primero = null; [...cargo.options].forEach(o => { const v = o.dataset.de === dep.value; o.hidden = !v; o.disabled = !v; if (v) primero = o; });
      if (cargo.selectedOptions[0]?.disabled && primero) primero.selected = true; };
    dep.addEventListener('change', pintar); pintar();
  });
  </script>

<?php elseif ($tab === 'tickets'):
  $fe = (string)($_GET['e'] ?? 'abierto'); $fq = trim((string)($_GET['q'] ?? ''));
  $w = []; $par = [];
  if (in_array($fe, ['abierto', 'cerrado'], true)) { $w[] = 'estado = ?'; $par[] = $fe; }
  if ($fq !== '') { $w[] = '(usuario LIKE ? OR asunto LIKE ? OR id = ?)'; array_push($par, "%$fq%", "%$fq%", (int)ltrim($fq, '#')); }
  $tks = filas('SELECT id, discord_id, usuario, tipo, asunto, estado, reclamado_por, abierto, cerrado, cerrado_por, mensajes FROM tickets' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 200', $par);
  $tiposT = ticket_tipos(); $rolesD = roles_discord(); ?>
  <section class="panel">
    <div class="panel-cab"><h2 class="h-sm">Tickets de Discord</h2>
      <form method="get" style="display:flex;gap:8px"><input type="hidden" name="t" value="tickets"><input type="hidden" name="e" value="<?= e($fe) ?>"><input class="inp" name="q" value="<?= e($fq) ?>" placeholder="Buscar usuario, asunto o nº" style="width:230px"><button class="btn btn-sm">Buscar</button></form></div>
    <nav class="mando-tabs" style="margin-bottom:12px">
      <?php foreach (['abierto' => 'Abiertos', 'cerrado' => 'Cerrados', 'todos' => 'Todos'] as $k => $n): ?><a class="chip<?= $fe === $k ? ' activo' : '' ?>" href="?t=tickets&e=<?= $k ?>"><?= $n ?></a><?php endforeach; ?>
    </nav>
    <p class="muted" style="font-size:13px">Los abre cualquiera desde el menú de 🎫・abrir-ticket en Discord. Al cerrarlos, la conversación completa queda guardada aquí.</p>
    <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Nº</th><th>Tipo</th><th>Asunto</th><th>Abierto por</th><th>Atiende</th><th>Fechas</th><th>Estado</th><th></th></tr></thead><tbody>
    <?php foreach ($tks as $t): ?>
      <tr><td class="cod">#<?= str_pad((string)$t['id'], 4, '0', STR_PAD_LEFT) ?></td><td style="white-space:nowrap"><?= e(ticket_tipo_nombre($t['tipo'])) ?></td><td><b><?= e($t['asunto']) ?></b></td>
        <td>@<?= e($t['usuario']) ?></td><td style="font-size:13px"><?= e((string)($t['reclamado_por'] ?: '—')) ?></td>
        <td style="font-size:13px;white-space:nowrap"><?= date('d/m H:i', strtotime($t['abierto'])) ?><?= $t['cerrado'] ? '<br><span class="muted">→ ' . date('d/m H:i', strtotime($t['cerrado'])) . '</span>' : '' ?></td>
        <td><span class="tag <?= $t['estado'] === 'abierto' ? 'tag-acento' : '' ?>"><?= e($t['estado']) ?></span></td>
        <td><?php if ($t['estado'] === 'cerrado'): ?><a class="btn btn-sm" href="<?= e(url('manual/ticket?id=' . $t['id'])) ?>">Conversación (<?= (int)$t['mensajes'] ?>)</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$tks): ?><tr><td colspan="8" class="muted">No hay tickets<?= $fe === 'abierto' ? ' abiertos' : '' ?>.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
  <?php if ($admin): ?>
  <section class="panel" id="tipos-ticket">
    <h2 class="h-sm" style="margin-bottom:6px">Tipos de ticket</h2>
    <p class="muted" style="font-size:13px">Son las opciones del menú de Discord. Marca qué roles atienden cada tipo; <b><?= e(implode(', ', TICKET_ROLES_SIEMPRE)) ?></b> ven todos los tickets siempre.<?= $rolesD ? '' : ' (La lista de roles aparece cuando el bot se conecta.)' ?></p>
    <?= $ini('ticket_tipos') ?><input type="hidden" name="ancla" value="tipos-ticket">
      <div class="tipos-ticket">
      <?php foreach (array_merge($tiposT, [['clave' => '', 'nombre' => '', 'emoji' => '', 'descripcion' => '', 'roles' => []]]) as $n => $t): $nuevo = $t['nombre'] === ''; ?>
        <details class="editable"<?= $nuevo ? '' : '' ?>><summary><?= $nuevo ? '+ Añadir tipo' : e($t['emoji'] . ' ' . $t['nombre']) . ' <span class="muted" style="font-weight:400;font-size:13px">· ' . e(implode(', ', $t['roles']) ?: 'solo staff') . '</span>' ?></summary><div>
          <input type="hidden" name="tipos[<?= $n ?>][clave]" value="<?= e($t['clave']) ?>">
          <div class="fila-campos">
            <?= $campo('Emoji', "tipos[$n][emoji]", $t['emoji'], 'maxlength="8" style="max-width:90px"') ?>
            <?= $campo('Nombre', "tipos[$n][nombre]", $t['nombre'], 'maxlength="80"') ?>
            <?= $campo('Descripción corta', "tipos[$n][descripcion]", $t['descripcion'], 'maxlength="100"') ?>
          </div>
          <div class="campo"><label>Roles que lo atienden</label><div class="pestanas">
            <?php foreach (array_unique(array_merge($rolesD, $t['roles'])) as $r): if (in_array($r, TICKET_ROLES_SIEMPRE, true)) continue; ?>
              <label class="chip" style="font-family:var(--body);text-transform:none;font-weight:500"><input type="checkbox" name="tipos[<?= $n ?>][roles][]" value="<?= e($r) ?>"<?= in_array($r, $t['roles'], true) ? ' checked' : '' ?>> <?= e($r) ?></label>
            <?php endforeach; ?></div></div>
          <?php if (!$nuevo): ?><label class="chip" style="color:var(--bad)"><input type="checkbox" name="tipos[<?= $n ?>][borrar]" value="1"> Quitar este tipo</label><?php endif; ?>
        </div></details>
      <?php endforeach; ?>
      </div>
      <div class="fila-campos" style="margin-top:12px">
        <?= $campo('Tickets abiertos a la vez por persona', 'max_abiertos', ajuste('ticket_max_abiertos', '2'), 'type="number" min="1" max="10"') ?>
      </div>
      <div class="campo"><label>Mensaje de bienvenida dentro del ticket</label><textarea name="bienvenida" style="min-height:60px"><?= e(ticket_config()['bienvenida']) ?></textarea></div>
      <?= $guardar ?></form>
  </section>
  <?php endif; ?>

<?php elseif ($tab === 'sanciones'):
  sanciones_vencidas();
  $miembrosS = filas("SELECT id, personaje, rango, rol FROM usuarios WHERE estado <> 'pendiente' ORDER BY personaje");
  $sans = filas('SELECT * FROM sanciones ORDER BY id DESC LIMIT 200');
  $colorS = ['activa' => 'tag-bad', 'registrada' => '', 'cumplida' => 'tag-ok', 'revocada' => '']; ?>
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:8px">Nueva sanción</h2>
    <p class="muted" style="font-size:13px">Es lo mismo que <b>/sancionar</b> en Discord: queda en ⚠️・sanciones-personal y se le avisa por MD. La <b>suspensión</b> le quita el acceso al panel hasta la fecha; la <b>expulsión</b> además le quita los roles del DOJ en Discord.</p>
    <?= $ini('sancion') ?>
      <div class="fila-campos">
        <div class="campo"><label>Miembro</label><select name="usuario_id" required><option value="">Elige…</option><?php foreach ($miembrosS as $m): if ($m['rol'] === 'admin' && !$admin) continue; ?><option value="<?= (int)$m['id'] ?>"><?= e($m['personaje'] . ' · ' . $m['rango']) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label>Tipo</label><select name="tipo"><?php foreach (SANCION_TIPOS as $k => $n): ?><option value="<?= $k ?>"><?= e($n) ?></option><?php endforeach; ?></select></div>
        <?= $campo('Días (solo suspensión)', 'dias', '7', 'type="number" min="1" max="365"') ?>
      </div>
      <div class="campo"><label>Motivo</label><textarea name="motivo" required minlength="5" style="min-height:60px"></textarea></div>
      <button class="btn btn-sm btn-acento btn-titulo" onclick="return confirm('¿Registrar la sanción?')">Sancionar</button></form>
  </section>
  <section class="panel">
    <h2 class="h-sm" style="margin-bottom:8px">Historial de sanciones</h2>
    <div style="overflow-x:auto"><table class="tabla"><thead><tr><th>Fecha</th><th>Miembro</th><th>Tipo</th><th>Motivo</th><th>Por</th><th>Estado</th><th></th></tr></thead><tbody>
    <?php foreach ($sans as $sn): ?>
      <tr><td style="white-space:nowrap"><?= date('d/m/y', strtotime($sn['fecha'])) ?></td><td><b><?= e($sn['nombre']) ?></b></td><td><?= e(SANCION_TIPOS[$sn['tipo']] ?? $sn['tipo']) ?><?= $sn['hasta'] ? '<br><small class="muted">hasta ' . date('d/m/y H:i', strtotime($sn['hasta'])) . '</small>' : '' ?></td>
        <td style="font-size:13px;white-space:pre-line"><?= e($sn['motivo']) ?></td><td style="font-size:13px"><?= e($sn['por']) ?></td><td><span class="tag <?= $colorS[$sn['estado']] ?? '' ?>"><?= e($sn['estado']) ?></span></td>
        <td><?php if ($sn['estado'] === 'activa'): ?><?= $ini('sancion_revocar', $sn['id']) ?><button class="btn btn-sm" onclick="return confirm('¿Revocar la sanción? Si es una suspensión, recupera el acceso.')">Revocar</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$sans): ?><tr><td colspan="7" class="muted">Sin sanciones.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>
<?php endif; ?>
<?php manual_fin();
