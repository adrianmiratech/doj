<?php
/* Ya no hace falta instalar: la base de datos se crea y se actualiza sola al abrir la web.
 * Este archivo solo comprueba que todo está bien. Puedes borrarlo. */
require __DIR__ . '/inc/bootstrap.php';
db();
$n = (int)valor('SELECT COUNT(*) FROM usuarios');
$msg = "Base de datos lista (versión " . ESQUEMA_VERSION . "). Cuentas: $n.";
if (PHP_SAPI === 'cli') { echo $msg, "\n"; exit; }
echo '<!doctype html><meta charset="utf-8"><title>DOJ</title><body style="font-family:system-ui;max-width:640px;margin:60px auto">'
   . '<h1>Todo listo</h1><p>' . e($msg) . '</p><p><a href="' . e(url('manual/entrar')) . '">Ir al manual</a></p>';
