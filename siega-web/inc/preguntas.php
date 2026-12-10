<?php
/* Genera automáticamente el banco de preguntas del test a partir del contenido. */

function mezclar_opciones(string $correcta, array $distractores, int $n = 4): array {
    $d = array_values(array_unique(array_filter($distractores, fn($x) => $x !== '' && $x !== $correcta)));
    shuffle($d);
    $ops = array_merge([$correcta], array_slice($d, 0, $n - 1));
    shuffle($ops);
    return ['opciones' => $ops, 'correcta' => array_search($correcta, $ops, true)];
}

function banco_preguntas(): array {
    $b = [];
    $frases = frases_temario();
    $titulos = [];
    foreach (temario() as $n) foreach ($n['apartados'] as $a) $titulos[$n['id']][] = trim($a['numero'] . ' ' . $a['titulo']);
    $todosTitulos = array_merge(...array_values($titulos ?: [[]]));
    $palabras = [];
    foreach ($frases as $f) { preg_match_all('/[\p{L}\d][\p{L}\d\/-]{4,}/u', $f['frase'], $m); $palabras = array_merge($palabras, $m[0]); }

    foreach ($frases as $f) {
        $tit = trim($f['ap']['numero'] . ' ' . $f['ap']['titulo']);
        $clave = 'ap:' . $f['ap']['id'];
        // 1) ¿De qué apartado es esta frase?
        $mismo = array_diff($titulos[$f['norm']['id']] ?? [], [$tit]);
        $dist = count($mismo) >= 3 ? $mismo : array_merge($mismo, $todosTitulos);
        if (count(array_unique($dist)) >= 2) $b[] = ['grupo' => $f['norm']['titulo'], 'clave' => $clave, 'tipo' => 'proc',
            'pregunta' => '¿En qué apartado se dice esto?', 'cita' => $f['frase'], 'literal' => $tit . ': ' . $f['frase']] + mezclar_opciones($tit, $dist);
        // 2) Completa la frase
        $w = palabra_clave($f['frase']);
        if ($w) {
            $parecidas = array_filter($palabras, fn($x) => mb_strtolower($x) !== mb_strtolower($w) && abs(mb_strlen($x) - mb_strlen($w)) <= 3 && (bool)preg_match('/\d/', $x) === (bool)preg_match('/\d/', $w));
            if (count(array_unique($parecidas)) >= 3) $b[] = ['grupo' => $f['norm']['titulo'], 'clave' => $clave, 'tipo' => 'proc',
                'pregunta' => '¿Qué palabra falta?', 'cita' => preg_replace('/' . preg_quote($w, '/') . '/u', '_____', $f['frase'], 1), 'literal' => $tit . ': ' . $f['frase']] + mezclar_opciones($w, $parecidas);
        }
    }
    $arts = filas('SELECT * FROM articulos');
    $cond = fn($a) => $a['meses'] . ' meses · ' . dinero((int)$a['multa']);
    foreach ($arts as $a) {
        $clave = 'art:' . $a['id']; $lit = "Art. {$a['codigo']} {$a['titulo']}: {$a['descripcion']} (" . $cond($a) . ')';
        $otras = array_map($cond, array_filter($arts, fn($x) => $x['id'] !== $a['id']));
        // Si hay pocos artículos, inventa condenas cercanas
        foreach ([[-5, -500], [5, 500], [10, 1000]] as [$dm, $df]) $otras[] = max(0, $a['meses'] + $dm) . ' meses · ' . dinero(max(0, (int)$a['multa'] + $df));
        $b[] = ['grupo' => 'Código Penal', 'clave' => $clave, 'tipo' => 'cp', 'pregunta' => '¿Qué condena tiene este delito?', 'cita' => "Art. {$a['codigo']} · {$a['titulo']}", 'literal' => $lit] + mezclar_opciones($cond($a), $otras);
        if (count($arts) >= 4 && trim((string)$a['descripcion']) !== '') {
            $b[] = ['grupo' => 'Código Penal', 'clave' => $clave, 'tipo' => 'cp', 'pregunta' => '¿Qué artículo castiga esto?', 'cita' => $a['descripcion'], 'literal' => $lit]
                + mezclar_opciones("{$a['codigo']} · {$a['titulo']}", array_map(fn($x) => "{$x['codigo']} · {$x['titulo']}", $arts));
        }
    }
    // Los términos jurídicos están en el temario: salen con las preguntas de apartados
    return array_values(array_filter($b, fn($q) => count($q['opciones']) >= 2));
}
