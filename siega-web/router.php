<?php
/* Solo para probar en local:  php -S localhost:8000 router.php
 * (En el hosting con Apache se usa .htaccess y este archivo no hace falta.) */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(inc|data)(/|$)|^/config\.php#', $path)) { http_response_code(403); exit('Prohibido'); }
if ($path === '/manual' || $path === '/manual/') $path = '/manual/panel';
$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) return false;           // archivos estáticos
if (is_file($file . '.php')) { $_SERVER['SCRIPT_NAME'] = $path . '.php'; require $file . '.php'; return true; }
if ($path === '/' ) { require __DIR__ . '/index.php'; return true; }
http_response_code(404); echo 'No encontrado';
