<?php
/* Juzgado: agenda judicial, citaciones y sentencias públicas.
   Lo decide SOLO EL RANGO (no el rol de la cuenta): qué secciones ve cada rango y qué funciones tiene, configurable en
   Panel de mando › Ajustes › Juzgado. Por defecto todo el personal ve las tres secciones y cada trabajo tiene solo lo suyo:
     · Judicatura y Secretaría Judicial → gestionan la agenda (programan, editan, aprueban solicitudes).
     · Judicatura                       → dicta sentencias (publica, edita, firme/anulada).
     · Judicatura y Secretaría Judicial → emiten citaciones (📢・citaciones) y anotan la comparecencia.
     · Fiscalía y Abogacía              → solicitan señalamientos y recurren sentencias.
   El bot publica la agenda en 📅・agenda-judicial y las sentencias en 📃・sentencias-públicas, y edita el mismo mensaje si cambian. */

const FUNCIONES_JUZGADO = [
    // Ver cada sección (por defecto, todos los rangos)
    'agenda_ver'          => ['Ver la agenda', 'Ver la agenda judicial en el portal.', '/./u'],
    'citaciones_ver'      => ['Ver citaciones', 'Ver las citaciones en el portal.', '/./u'],
    'sentencias_ver'      => ['Ver sentencias', 'Ver el registro de sentencias en el portal.', '/./u'],
    // Funciones de cada trabajo
    'agenda_gestionar'    => ['Gestionar la agenda', 'Programar, editar y cambiar el estado de juicios y vistas; aprobar o rechazar solicitudes.', '/^(Juez|Secretari)/u'],
    'sentencias_dictar'   => ['Dictar sentencias', 'Publicar y editar sentencias; marcarlas firmes o anularlas.', '/^Juez/u'],
    'citaciones_emitir'   => ['Emitir citaciones', 'Citar a acusados, testigos y partes (aviso en Discord y por MD) y anotar si comparecieron.', '/^(Juez|Secretari)/u'],
    'agenda_solicitar'    => ['Solicitar señalamientos', 'Pedir fecha para un juicio o vista; la aprueba quien gestiona la agenda.', '/^(Fiscal|Abogado)/u'],
    'sentencias_recurrir' => ['Recurrir sentencias', 'Presentar un recurso contra una sentencia (queda como «Recurrida»).', '/^(Fiscal|Abogado)/u'],
];

const AGENDA_TIPOS = [
    'juicio' => 'Juicio oral', 'vista' => 'Vista preliminar', 'lectura' => 'Lectura de sentencia',
    'declaracion' => 'Toma de declaración', 'apelacion' => 'Apelación', 'otro' => 'Otro señalamiento',
];
// «solicitada» y «rechazada» no salen en la agenda ni en Discord: son las peticiones de fiscales y abogados
const AGENDA_ESTADOS = ['programada' => 'Programada', 'aplazada' => 'Aplazada', 'celebrada' => 'Celebrada', 'cancelada' => 'Cancelada',
                        'solicitada' => 'Solicitada', 'rechazada' => 'Rechazada'];
const SENTENCIA_FALLOS = [
    'condenatoria' => 'Condenatoria', 'absolutoria' => 'Absolutoria', 'parcial' => 'Parcialmente condenatoria',
    'sobreseimiento' => 'Sobreseimiento', 'otro' => 'Otra resolución',
];
const SENTENCIA_ESTADOS = ['firme' => 'Firme', 'recurrida' => 'Recurrida', 'anulada' => 'Anulada'];
const CITACION_CALIDADES = ['acusado' => 'Acusado', 'testigo' => 'Testigo', 'perito' => 'Perito', 'victima' => 'Víctima / denunciante',
                             'parte' => 'Parte', 'agente' => 'Agente', 'otro' => 'Otro'];
const CITACION_ESTADOS = ['emitida' => 'Emitida', 'comparecio' => 'Compareció', 'no_comparecio' => 'No compareció', 'anulada' => 'Anulada'];
const SALAS_JUZGADO = ['Tribunal Supremo', 'Sala 1 · Tribunal Superior', 'Sala 2 · Tribunal Superior', 'Juzgado de Primera Instancia'];

