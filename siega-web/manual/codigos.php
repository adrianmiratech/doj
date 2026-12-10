<?php
/* Antigua página de «Códigos y términos». Los códigos de radio no se usan en el DOJ
 * y los términos jurídicos están ahora en el temario: se redirige allí. */
require_once __DIR__ . '/../inc/bootstrap.php';
exigir_usuario();
$nid = (int)valor("SELECT id FROM normativas WHERE titulo = 'Términos jurídicos' ORDER BY id LIMIT 1");
redirigir('manual/temario' . ($nid ? '?n=' . $nid : ''));
