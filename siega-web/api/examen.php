<?php
/* API del examen en curso: guardar respuestas, registrar avisos y entregar. */
require_once __DIR__ . '/../inc/bootstrap.php';
$u = exigir_usuario(true, true);
if (!csrf_ok()) json_out(['error' => 'Sesión caducada, recarga la página'], 400);
$in = entrada_json();
$i = examen_en_curso((int)$u['id']);
if (!$i) {
    $ult = fila('SELECT estado FROM examen_intentos WHERE usuario_id = ? ORDER BY id DESC', [$u['id']]);
    json_out(['fin' => true, 'estado' => $ult['estado'] ?? 'entregado']);
}
$restante = fn() => max(0, strtotime($i['limite']) - time());

switch ($in['accion'] ?? '') {
    case 'responder':
        $k = (int)($in['pregunta'] ?? -1);
        $pregs = json_decode($i['preguntas'], true) ?: [];
        if (!isset($pregs[$k])) json_out(['error' => 'Respuesta no válida'], 400);
        $tipo = examen_tipo($pregs[$k]);
        if ($tipo === 'corta' || $tipo === 'larga') {
            $val = mb_substr(str_replace("\r", '', (string)($in['texto'] ?? '')), 0, $tipo === 'corta' ? EXAMEN_MAX_CORTA : EXAMEN_MAX_LARGA);
        } else {
            $val = (int)($in['opcion'] ?? -1);
            if ($val < 0 || $val >= count($pregs[$k]['opciones'] ?? [])) json_out(['error' => 'Respuesta no válida'], 400);
        }
        if (time() > strtotime($i['limite'])) json_out(['fin' => true, 'estado' => examen_cerrar($i, 'tiempo')['estado']]);
        // Se relee justo antes de guardar para no pisar otra respuesta guardada a la vez
        $r = json_decode((string)valor('SELECT respuestas FROM examen_intentos WHERE id = ?', [$i['id']]) ?: '{}', true) ?: [];
        if ($val === '') unset($r[$k]); else $r[$k] = $val;
        q('UPDATE examen_intentos SET respuestas = ? WHERE id = ?', [json_encode((object)$r), $i['id']]);
        json_out(['ok' => true, 'restante' => $restante()]);

    case 'aviso':
        $motivo = ['oculta' => 'Cambió de pestaña o minimizó', 'foco' => 'Salió de la ventana', 'pantalla' => 'Salió de pantalla completa'][$in['motivo'] ?? ''] ?? 'Cambió de pantalla';
        $avisos = (int)$i['avisos'] + 1;
        examen_log($i, "Aviso $avisos: $motivo");
        q('UPDATE examen_intentos SET avisos = ?, eventos = ? WHERE id = ?', [$avisos, $i['eventos'], $i['id']]);
        if ($avisos >= EXAMEN_MAX_AVISOS) { $i['avisos'] = $avisos; examen_cerrar($i, 'expulsado'); json_out(['fin' => true, 'estado' => 'expulsado', 'avisos' => $avisos]); }
        json_out(['ok' => true, 'avisos' => $avisos, 'max' => EXAMEN_MAX_AVISOS, 'restante' => $restante()]);

    case 'entregar':
        $f = examen_cerrar($i, time() > strtotime($i['limite']) ? 'tiempo' : 'entregado');
        json_out(['fin' => true, 'estado' => $f['estado']]);

    case 'estado':
        json_out(['ok' => true, 'restante' => $restante(), 'avisos' => (int)$i['avisos']]);

    default:
        json_out(['error' => 'Acción desconocida'], 400);
}
