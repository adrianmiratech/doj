<?php
/* Tickets de Discord: los tipos se configuran en Panel de mando › Tickets y el bot los lee de aquí.
 * Al cerrar un ticket, el bot manda la transcripción completa, que se consulta en el panel. */

const TICKET_TIPOS_DEFECTO = [
    ['clave' => 'general',      'nombre' => 'Consulta general',               'emoji' => '❓', 'descripcion' => 'Dudas y trámites generales',          'roles' => ['Personal DOJ']],
    ['clave' => 'abogado',      'nombre' => 'Solicitar abogado',              'emoji' => '🧑‍💼', 'descripcion' => 'Necesitas un abogado de oficio',     'roles' => ['Abogacía']],
    ['clave' => 'denuncia',     'nombre' => 'Denuncia o querella',            'emoji' => '🗂️', 'descripcion' => 'Presentar una denuncia ante Fiscalía', 'roles' => ['Fiscalía']],
    ['clave' => 'antecedentes', 'nombre' => 'Cancelación de antecedentes',    'emoji' => '🧹', 'descripcion' => 'Limpiar tu historial penal',          'roles' => ['Secretaría Judicial']],
    ['clave' => 'licencias',    'nombre' => 'Licencias y permisos',           'emoji' => '🪪', 'descripcion' => 'Solicitar o renovar licencias',       'roles' => ['Secretaría Judicial']],
    ['clave' => 'queja',        'nombre' => 'Queja sobre un miembro del DOJ', 'emoji' => '📝', 'descripcion' => 'La lleva Asuntos Internos',           'roles' => ['Asuntos Internos DOJ', 'Dirección DOJ']],
    ['clave' => 'direccion',    'nombre' => 'Contactar con la dirección',     'emoji' => '👑', 'descripcion' => 'Asuntos para la dirección del DOJ',   'roles' => ['Dirección DOJ']],
];
// Estos roles ven siempre todos los tickets (además de los del tipo)
const TICKET_ROLES_SIEMPRE = ['Encargado DOJ', 'Staff DOJ', 'Administración DOJ'];

function ticket_tipos(): array {
    $t = json_decode((string)ajuste('ticket_tipos', ''), true);
    return is_array($t) && $t ? $t : TICKET_TIPOS_DEFECTO;
}
function ticket_tipo_nombre(string $clave): string {
    foreach (ticket_tipos() as $t) if ($t['clave'] === $clave) return $t['emoji'] . ' ' . $t['nombre'];
    return $clave;
}
/** Roles de Discord disponibles (los manda el bot al arrancar). */
function roles_discord(): array {
    return json_decode((string)ajuste('discord_roles', '[]'), true) ?: [];
}
function ticket_config(): array {
    return ['tipos' => ticket_tipos(), 'siempre' => TICKET_ROLES_SIEMPRE,
            'max_abiertos' => max(1, (int)ajuste('ticket_max_abiertos', '2')),
            'bienvenida' => (string)ajuste('ticket_bienvenida', 'Gracias por abrir un ticket. Cuéntanos todo lo que necesitemos saber y alguien del DOJ te atenderá lo antes posible.')];
}
function ticket_config_version(): string { return substr(md5(json_encode(ticket_config())), 0, 12); }
