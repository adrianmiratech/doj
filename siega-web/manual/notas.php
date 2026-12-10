<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Notas extras', 'notas');
$notas = filas('SELECT * FROM notas ORDER BY creada DESC');
?>
<div class="contenido-estrecho">
  <h1 class="h-lg titulo-pag">Notas extras</h1>
  <p class="intro">Cómo proceder en casos raros que no salen en la normativa. Las escribe la administración.</p>
  <?php if (!$notas): ?>
    <div class="panel" style="border-style:dashed;box-shadow:none"><b>Todavía no hay notas extras</b><p class="muted" style="margin:4px 0 0;font-size:14px">Cuando la administración añada alguna, aparecerá aquí.</p></div>
  <?php endif; ?>
  <?php foreach ($notas as $n): ?>
    <article class="apartado n1" id="nota-<?= (int)$n['id'] ?>">
      <div class="ruta"><?= fecha_es($n['creada']) ?></div>
      <h3><?= e($n['titulo']) ?></h3>
      <div class="texto"><?= formato((string)$n['contenido']) ?></div>
    </article>
  <?php endforeach; ?>
</div>
<?php manual_fin();
