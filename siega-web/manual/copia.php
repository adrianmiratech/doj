<?php
/* Descarga de una copia de seguridad (solo administración). */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = exigir_mando();
if (!es_admin($yo)) { http_response_code(403); exit('Solo administración.'); }
$nombre = (string)($_GET['f'] ?? '');
$gz = copia_datos($nombre);
if ($gz === null) { http_response_code(404); exit('No encuentro esa copia.'); }
actividad('Descargar copia de seguridad', $nombre);
header('Content-Type: application/gzip');
header('Content-Disposition: attachment; filename="' . $nombre . '"');
header('Content-Length: ' . strlen($gz));
echo $gz;
