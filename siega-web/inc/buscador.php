<?php
/* Motor de búsqueda sencillo por palabras (sin acentos), compartido por el buscador y el asistente. */

function puntuar(string $texto, array $palabras, string $titulo = ''): float {
    $t = normaliza($texto); $ti = normaliza($titulo); $p = 0;
    foreach ($palabras as $w) {
        if ($w === '') continue;
        if (str_contains($ti, $w)) $p += 5;
        $p += min(4, substr_count($t, $w));
    }
    return $p;
}

function buscar_manual(string $q, int $limite = 10, bool $conTexto = false): array {
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $palabras = array_values(array_filter(array_map(fn($w) => trim($w, '.-'), preg_split('/\s+/', preg_replace('/[^\p{L}\d.\-]+/u', ' ', normaliza($q)))), fn($w) => mb_strlen($w) >= 2));
    $vacias = ['de','la','el','en','que','los','las','un','una','por','con','se','del','al','es','como','para','lo','si','me','mi','y','o','a','hay','qué','cual','cuál','cuanto','cuánto','cómo'];
    $palabras = array_values(array_filter($palabras, fn($w) => !in_array($w, $vacias, true))) ?: $palabras;
    $res = [];
    foreach (temario() as $n) foreach ($n['apartados'] as $a) {
        $tit = trim(($a['numero'] ? $a['numero'] . ' ' : '') . $a['titulo']);
        $s = puntuar($a['titulo'] . ' ' . $a['contenido'], $palabras, $tit);
        if ($s > 0) $res[] = ['tipo' => $n['titulo'], 'titulo' => $tit, 'enlace' => 'manual/temario?n=' . $n['id'] . '#ap-' . $a['id'], 'score' => $s, 'texto' => plano($a['contenido'])];
    }
    foreach (filas('SELECT * FROM articulos') as $a) {
        $tit = 'Art. ' . $a['codigo'] . ' · ' . $a['titulo'];
        $s = puntuar($a['codigo'] . ' ' . $a['titulo'] . ' ' . $a['descripcion'] . ' ' . $a['capitulo'], $palabras, $a['codigo'] . ' ' . $a['titulo']);
        if ($s > 0) $res[] = ['tipo' => 'Código Penal', 'titulo' => $tit, 'extra' => $a['meses'] . ' meses · ' . dinero((int)$a['multa']), 'enlace' => 'manual/codigo-penal#art-' . $a['id'], 'score' => $s + 1,
            'texto' => "{$a['descripcion']} Condena: {$a['meses']} meses y {$a['multa']} \$ de multa ({$a['gravedad']}, {$a['capitulo']})."];
    }
    foreach (filas('SELECT * FROM checklists') as $c) {
        $pasos = implode(' ', json_decode($c['pasos'] ?: '[]', true) ?: []);
        $s = puntuar($c['titulo'] . ' ' . $pasos, $palabras, $c['titulo']);
        if ($s > 0) $res[] = ['tipo' => 'Checklist · ' . $c['categoria'], 'titulo' => $c['titulo'], 'enlace' => 'manual/checklists#chk-' . $c['id'], 'score' => $s * .8, 'texto' => $pasos];
    }
    foreach (filas('SELECT * FROM plantillas') as $p) {
        $s = puntuar($p['titulo'] . ' ' . $p['descripcion'], $palabras, $p['titulo']);
        if ($s > 0) $res[] = ['tipo' => 'Plantilla', 'titulo' => $p['titulo'], 'enlace' => 'manual/plantillas#pl-' . $p['id'], 'score' => $s * .8, 'texto' => (string)$p['descripcion']];
    }
    foreach (filas('SELECT * FROM notas') as $nn) {
        $s = puntuar($nn['titulo'] . ' ' . $nn['contenido'], $palabras, $nn['titulo']);
        if ($s > 0) $res[] = ['tipo' => 'Nota extra', 'titulo' => $nn['titulo'], 'enlace' => 'manual/notas#nota-' . $nn['id'], 'score' => $s, 'texto' => plano($nn['contenido'])];
    }
    usort($res, fn($a, $b) => $b['score'] <=> $a['score']);
    $res = array_slice($res, 0, $limite);
    if (!$conTexto) foreach ($res as &$r) unset($r['texto'], $r['score']);
    return $res;
}
