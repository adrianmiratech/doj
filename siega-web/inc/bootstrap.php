<?php
/* Carga común: config, sesión, base de datos y utilidades. */
declare(strict_types=1);

const DOJ_ROOT = __DIR__ . '/..';
// config.php en local/hosting; en Vercel no se sube y se usa config.example.php + variables de entorno
$GLOBALS['CFG'] = require DOJ_ROOT . (is_file(DOJ_ROOT . '/config.php') ? '/config.php' : '/config.example.php');
date_default_timezone_set('Europe/Madrid');

/** HTTPS, también detrás de un proxy (Vercel, Northflank, Cloudflare…). */
function es_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
/** Vercel y similares: sin disco persistente, así que sesiones y copias van a la base de datos. */
function es_serverless(): bool { return getenv('VERCEL') !== false || getenv('DOJ_SERVERLESS') === '1'; }

// En Vercel los errores van al log, nunca a la página
if (es_serverless()) { ini_set('display_errors', '0'); ini_set('log_errors', '1'); }

require __DIR__ . '/db.php';

/** Sesiones guardadas en la base de datos (tabla «sesiones»). */
final class SesionesBD implements SessionHandlerInterface {
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false { return (string)(valor('SELECT datos FROM sesiones WHERE id = ?', [$id]) ?: ''); }
    public function write(string $id, string $data): bool {
        // Sesión vacía (visitantes, bots, buscadores): no se guarda nada
        if ($data === '') { q('DELETE FROM sesiones WHERE id = ?', [$id]); return true; }
        q('REPLACE INTO sesiones (id, datos, actualizado) VALUES (?,?,?)', [$id, $data, time()]); return true;
    }
    public function destroy(string $id): bool { q('DELETE FROM sesiones WHERE id = ?', [$id]); return true; }
    public function gc(int $max): int|false { return q('DELETE FROM sesiones WHERE actualizado < ?', [time() - $max])->rowCount(); }
}

require __DIR__ . '/sitio.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/sistema.php';
require __DIR__ . '/personal.php';
require __DIR__ . '/juzgado.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/iconos.php';
require __DIR__ . '/estudio.php';
require __DIR__ . '/buscador.php';
require __DIR__ . '/preguntas.php';
require __DIR__ . '/importar.php';
require __DIR__ . '/examenes.php';
require __DIR__ . '/layout.php';

// La sesión se abre al final: en Vercel se guarda en la base de datos y la primera conexión puede instalarla, así que todo lo demás (rangos, etc.) ya tiene que estar cargado.
if (!defined('DOJ_SIN_SESION') && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('doj_sesion');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => es_https(),
    ]);
    if (es_serverless()) { ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30)); session_set_save_handler(new SesionesBD(), true); }
    session_start();
}

