<?php
/* Asistente del manual. Con clave de Anthropic responde con IA usando solo el manual;
 * sin clave, devuelve los apartados más parecidos a la pregunta. */
require_once __DIR__ . '/../inc/bootstrap.php';
exigir_usuario(true);
if (!csrf_ok()) json_out(['error' => 'Sesión caducada, recarga la página'], 400);

// Límite sencillo: 20 preguntas cada 10 minutos por sesión.
$_SESSION['asis'] = array_values(array_filter($_SESSION['asis'] ?? [], fn($t) => $t > time() - 600));
if (count($_SESSION['asis']) >= 20) json_out(['error' => 'Has hecho muchas preguntas seguidas. Espera unos minutos.'], 429);
$_SESSION['asis'][] = time();

$in = entrada_json();
$pregunta = mb_substr(trim((string)($in['pregunta'] ?? '')), 0, 500);
if ($pregunta === '') json_out(['error' => 'Escribe una pregunta'], 400);

$hits = buscar_manual($pregunta, 8, true);
$fuentes = array_map(fn($h) => ['titulo' => $h['titulo'], 'enlace' => $h['enlace']], array_slice($hits, 0, 3));

$clave = (string)cfg('anthropic_key');
if ($clave === '') {
    if (!$hits) json_out(['respuesta' => 'No encuentro nada sobre eso en la normativa. Prueba con otras palabras o consúltalo con un superior.', 'fuentes' => []]);
    $txt = "Esto es lo que dice la normativa:\n";
    foreach (array_slice($hits, 0, 3) as $h) {
        $cuerpo = mb_strimwidth($h['texto'], 0, 260, '…');
        $txt .= "\n• " . (str_contains($cuerpo, $h['titulo']) || str_starts_with($cuerpo, explode(' · ', $h['titulo'])[0]) ? $cuerpo : $h['titulo'] . ': ' . $cuerpo);
    }
    json_out(['respuesta' => $txt, 'fuentes' => $fuentes]);
}

$contexto = '';
foreach ($hits as $i => $h) $contexto .= '[' . ($i + 1) . '] ' . $h['tipo'] . ' › ' . $h['titulo'] . "\n" . mb_substr($h['texto'], 0, 1800) . "\n\n";
$sistema = 'Eres el asistente de la normativa interna del ' . cfg('nombre_largo') . ' (' . cfg('siglas') . ') en el servidor de roleplay ' . cfg('servidor') . '. '
    . 'Responde en español, breve y directo, usando SOLO los fragmentos de la normativa que se te dan. Cita el apartado o artículo. '
    . 'Si la respuesta no está en los fragmentos, dilo y recomienda consultarlo con un superior. No inventes artículos, condenas ni multas. '
    . "Texto plano, sin markdown.\n\nFRAGMENTOS DEL MANUAL:\n" . ($contexto ?: '(ninguno encontrado)');

$mensajes = [];
foreach (array_slice((array)($in['historial'] ?? []), -6) as $m) {
    $rol = ($m['rol'] ?? '') === 'user' ? 'user' : 'assistant';
    $t = mb_substr(trim((string)($m['texto'] ?? '')), 0, 1500);
    if ($t === '') continue;
    if ($mensajes && end($mensajes)['role'] === $rol) continue;
    if (!$mensajes && $rol !== 'user') continue;
    $mensajes[] = ['role' => $rol, 'content' => $t];
}
if ($mensajes && end($mensajes)['role'] === 'user') array_pop($mensajes);
$mensajes[] = ['role' => 'user', 'content' => $pregunta];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $clave, 'anthropic-version: 2023-06-01'],
    CURLOPT_POSTFIELDS => json_encode(['model' => cfg('anthropic_model'), 'max_tokens' => 600, 'system' => $sistema, 'messages' => $mensajes], JSON_UNESCAPED_UNICODE),
]);
$raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
$j = json_decode((string)$raw, true);
if ($code !== 200 || empty($j['content'][0]['text'])) {
    $txt = $hits ? "El asistente IA no responde ahora mismo. Mira estos apartados:\n\n" . implode("\n", array_map(fn($h) => '• ' . $h['titulo'], array_slice($hits, 0, 3))) : 'El asistente no responde ahora mismo. Inténtalo en un rato.';
    json_out(['respuesta' => $txt, 'fuentes' => $fuentes]);
}
json_out(['respuesta' => trim($j['content'][0]['text']), 'fuentes' => $fuentes]);
