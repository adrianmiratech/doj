<?php
/* Personal: oposiciones, sanciones y departamentos (los manda el bot de Discord al arrancar). */

const OPOSICION_ESTADOS = [
    'pendiente'    => 'Pendiente de revisar',
    'revision'     => 'En revisión',
    'examen'       => 'Examen asignado',
    'examen_hecho' => 'Examen por corregir',
    'apto'         => 'Apto',
    'no_apto'      => 'No apto',
    'contratando'  => 'Contratando…',
    'contratado'   => 'Contratado',
    'rechazada'    => 'Rechazada',
];
const SANCION_TIPOS = [
    'advertencia'   => 'Advertencia verbal',
    'apercibimiento'=> 'Apercibimiento por escrito',
    'suspension'    => 'Suspensión de empleo',
    'expulsion'     => 'Expulsión del DOJ',
];
const ACCIONES_MANDO = [
    'aprobar' => 'Aprobar cuenta', 'rechazar' => 'Rechazar solicitud', 'miembro' => 'Editar miembro', 'borrar_miembro' => 'Borrar miembro',
    'examen' => 'Guardar examen', 'activar_examen' => 'Activar/desactivar examen', 'borrar_examen' => 'Borrar examen',
    'pregunta_examen' => 'Guardar pregunta de examen', 'borrar_pregunta_examen' => 'Borrar pregunta de examen',
    'corregir_intento' => 'Corregir examen', 'corregir_bloque' => 'Corregir examen en bloque', 'repetir_intento' => 'Borrar intento de examen', 'cerrar_intento' => 'Cerrar examen en curso',
    'denuncia' => 'Actualizar denuncia', 'normativa' => 'Guardar normativa', 'borrar_normativa' => 'Borrar normativa', 'apartado' => 'Guardar apartado', 'borrar_apartado' => 'Borrar apartado',
    'importar_temario' => 'Importar temario', 'articulo' => 'Guardar artículo del CP', 'borrar_articulo' => 'Borrar artículo del CP', 'importar_cp' => 'Importar Código Penal',
    'checklist' => 'Guardar checklist', 'borrar_checklist' => 'Borrar checklist', 'plantilla' => 'Guardar plantilla', 'borrar_plantilla' => 'Borrar plantilla',
    'nota' => 'Guardar nota', 'borrar_nota' => 'Borrar nota', 'rangos' => 'Cambiar rangos', 'nuevo_bot_token' => 'Nueva clave del bot', 'ajustes_web' => 'Cambiar ajustes',
    'copia_crear' => 'Crear copia de seguridad', 'copia_restaurar' => 'Restaurar copia de seguridad', 'copia_subir' => 'Subir copia de seguridad', 'papelera_restaurar' => 'Restaurar de la papelera',
    'oposicion' => 'Actualizar oposición', 'oposicion_examen' => 'Asignar examen de oposición', 'oposicion_contratar' => 'Contratar opositor',
    'sancion' => 'Sancionar', 'sancion_revocar' => 'Revocar sanción',
    'borrar_oposicion' => 'Borrar candidatura', 'ticket_tipos' => 'Configurar tickets', 'calc_modificadores' => 'Cambiar porcentajes de la calculadora', 'codigo_mando_nuevo' => 'Generar código de mando', 'codigo_mando_quitar' => 'Quitar código de mando', 'permisos_juzgado' => 'Cambiar funciones del juzgado',
];

/** Departamentos y cargos tal y como los tiene el bot (se guardan al arrancar el bot). */
function departamentos_discord(bool $soloOposiciones = false): array {
    $d = json_decode((string)ajuste('discord_departamentos', '{}'), true) ?: [];
    return $soloOposiciones ? array_filter($d, fn($x) => !empty($x['oposiciones'])) : $d;
}

