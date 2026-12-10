<?php
/* Punto de entrada único en Vercel (vercel.json manda aquí todas las peticiones salvo /assets).
 * Hace lo mismo que .htaccess en Apache: URLs sin .php, /manual → panel y bloqueo de carpetas internas. */
$__raiz = dirname(__DIR__);
$__ruta = '/' . trim(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
if (str_contains($__ruta, '..') || preg_match('#^/(inc|data|\.git|\.vercel)(/|$)|^/config(\.example)?\.php$|^/api/vercel\.php$|^/(vercel\.json|composer\.json|LEEME\.md|README\.md|Dockerfile)$#i', $__ruta)) {
    http_response_code(403); exit('Prohibido');
}
if ($__ruta === '/manual') $__ruta = '/manual/panel';
if ($__ruta === '/') $__ruta = '/index';
$__f = null;
if (str_ends_with($__ruta, '.php') && is_file($__raiz . $__ruta)) $__f = $__ruta;
elseif (is_file($__raiz . $__ruta . '.php')) $__f = $__ruta . '.php';
elseif (is_file($__raiz . $__ruta) && !str_ends_with($__ruta, '.php')) {
    // Archivo estático fuera de /assets (raro): se sirve tal cual
    $tipos = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'ico' => 'image/x-icon', 'webp' => 'image/webp', 'txt' => 'text/plain'];
    header('Content-Type: ' . ($tipos[strtolower(pathinfo($__ruta, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($__raiz . $__ruta); exit;
}
if (!$__f) { http_response_code(404); exit('No encontrado'); }
$_SERVER['DOCUMENT_ROOT']   = $__raiz;
$_SERVER['SCRIPT_NAME']     = $_SERVER['PHP_SELF'] = $__f;
$_SERVER['SCRIPT_FILENAME'] = $__raiz . $__f;
chdir(dirname($__raiz . $__f));
unset($__ruta, $tipos);
require $__raiz . $__f;
