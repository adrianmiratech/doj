<?php
/* Descarga de una copia de seguridad (solo administración). */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = exigir_mando();
if (!es_admin($yo)) { http_response_code(403); exit('Solo administración.'); }
$f = copia_ruta((string)($_GET['f'] ?? ''));
if (!$f) { http_response_code(404); exit('No encuentro esa copia.'); }
actividad('Descargar copia de seguridad', basename($f));
header('Content-Type: application/gzip');
header('Content-Disposition: attachment; filename="' . basename($f) . '"');
header('Content-Length: ' . filesize($f));
readfile($f);