/** Cuenta del panel para un opositor (para que pueda hacer el examen). Devuelve [id, PIN nuevo o null]. */
function oposicion_cuenta(array $op): array {
    if ($op['usuario_id'] && ($u = fila('SELECT * FROM usuarios WHERE id = ?', [$op['usuario_id']]))) $u = $u;
    else $u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$op['discord_id']]);
    if ($u) {
        if ($u['estado'] === 'pendiente') q("UPDATE usuarios SET estado = 'activa' WHERE id = ?", [$u['id']]);
        return [(int)$u['id'], null];
    }
    $login = valor('SELECT COUNT(*) FROM usuarios WHERE LOWER(discord) = LOWER(?)', [$op['discord_nombre']]) ? $op['discord_id'] : $op['discord_nombre'];
    $pin = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    q('INSERT INTO usuarios (discord, discord_id, personaje, pin_hash, rango, estado, rol, alta) VALUES (?,?,?,?,?,?,?,?)',
      [$login, $op['discord_id'], $op['nombre_ic'], password_hash($pin, PASSWORD_DEFAULT), rangos()[0], 'activa', 'miembro', ahora()]);
    return [(int)db()->lastInsertId(), $pin];
}

/** Registra una sanción y aplica sus efectos en la web. $avisar=false cuando viene de Discord (el bot ya lo ha publicado). */
function sancion_crear(array $m, string $tipo, string $motivo, int $dias, string $por, bool $avisar = true): int {
    $hasta = $tipo === 'suspension' ? date('Y-m-d H:i:s', time() + max(1, min(365, $dias ?: 7)) * 86400) : null;
    $estado = in_array($tipo, ['suspension', 'expulsion'], true) ? 'activa' : 'registrada';
    q('INSERT INTO sanciones (usuario_id, discord_id, nombre, tipo, motivo, por, fecha, hasta, estado) VALUES (?,?,?,?,?,?,?,?,?)',
      [$m['id'] ?? null, $m['discord_id'] ?? null, $m['personaje'] ?? ($m['nombre'] ?? '¿?'), $tipo, mb_substr($motivo, 0, 1500), mb_substr($por, 0, 120), ahora(), $hasta, $estado]);
    $sid = (int)db()->lastInsertId();
    if (!empty($m['id']) && in_array($tipo, ['suspension', 'expulsion'], true) && ($m['rol'] ?? '') !== 'admin')
        q("UPDATE usuarios SET estado = 'suspendida' WHERE id = ?", [$m['id']]);
    // Desde el panel ya lo apunta mando.php; desde Discord lo apuntamos aquí
    if ($avisar) discord_encolar('sancion', ['id' => $sid]);
    else actividad('Sanción: ' . SANCION_TIPOS[$tipo], ($m['personaje'] ?? $m['nombre'] ?? '') . " · $motivo", 'discord', $por);
    return $sid;
}

/** Cierra una sanción (cumplida o revocada). Si era una suspensión y no quedan otras, reactiva la cuenta. */
function sancion_finalizar(array $sn, string $estado, string $por): void {
    q('UPDATE sanciones SET estado = ? WHERE id = ?', [$estado, $sn['id']]);
    if ($sn['usuario_id'] && in_array($sn['tipo'], ['suspension', 'expulsion'], true)
        && !valor("SELECT COUNT(*) FROM sanciones WHERE usuario_id = ? AND estado = 'activa' AND tipo IN ('suspension','expulsion')", [$sn['usuario_id']])
        && $sn['tipo'] === 'suspension')
        q("UPDATE usuarios SET estado = 'activa' WHERE id = ? AND estado = 'suspendida'", [$sn['usuario_id']]);
    actividad('Sanción ' . $estado, "#{$sn['id']} de {$sn['nombre']}", 'sistema', $por);
    discord_encolar('sancion_fin', ['id' => (int)$sn['id'], 'estado' => $estado, 'por' => $por]);
}

/** Suspensiones cuyo plazo ya ha pasado. */
function sanciones_vencidas(): void {
    foreach (filas("SELECT * FROM sanciones WHERE estado = 'activa' AND tipo = 'suspension' AND hasta IS NOT NULL AND hasta < ?", [ahora()]) as $sn)
        sancion_finalizar($sn, 'cumplida', 'Sistema');
}
