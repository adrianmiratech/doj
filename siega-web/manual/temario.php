<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Procedimientos', 'temario');
$tem = temario();
$dom = array_map('intval', array_column(filas('SELECT apartado_id FROM dominados WHERE usuario_id = ?', [$u['id']]), 'apartado_id'));
$sel = (int)($_GET['n'] ?? 0);
$actual = null;
foreach ($tem as $n) if ((int)$n['id'] === $sel) $actual = $n;
if (!$actual && $u['ultimo_apartado']) foreach ($tem as $n) if (in_array((int)$u['ultimo_apartado'], array_map('intval', array_column($n['apartados'], 'id')), true)) $actual = $n;
$actual ??= $tem[0] ?? null;
if (!$actual): ?>
  <div class="panel"><h1 class="h-md">Todavía no hay temario</h1><p>Un mando puede añadirlo desde el Panel de mando.</p></div>
<?php manual_fin(); exit; endif;
$ids = array_map('intval', array_column($actual['apartados'], 'id'));
$nDom = count(array_intersect($ids, $dom)); $tot = count($ids);
// Para la «ruta» de cada apartado (apartado padre)
$padre = []; $ultimoN1 = null;
foreach ($actual['apartados'] as $a) { if ((int)$a['nivel'] === 1) $ultimoN1 = $a; else $padre[$a['id']] = $ultimoN1; }
?>
<div class="temario">
  <nav class="indice" aria-label="Índice">
    <span class="mono">Índice</span>
    <?php foreach ($actual['apartados'] as $a): ?>
      <a href="#ap-<?= (int)$a['id'] ?>" data-ind="<?= (int)$a['id'] ?>" class="n<?= min(3, (int)$a['nivel']) ?><?= in_array((int)$a['id'], $dom, true) ? ' dom' : '' ?>"><?= e(trim($a['numero'] . ' ' . $a['titulo'])) ?></a>
    <?php endforeach; ?>
  </nav>
  <div>
    <div class="pestanas">
      <?php foreach ($tem as $n): ?><a class="chip<?= $n['id'] === $actual['id'] ? ' activo' : '' ?>" href="?n=<?= (int)$n['id'] ?>"><?= e($n['titulo']) ?></a><?php endforeach; ?>
      <a class="chip" href="<?= e(url('manual/codigo-penal')) ?>">Código Penal</a>
    </div>
    <label class="interruptor"><input type="checkbox" id="memoria"><span class="pista"></span> Modo memoria: tapa el texto para intentar recordarlo</label>
    <p class="mono" style="margin:18px 0 4px"><?= e($actual['ambito']) ?> · <span id="cuenta-dom"><?= $nDom ?></span>/<?= $tot ?> dominadas</p>
    <h1 class="h-lg titulo-pag" style="font-size:clamp(32px,3.4vw,48px)"><?= e($actual['titulo']) ?></h1>
    <div class="barra-prog"><span id="barra-dom" style="width:<?= $tot ? round($nDom * 100 / $tot) : 0 ?>%"></span></div>
    <div id="apartados" data-total="<?= $tot ?>">
      <?php foreach ($actual['apartados'] as $a): $d = in_array((int)$a['id'], $dom, true); $p = $padre[$a['id']] ?? null; ?>
      <article class="apartado n<?= min(3, (int)$a['nivel']) ?>" id="ap-<?= (int)$a['id'] ?>" data-id="<?= (int)$a['id'] ?>">
        <?php if ($p): ?><div class="ruta"><?= e(trim($p['numero'] . ' ' . $p['titulo'])) ?></div><?php endif; ?>
        <div class="apartado-cab">
          <h3><?= e(trim($a['numero'] . ' ' . $a['titulo'])) ?></h3>
          <?php if (trim((string)$a['contenido']) !== ''): ?>
          <button type="button" class="btn-dom<?= $d ? ' si' : '' ?>" data-dom="<?= (int)$a['id'] ?>" aria-pressed="<?= $d ? 'true' : 'false' ?>"><?= $d ? '✓ Dominado' : 'Marcar dominado' ?></button>
          <?php endif; ?>
        </div>
        <?php if (trim((string)$a['contenido']) !== ''): ?><div class="texto"><?= formato($a['contenido']) ?></div><?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const { api } = window.DOJ, cont = document.getElementById('apartados');
  // Dominados
  cont.addEventListener('click', async ev => {
    const b = ev.target.closest('[data-dom]'); if (!b) return;
    const v = !b.classList.contains('si');
    b.classList.toggle('si', v); b.textContent = v ? '✓ Dominado' : 'Marcar dominado'; b.setAttribute('aria-pressed', v);
    document.querySelector(`[data-ind="${b.dataset.dom}"]`)?.classList.toggle('dom', v);
    const n = cont.querySelectorAll('.btn-dom.si').length, t = +cont.dataset.total;
    document.getElementById('cuenta-dom').textContent = n;
    document.getElementById('barra-dom').style.width = (t ? Math.round(n * 100 / t) : 0) + '%';
    try { await api('progreso', { accion: 'dominar', apartado: +b.dataset.dom, valor: v }); } catch (e) { alert(e.message); }
  });
  // Modo memoria
  const mem = document.getElementById('memoria');
  try { mem.checked = localStorage.getItem('doj-memoria') === '1'; } catch {}
  const aplicar = () => { document.body.classList.toggle('modo-memoria', mem.checked); document.querySelectorAll('.texto.visto').forEach(t => t.classList.remove('visto')); try { localStorage.setItem('doj-memoria', mem.checked ? '1' : '0'); } catch {} };
  mem.addEventListener('change', aplicar); aplicar();
  cont.addEventListener('click', ev => { const t = ev.target.closest('.texto'); if (t && document.body.classList.contains('modo-memoria')) t.classList.add('visto'); });
  // Índice activo + «te quedaste en»
  let ultimo = 0, timer;
  const obs = new IntersectionObserver(ents => {
    ents.forEach(en => {
      if (!en.isIntersecting) return;
      const id = en.target.dataset.id;
      document.querySelectorAll('.indice a').forEach(a => a.classList.toggle('actual', a.dataset.ind === id));
      if (id !== ultimo) { ultimo = id; clearTimeout(timer); timer = setTimeout(() => api('progreso', { accion: 'leyendo', apartado: +id }).catch(() => {}), 1500); }
    });
  }, { rootMargin: '-80px 0px -65% 0px' });
  cont.querySelectorAll('.apartado').forEach(a => obs.observe(a));
});
</script>
<?php manual_fin();
