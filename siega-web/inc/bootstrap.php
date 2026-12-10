<?php
/* Carga común: config, sesión, base de datos y utilidades. */
declare(strict_types=1);

const DOJ_ROOT = __DIR__ . '/..';
$GLOBALS['CFG'] = require DOJ_ROOT . '/config.php';
date_default_timezone_set('Europe/Madrid');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('doj_sesion');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

require __DIR__ . '/db.php';
require __DIR__ . '/sitio.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/sistema.php';
require __DIR__ . '/personal.php';
require __DIR__ . '/tickets.php';
require __DIR__ . '/iconos.php';
require __DIR__ . '/estudio.php';
require __DIR__ . '/buscador.php';
require __DIR__ . '/preguntas.php';
require __DIR__ . '/importar.php';
require __DIR__ . '/examenes.php';
require __DIR__ . '/layout.php';
