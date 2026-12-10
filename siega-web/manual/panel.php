<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Panel del miembro', 'panel');
$uid = (int)$u['id'];
$tem = temario();
$dom = array_column(filas('SELECT apartado_id FROM dominados WHERE usuario_id = ?', [$uid]), 'apartado_id');
$ultimo = $u['ultimo_apartado'] ? fila('SELECT a.*, n.titulo AS norma FROM apartados a JOIN normativas n ON n.id = a.normativa_id WHERE a.id = ?', [$u['ultimo_apartado']]) : null;
$nAp = array_sum(array_map(fn($n) => count($n['apartados']), $tem));
$nArt = (int)valor('SELECT COUNT(*) FROM articulos');
$nChk = (int)valor('SELECT COUNT(*) FROM checklists');
$nPl = (int)valor('SELECT COUNT(*) FROM plantillas');
$cats = filas('SELECT categoria, COUNT(*) n FROM checklists GROUP BY categoria');
$notas = filas('SELECT * FROM notas ORDER BY creada DESC LIMIT 3');
$acierto = fila('SELECT SUM(aciertos) a, SUM(total) t FROM intentos WHERE usuario_id = ?', [$uid]);
$pctAcierto = ($acierto && $acierto['t']) ? round($acierto['a'] * 100 / $acierto['t']) . '%' : '—';
$apellido = preg_split('/\s+/', trim($u['personaje'])); $apellido = end($apellido);
?>
<section class="bienvenida">
  <div>
    <span class="tag tag-acento"><?= e($u['rango']) ?> · @<?= e($u['discord']) ?></span>
    <h1 class="h-lg">Buenas, <?= e($u['rango']) ?> <?= e($apellido) ?></h1>
    <?php if ($ultimo): ?>
      <p>Te quedaste en <mark><?= e($ultimo['norma']) ?> › <?= e(trim($ultimo['numero'] . ' ' . $ultimo['titulo'])) ?></mark>.</p>
    <?php else: ?>
      <p>Empieza por el temario y marca como dominado lo que ya te sepas.</p>
    <?php endif; ?>
    <div class="botonera">
      <a class="btn btn-titulo" href="<?= e(url($ultimo ? 'manual/temario?n=' . $ultimo['normativa_id'] . '#ap-' . $ultimo['id'] : 'manual/temario')) ?>"><?= $ultimo ? 'Seguir leyendo' : 'Empezar' ?> →</a>
      <a class="btn btn-gris btn-titulo" href="<?= e(url('manual/codigo-penal')) ?>">Calculadora de condenas</a>
    </div>
  </div>
  <div class="busca-caja">
    <span class="etq">Buscar en la normativa</span>
    <form onsubmit="event.preventDefault();const i=document.querySelector('[data-buscador] input');i.value=this.q.value;i.dispatchEvent(new Event('input'));i.focus()">
      <input name="q" placeholder="Procedimiento, artículo o código…" aria-label="Buscar"><button class="btn btn-sm btn-titulo" type="submit">Buscar</button>
    </form>
    <small><b><?= $nAp ?></b> apartados · <b><?= $nArt ?></b> artículos · <b><?= $nChk ?></b> checklists · <b><?= $nPl ?></b> plantillas</small>
  </div>
</section>

<section class="panel">
  <div class="panel-cab"><h2 class="h-sm">A mano en servicio</h2></div>
  <div class="accesos">
    <?php foreach ([['Procedimientos','libro','temario'],['Código Penal','balanza','codigo-penal'],['Checklist','check','checklists'],['Test','test','test'],['Plantillas','plantilla','plantillas']] as [$t, $i, $l]): ?>
      <a class="acceso" href="<?= e(url('manual/' . $l)) ?>"><span class="i"><?= icono($i) ?></span><?= e($t) ?></a>
    <?php endforeach; ?>
  </div>
</section>

<div class="rejilla-2">
  <div>
    <section class="panel">
      <div class="panel-cab"><h2 class="h-sm">Procedimientos</h2><a href="<?= e(url('manual/temario')) ?>">Abrir los procedimientos</a></div>
      <div class="lista-normativas">
        <?php foreach ($tem as $n): $tot = count($n['apartados']); $d = count(array_intersect(array_column($n['apartados'], 'id'), $dom)); ?>
          <a class="item-norm" href="<?= e(url('manual/temario?n=' . $n['id'])) ?>"><span><b><?= e($n['titulo']) ?></b><small><?= e($n['ambito']) ?> · <?= $tot ?> apartados<?= $d ? " · $d dominados" : '' ?></small></span>→</a>
        <?php endforeach; ?>
        <a class="item-norm" href="<?= e(url('manual/codigo-penal')) ?>"><span><b>Código Penal</b><small>IC · <?= $nArt ?> artículos</small></span>→</a>
      </div>
    </section>
    <section class="panel">
      <div class="panel-cab"><h2 class="h-sm">Checklist por situación</h2><a href="<?= e(url('manual/checklists')) ?>">Ver todas</a></div>
      <div class="cats">
        <?php foreach ($cats as $c): ?><a class="cat" href="<?= e(url('manual/checklists?c=' . rawurlencode($c['categoria']))) ?>"><?= e($c['categoria']) ?><span><?= (int)$c['n'] ?></span></a><?php endforeach; ?>
      </div>
    </section>
  </div>
  <div>
    <section class="panel">
      <div class="panel-cab"><h2 class="h-sm">Notas extras</h2><a href="<?= e(url('manual/notas')) ?>">Ver todas</a></div>
      <?php if (!$notas): ?><p class="muted" style="font-size:14px">Todavía no hay notas. Aquí salen los casos que no cubre la normativa.</p><?php endif; ?>
      <?php foreach ($notas as $nn): ?><a class="item-norm" style="margin-bottom:8px" href="<?= e(url('manual/notas#nota-' . $nn['id'])) ?>"><span><b><?= e($nn['titulo']) ?></b><small><?= fecha_es($nn['creada']) ?></small></span>→</a><?php endforeach; ?>
    </section>
    <section class="panel">
      <div class="panel-cab"><h2 class="h-sm">Herramientas</h2></div>
      <div class="herramientas" style="grid-template-columns:1fr">
        <a class="herr" href="<?= e(url('manual/repaso')) ?>">Repaso <span class="v"><?= pendientes_repaso($uid) ?></span></a>
        <a class="herr" href="<?= e(url('manual/test')) ?>">Test <span class="v"><?= $pctAcierto ?></span></a>
        <a class="herr" href="<?= e(url('manual/huecos')) ?>">Huecos <span>→</span></a>
      </div>
    </section>
  </div>
</div>
<?php manual_fin();
