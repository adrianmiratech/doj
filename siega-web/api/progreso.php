<?php
/* Guarda el progreso del miembro: dominados, último apartado leído, repaso, test y huecos. */
require_once __DIR__ . '/../inc/bootstrap.php';
$u = exigir_usuario(true);
if (!csrf_ok()) json_out(['error' => 'Sesión caducada, recarga la página'], 400);
$in = entrada_json(); $uid = (int)$u['id'];

switch ($in['accion'] ?? '') {
    case 'dominar':
        $ap = (int)($in['apartado'] ?? 0);
        if (!valor('SELECT COUNT(*) FROM apartados WHERE id = ?', [$ap])) json_out(['error' => 'No existe'], 404);
        if (!empty($in['valor'])) q('REPLACE INTO dominados (usuario_id, apartado_id) VALUES (?,?)', [$uid, $ap]);
        else q('DELETE FROM dominados WHERE usuario_id = ? AND apartado_id = ?', [$uid, $ap]);
        json_out(['ok' => true]);

    case 'leyendo':
        q('UPDATE usuarios SET ultimo_apartado = ? WHERE id = ?', [(int)($in['apartado'] ?? 0) ?: null, $uid]);
        json_out(['ok' => true]);

    case 'repaso':
        // Sistema Leitner: cajas 0-5; cada acierto sube de caja y aleja el siguiente repaso.
        $item = mb_substr((string)($in['item'] ?? ''), 0, 60);
        if (!preg_match('/^(ap|art|cod):\d+$/', $item)) json_out(['error' => 'Elemento no válido'], 400);
        $r = fila('SELECT * FROM repaso WHERE usuario_id = ? AND item = ?', [$uid, $item]);
        $caja = (int)($r['caja'] ?? 0);
        $nota = $in['nota'] ?? 'bien';            // otra | dificil | bien | facil
        $caja = match ($nota) { 'otra' => 0, 'dificil' => max(0, $caja), 'facil' => min(5, $caja + 2), default => min(5, $caja + 1) };
        $dias = max(1, [0, 1, 3, 7, 14, 30][$caja]);
        $proxima = $nota === 'otra' ? date('Y-m-d H:i:s', time() + 600) : date('Y-m-d H:i:s', strtotime("+$dias day") ?: time());
        if ($nota === 'otra') q('REPLACE INTO fallos (usuario_id, item, veces) VALUES (?,?,?)', [$uid, $item, (int)valor('SELECT veces FROM fallos WHERE usuario_id=? AND item=?', [$uid, $item]) + 1]);
        q('REPLACE INTO repaso (usuario_id, item, caja, proxima) VALUES (?,?,?,?)', [$uid, $item, $caja, $proxima]);
        json_out(['ok' => true, 'pendientes' => pendientes_repaso($uid)]);

    case 'fallo':
        $item = mb_substr((string)($in['item'] ?? ''), 0, 60);
        if ($item !== '') q('REPLACE INTO fallos (usuario_id, item, veces) VALUES (?,?,?)', [$uid, $item, (int)valor('SELECT veces FROM fallos WHERE usuario_id=? AND item=?', [$uid, $item]) + 1]);
        json_out(['ok' => true]);

    case 'intento':
        $tipo = in_array($in['tipo'] ?? '', ['test', 'huecos'], true) ? $in['tipo'] : 'test';
        $total = max(0, min(500, (int)($in['total'] ?? 0))); $ok = max(0, min($total, (int)($in['aciertos'] ?? 0)));
        if ($total) q('INSERT INTO intentos (usuario_id, tipo, total, aciertos, creada) VALUES (?,?,?,?,?)', [$uid, $tipo, $total, $ok, ahora()]);
        json_out(['ok' => true]);

    default:
        json_out(['error' => 'Acción desconocida'], 400);
}
