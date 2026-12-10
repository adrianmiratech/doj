<?php
/* Elementos de estudio comunes a repaso, test, huecos, buscador y asistente. */

/** Todas las normativas con sus apartados. */
function temario(): array {
    $norms = filas('SELECT * FROM normativas ORDER BY orden, id');
    $aps = filas('SELECT * FROM apartados ORDER BY orden, id');
    $por = [];
    foreach ($aps as $a) $por[$a['normativa_id']][] = $a;
    foreach ($norms as &$n) $n['apartados'] = $por[$n['id']] ?? [];
    return $norms;
}

/** Elementos repasables: apartados con texto (incluidos los términos jurídicos) y artículos del CP. */
function items_estudio(): array {
    $items = [];
    foreach (temario() as $n) foreach ($n['apartados'] as $a) {
        if (trim((string)$a['contenido']) === '') continue;
        $items['ap:' . $a['id']] = ['clave' => 'ap:' . $a['id'], 'grupo' => $n['titulo'], 'titulo' => trim(($a['numero'] ? $a['numero'] . ' ' : '') . $a['titulo']),
            'pregunta' => '¿Qué dice este apartado? Intenta recordarlo entero antes de mirar.', 'texto' => (string)$a['contenido'],
            'enlace' => 'manual/temario?n=' . $n['id'] . '#ap-' . $a['id']];
    }
    foreach (filas('SELECT * FROM articulos ORDER BY orden, id') as $a) {
        $items['art:' . $a['id']] = ['clave' => 'art:' . $a['id'], 'grupo' => 'Código Penal', 'titulo' => 'Art. ' . $a['codigo'] . ' · ' . $a['titulo'],
            'pregunta' => '¿Qué castiga y qué condena lleva?', 'texto' => $a['descripcion'] . "\n\n**Condena:** " . $a['meses'] . ' meses · ' . dinero((int)$a['multa']) . ' · ' . $a['gravedad'],
            'enlace' => 'manual/codigo-penal#art-' . $a['id']];
    }
    return $items;
}

function pendientes_repaso(int $uid): int {
    $total = count(items_estudio());
    $hechos = (int)valor('SELECT COUNT(*) FROM repaso WHERE usuario_id = ? AND proxima > ?', [$uid, ahora()]);
    return max(0, $total - $hechos);
}

/** Frases del temario para los huecos y el test. */
function frases_temario(): array {
    $out = [];
    foreach (temario() as $n) foreach ($n['apartados'] as $a) {
        $txt = plano($a['contenido']);
        foreach (preg_split('/(?<=[.:;])\s+|\n/u', $txt) as $f) {
            $f = trim($f, " -\t");
            if (mb_strlen($f) < 35 || mb_strlen($f) > 260) continue;
            $out[] = ['ap' => $a, 'norm' => $n, 'frase' => $f];
        }
    }
    return $out;
}

/** Elige la palabra más «importante» de una frase para taparla. */
function palabra_clave(string $f): ?string {
    $vacias = ['para','sobre','entre','desde','hasta','cuando','donde','tiene','puede','antes','después','siempre','cada','todo','toda','todos','también','porque','aunque','según','mismo','misma','otros','otras','hacer','debe','deben','solo','sólo','este','esta','estos','estas','ningún','ninguna'];
    preg_match_all('/[\p{L}\d][\p{L}\d\/-]{3,}/u', $f, $m);
    $cands = array_values(array_filter($m[0], fn($w) => !in_array(mb_strtolower($w), $vacias, true)));
    if (!$cands) return null;
    usort($cands, fn($a, $b) => (preg_match('/\d/', $b) <=> preg_match('/\d/', $a)) ?: (mb_strlen($b) <=> mb_strlen($a)));
    $top = array_slice($cands, 0, 3);
    return $top[array_rand($top)];
}
