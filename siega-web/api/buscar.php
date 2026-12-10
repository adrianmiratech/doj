<?php
/* Buscador global: apartados, artículos, códigos, checklists, plantillas y notas. */
require_once __DIR__ . '/../inc/bootstrap.php';
exigir_usuario(true);
json_out(buscar_manual((string)($_GET['q'] ?? ''), 12));
