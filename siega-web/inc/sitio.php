<?php
/* Textos de la web pública y listas fijas. Edítalos aquí. */

$GLOBALS['SITIO'] = [
    'hero' => [
        'kicker'  => 'San Andreas Department of Justice',
        'titulo'  => ['EL DEPARTAMENTO', 'DE JUSTICIA DE', 'SAN ANDREAS.'],
        'subtitulo' => 'Juzgamos, acusamos y defendemos. Del Tribunal de Los Santos a la sala de Sandy Shores.',
        'sedes'   => ['LOS SANTOS', 'SANDY SHORES'],
    ],
    'quienes' => [
        'titulo' => ['EL DEPARTAMENTO', 'DE JUSTICIA.'],
        'parrafos' => [
            'El DOJ garantiza que cada caso de San Andreas llega a juicio con todas las garantías: un juez imparcial, una acusación que prueba los hechos y una defensa para quien la necesite.',
            'Celebramos juicios, revisamos órdenes de registro y detención, asesoramos a las fuerzas del orden y atendemos a los ciudadanos.',
        ],
        'etiqueta' => ['TRIBUNAL', 'LOS SANTOS'],
    ],
    'sedes' => [
        ['nombre' => 'TRIBUNAL DE LOS SANTOS', 'texto' => 'Sede central. Juicios, vistas y la oficina de la Fiscalía.'],
        ['nombre' => 'JUZGADO DE SANDY SHORES', 'texto' => 'Damos servicio al norte del condado de Blaine y a Paleto Bay.'],
    ],
    'divisiones' => [
        ['area' => 'PODER JUDICIAL',      'siglas' => 'JUDICATURA',      'texto' => 'Preside los juicios y firma las órdenes judiciales.'],
        ['area' => 'ACUSACIÓN PÚBLICA',   'siglas' => 'FISCALÍA',        'texto' => 'Lleva la acusación y supervisa las investigaciones.'],
        ['area' => 'ASISTENCIA LETRADA',  'siglas' => 'DEFENSA PÚBLICA', 'texto' => 'Defiende a quien no tiene abogado propio.'],
        ['area' => 'SUPERVISIÓN INTERNA', 'siglas' => 'INSPECCIÓN',      'texto' => 'Revisa la actuación profesional de los miembros.'],
    ],
    // Galería «En servicio». Pon imágenes en assets/img/galeria/ y escribe el nombre en 'img'.
    'galeria' => [
        ['titulo' => 'APERTURA DE SESIÓN',     'img' => ''],
        ['titulo' => 'LECTURA DE CARGOS',      'img' => ''],
        ['titulo' => 'PRÁCTICA DE LA PRUEBA',  'img' => ''],
        ['titulo' => 'DECLARACIÓN DE TESTIGOS','img' => ''],
        ['titulo' => 'ALEGATOS FINALES',       'img' => ''],
        ['titulo' => 'DELIBERACIÓN',           'img' => ''],
        ['titulo' => 'LECTURA DE SENTENCIA',   'img' => ''],
    ],
    'ciudadanos' => [
        'ayuda'   => 'Indica tu nombre, tu caso y si necesitas abogado para que podamos atenderte.',
        'denuncia'=> 'Solo la dirección del DOJ lee tu denuncia. Ni el miembro denunciado ni el resto del departamento pueden verla.',
    ],
    'unete' => 'Forma parte del departamento que hace justicia en San Andreas.',
];

// Rangos POR DEFECTO (de menor a mayor). Se editan desde Panel de mando › Ajustes; esta lista solo se usa
// mientras no se hayan guardado allí. Usa siempre rangos(), no esta variable.
$GLOBALS['RANGOS'] = [
    'Pasante',
    'Agente de Sala SAPD', 'Agente SAPD', 'Subjefe SAPD', 'Jefe SAPD',
    'Notario', 'Secretario Judicial', 'Secretario Judicial Jefe',
    'Abogado en Prácticas', 'Abogado de Oficio', 'Abogado Jefe',
    'Inspector de Asuntos Internos',
    'Fiscal en Prácticas', 'Fiscal', 'Fiscal Jefe', 'Fiscal de Distrito Adjunto', 'Fiscal de Distrito',
    'Juez en Prácticas', 'Juez de Primera Instancia', 'Juez del Tribunal Superior', 'Juez del Tribunal Supremo', 'Juez Presidente del Tribunal Supremo',
    'Fiscal General Adjunto', 'Fiscal General',
];

/** Valor guardado en la tabla ajustes (Panel de mando › Ajustes). */
function ajuste(string $clave, $def = null) {
    $v = valor('SELECT valor FROM ajustes WHERE clave = ?', [$clave]);
    return $v === false || $v === null ? $def : $v;
}
function guardar_ajuste(string $clave, string $valor): void { q('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)', [$clave, $valor]); }

/** Rangos vigentes, de menor a mayor. El primero es el de las cuentas nuevas que se registran solas. */
/** Nombre del portal (Panel de mando › Ajustes). Por defecto «Gestión»: se muestra como «Gestión DOJ». */
function nombre_portal(): string { return trim((string)ajuste('nombre_portal', '')) ?: 'Gestión'; }

function rangos(): array {
    static $r = null;
    if ($r === null) { $j = json_decode((string)ajuste('rangos', ''), true); $r = is_array($j) && $j ? array_values($j) : $GLOBALS['RANGOS']; }
    return $r;
}

/** Clave privada del bot de Discord (Panel de mando › Ajustes). config.php solo sirve de valor inicial. */
function bot_token(): string { return (string)(ajuste('bot_token') ?: cfg('bot_token', '')); }

// Categorías para los checklists (filtros).
$GLOBALS['CATEGORIAS_CHECKLIST'] = ['Servicio', 'Juicios', 'Órdenes', 'Fiscalía', 'Defensa', 'Atención ciudadana'];

/** Modificadores de la calculadora de condenas (Panel de mando › Ajustes). pct: + agrava, − atenúa. aplica: ambos|prision|multa */
function calc_modificadores(): array {
    $m = json_decode((string)ajuste('calc_modificadores', ''), true);
    return is_array($m) ? $m : [
        ['nombre' => 'Reincidencia', 'pct' => 50, 'aplica' => 'ambos'],
        ['nombre' => 'Colaboración / conformidad', 'pct' => -25, 'aplica' => 'ambos'],
    ];
}

/** Código de mando vigente: el generado en Ajustes; si no hay, el de config. Vacío = acceso por código desactivado. */
function codigo_mando(): string {
    $c = (string)ajuste('codigo_mando', '');
    if ($c === '') $c = (string)cfg('codigo_mando', '');
    return $c === 'CAMBIA-ESTE-CODIGO' ? '' : $c;
}
function generar_codigo_mando(): string {
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = '';
    for ($i = 0; $i < 12; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)] . ($i % 4 === 3 && $i < 11 ? '-' : '');
    return 'DOJ-' . $c;
}
