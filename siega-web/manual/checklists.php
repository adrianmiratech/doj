<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Checklist procedimientos', 'checklists');
$lista = filas('SELECT * FROM checklists ORDER BY orden, id');
$porCat = [];
foreach ($lista as $c) $porCat[$c['categoria']][] = $c;
$cats = array_keys($porCat);
?>
<div style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
  <div>
    <h1 class="h-lg titulo-pag">Checklist procedimientos</h1>
    <p class="intro">Los pasos de cada procedimiento, resumidos de la normativa para seguirlos en servicio. Ve marcando lo que hagas: se queda guardado en este dispositivo.</p>
  </div>
  <button class="btn btn-sm btn-titulo" type="button" id="reiniciar-todas">↺ Reiniciar todas</button>
</div>
<input class="inp" id="filtro" placeholder="Código o nombre: registro, juicio, defensa…" style="max-width:420px;margin-bottom:12px">
<div class="pestanas">
  <button class="chip activo" data-cat="">Todos</button>
  <?php foreach ($cats as $c): ?><button class="chip" data-cat="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
</div>
<?php if (!$lista): ?><div class="panel">Todavía no hay checklists.</div><?php endif; ?>
<?php foreach ($porCat as $cat => $items): ?>
<section data-seccion="<?= e($cat) ?>">
  <h2 class="cat-titulo"><?= e($cat) ?></h2>
  <div class="checklists">
    <?php foreach ($items as $c): $pasos = json_decode($c['pasos'] ?: '[]', true) ?: []; ?>
    <article class="checklist" id="chk-<?= (int)$c['id'] ?>" data-chk="<?= (int)$c['id'] ?>" data-txt="<?= e(normaliza($c['codigo'] . ' ' . $c['titulo'] . ' ' . implode(' ', $pasos))) ?>">
      <div class="checklist-cab">
        <?php if ($c['codigo']): ?><span class="tag"><?= e($c['codigo']) ?></span><?php endif; ?>
        <h3><?= e($c['titulo']) ?></h3>
        <span class="cuenta"><span data-n>0</span>/<?= count($pasos) ?></span>
      </div>
      <?php foreach ($pasos as $i => $p): ?>
        <label class="paso"><input type="checkbox" data-paso="<?= $i ?>"><span><?= e($p) ?></span></label>
      <?php endforeach; ?>
      <button class="btn btn-sm" type="button" data-reiniciar style="margin-top:10px">↺ Reiniciar</button>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const K = 'doj-checklists', norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  let estado = {}; try { estado = JSON.parse(localStorage.getItem(K) || '{}'); } catch {}
  const guardar = () => { try { localStorage.setItem(K, JSON.stringify(estado)); } catch {} };
  const pintar = card => {
    const id = card.dataset.chk, marcados = estado[id] || [];
    const cajas = card.querySelectorAll('[data-paso]');
    cajas.forEach(c => c.checked = marcados.includes(+c.dataset.paso));
    const n = marcados.length; card.querySelector('[data-n]').textContent = n;
    card.querySelector('.cuenta').classList.toggle('completa', n === cajas.length && n > 0);
  };
  const cards = [...document.querySelectorAll('[data-chk]')];
  cards.forEach(card => {
    pintar(card);
    card.addEventListener('change', ev => {
      const p = +ev.target.dataset.paso, id = card.dataset.chk;
      const s = new Set(estado[id] || []); ev.target.checked ? s.add(p) : s.delete(p);
      estado[id] = [...s]; guardar(); pintar(card);
    });
    card.querySelector('[data-reiniciar]').addEventListener('click', () => { delete estado[card.dataset.chk]; guardar(); pintar(card); });
  });
  document.getElementById('reiniciar-todas').addEventListener('click', () => { estado = {}; guardar(); cards.forEach(pintar); });
  let cat = new URLSearchParams(location.search).get('c') || '';
  const filtrar = () => {
    const q = norm(document.getElementById('filtro').value.trim());
    document.querySelectorAll('[data-cat]').forEach(b => b.classList.toggle('activo', b.dataset.cat === cat));
    document.querySelectorAll('[data-seccion]').forEach(sec => {
      let vis = 0;
      sec.querySelectorAll('[data-chk]').forEach(c => { c.hidden = !c.dataset.txt.includes(q); if (!c.hidden) vis++; });
      sec.hidden = (cat && sec.dataset.seccion !== cat) || !vis;
    });
  };
  document.querySelectorAll('[data-cat]').forEach(b => b.addEventListener('click', () => { cat = b.dataset.cat; filtrar(); }));
  document.getElementById('filtro').addEventListener('input', filtrar);
  filtrar();
});
</script>
<?php manual_fin();
