<?php
/* Importadores para cargar contenido de golpe desde el Panel de mando. */

/** Código Penal desde texto pegado (CSV con «;» o tabuladores, p. ej. copiado de Excel/Sheets).
 *  Columnas: capítulo ; artículo ; delito ; descripción ; multa ; meses ; gravedad */
function importar_codigo_penal(string $txt, bool $reemplazar): array {
    $filas = []; $errores = [];
    foreach (preg_split('/\R/u', trim($txt)) as $n => $l) {
        if (trim($l) === '') continue;
        $sep = str_contains($l, "\t") ? "\t" : ';';
        $c = array_map('trim', str_getcsv($l, $sep, '"', ''));
        if ($n === 0 && preg_match('/cap[ií]tulo|t[ií]tulo/iu', $c[0] ?? '') && !preg_match('/\d/', $c[1] ?? '')) continue; // cabecera
        if (count($c) < 3) { $errores[] = 'Línea ' . ($n + 1) . ': faltan columnas'; continue; }
        $num = fn($v) => (int)preg_replace('/[^\d]/', '', (string)$v);
        $filas[] = [$c[0], $c[1], $c[2], $c[3] ?? '', $num($c[4] ?? 0), $num($c[5] ?? 0), ($c[6] ?? '') !== '' ? $c[6] : 'Leve'];
    }
    if (!$filas) return [0, $errores ?: ['No se ha encontrado ninguna línea válida']];
    db()->beginTransaction();
    if ($reemplazar) q('DELETE FROM articulos');
    $o = (int)valor('SELECT COALESCE(MAX(orden),0) FROM articulos');
    foreach ($filas as $f) q('INSERT INTO articulos (capitulo, codigo, titulo, descripcion, multa, meses, gravedad, orden) VALUES (?,?,?,?,?,?,?,?)', [...$f, ++$o]);
    db()->commit();
    return [count($filas), $errores];
}

/** Temario desde texto con encabezados:
 *  # Nombre de la normativa (IC)      ← normativa nueva (IC u OOC entre paréntesis)
 *  ## 1 Título                         ← apartado de nivel 1
 *  ### 1.1 Título                      ← nivel 2   (#### → nivel 3)
 *  El texto que va debajo es el contenido del apartado. */
function importar_temario(string $txt): array {
    $norms = []; $act = null; $ap = null;
    foreach (preg_split('/\R/u', str_replace("\r", '', $txt)) as $l) {
        if (preg_match('/^#\s+(.+)$/u', $l, $m)) {
            $amb = 'IC'; $t = trim($m[1]);
            if (preg_match('/\((IC|OOC)\)\s*$/i', $t, $mm)) { $amb = strtoupper($mm[1]); $t = trim(substr($t, 0, -strlen($mm[0]))); }
            $norms[] = ['titulo' => $t, 'ambito' => $amb, 'aps' => []]; $act = count($norms) - 1; $ap = null; continue;
        }
        if (preg_match('/^(#{2,4})\s+(.+)$/u', $l, $m)) {
            if ($act === null) { $norms[] = ['titulo' => 'Sin título', 'ambito' => 'IC', 'aps' => []]; $act = 0; }
            $t = trim($m[2]); $num = null;
            if (preg_match('/^((?:Art(?:í|i)culo|Art\.)\s*)?([\d]+(?:\.[\d]+)*\.?)\s+(.+)$/iu', $t, $mm)) { $num = rtrim(($mm[1] ? 'Art. ' : '') . $mm[2], '.'); $t = $mm[3]; }
            $norms[$act]['aps'][] = ['numero' => $num, 'titulo' => $t, 'nivel' => strlen($m[1]) - 1, 'contenido' => ''];
            $ap = count($norms[$act]['aps']) - 1; continue;
        }
        if ($act !== null && $ap !== null) $norms[$act]['aps'][$ap]['contenido'] .= $l . "\n";
    }
    if (!$norms) return [0, 0];
    db()->beginTransaction();
    $on = (int)valor('SELECT COALESCE(MAX(orden),0) FROM normativas'); $na = 0;
    foreach ($norms as $n) {
        q('INSERT INTO normativas (titulo, ambito, orden) VALUES (?,?,?)', [$n['titulo'], $n['ambito'], ++$on]);
        $nid = db()->lastInsertId(); $o = 0;
        foreach ($n['aps'] as $a) { q('INSERT INTO apartados (normativa_id, numero, titulo, contenido, nivel, orden) VALUES (?,?,?,?,?,?)', [$nid, $a['numero'], $a['titulo'], trim($a['contenido']), $a['nivel'], ++$o]); $na++; }
    }
    db()->commit();
    return [count($norms), $na];
}