/** Rangos con una función del juzgado (Ajustes). Sin configurar, los del trabajo que le corresponde. */
function rangos_permiso(string $funcion): array {
    $v = json_decode((string)ajuste("permiso_$funcion", ''), true);
    if (is_array($v)) return array_values(array_filter($v, 'is_string'));
    $patron = FUNCIONES_JUZGADO[$funcion][2] ?? '/^$/';
    return array_values(array_filter(rangos(), fn($r) => preg_match($patron, $r)));
}

/** ¿Tiene el usuario esta función (o puede ver esta sección)? Depende solo de su rango. */
function puede_gestionar(string $funcion, ?array $u = null): bool {
    $u ??= usuario();
    return $u && $u['estado'] === 'activa' && in_array($u['rango'], rangos_permiso($funcion), true);
}

/** Corta la página si el rango no puede ver la sección. */
function exigir_ver_juzgado(string $seccion, array $u): void {
    if (puede_gestionar("{$seccion}_ver", $u)) return;
    http_response_code(403); ?>
    <div class="panel"><h1 class="h-md" style="margin-top:0">Sin acceso</h1><p>Tu rango (<?= e($u['rango']) ?>) no tiene acceso a esta sección. Si crees que debería, habla con la administración.</p></div>
    <?php manual_fin(); exit;
}

/** Papel del usuario en un juicio cuando lo solicita: fiscal o defensa (según su rango). */
function papel_juzgado(array $u): string {
    return preg_match('/^Abogado/u', $u['rango']) ? 'defensa' : 'fiscal';
}

/** Personal por trabajo, para autocompletar juez / fiscal / defensa. */
function personal_juzgado(string $patron): array {
    return array_column(array_filter(filas("SELECT personaje, rango FROM usuarios WHERE estado = 'activa' ORDER BY personaje"),
        fn($m) => preg_match($patron, (string)$m['rango'])), 'personaje');
}

/** Datos completos para el bot. */
function ficha_agenda(array $a): array {
    return $a + ['tipo_txt' => AGENDA_TIPOS[$a['tipo']] ?? $a['tipo'], 'estado_txt' => AGENDA_ESTADOS[$a['estado']] ?? $a['estado'], 'ts' => strtotime($a['fecha']) ?: null];
}
function ficha_sentencia(array $s): array {
    return $s + ['fallo_txt' => SENTENCIA_FALLOS[$s['fallo']] ?? $s['fallo'], 'estado_txt' => SENTENCIA_ESTADOS[$s['estado']] ?? $s['estado'], 'ts' => strtotime($s['fecha']) ?: null];
}

function ficha_citacion(array $c): array {
    return $c + ['calidad_txt' => CITACION_CALIDADES[$c['calidad']] ?? $c['calidad'], 'estado_txt' => CITACION_ESTADOS[$c['estado']] ?? $c['estado'], 'ts' => strtotime($c['fecha']) ?: null];
}

/** ID de Discord a partir de «<@123…>», «@123…» o el número tal cual. */
function discord_id_de(string $t): ?string { return preg_match('/(\d{15,25})/', $t, $m) ? $m[1] : null; }

/** Fecha y hora en español: «lun 14/12/2026 · 18:30». */
function fecha_hora_es(?string $f): string {
    if (!$f || !($t = strtotime($f))) return '—';
    return ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'][(int)date('w', $t)] . ' ' . date('d/m/Y · H:i', $t);
}

/** MD por Discord a una cuenta (si la tiene vinculada). */
function md_juzgado(?int $usuarioId, string $titulo, string $texto, string $enlace): void {
    $u = $usuarioId ? fila('SELECT discord_id FROM usuarios WHERE id = ?', [$usuarioId]) : null;
    if (!empty($u['discord_id'])) discord_encolar('md_juzgado', ['discord_id' => $u['discord_id'], 'titulo' => $titulo, 'texto' => $texto, 'enlace' => $enlace]);
}
