<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Código Penal', 'codigo-penal');
$arts = filas('SELECT * FROM articulos ORDER BY orden, id');
$caps = [];
foreach ($arts as $a) $caps[$a['capitulo']][] = $a;
$grav = array_values(array_unique(array_column($arts, 'gravedad')));
?>
<span class="mono">IC · <?= count($arts) ?> artículos</span>
<h1 class="h-lg titulo-pag">Código Penal</h1>
<p class="intro">Busca por número o por nombre del delito. Pulsa <b>+</b> para añadirlo a la calculadora y sumar la condena.</p>
<?php if (!$arts): ?>
  <div class="panel"><p>El Código Penal todavía no está cargado. Un mando puede importarlo desde <b>Panel de mando › Código Penal</b>.</p></div>
<?php else: ?>
<div class="rejilla-2">
  <section class="panel" style="padding:16px">
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <input class="inp" id="filtro" placeholder="Artículo o delito: 2.2, robo, desacato…" style="flex:1;min-width:200px">
      <button class="chip activo" data-g="">Todos</button>
      <?php foreach ($grav as $g): ?><button class="chip" data-g="<?= e($g) ?>"><?= e($g) ?></button><?php endforeach; ?>
    </div>
    <div style="overflow-x:auto">
    <table class="tabla" id="tabla-cp">
      <thead><tr><th>Art.</th><th>Delito</th><th class="num">Meses</th><th class="num">Multa</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($caps as $cap => $lista): ?>
        <tr class="capitulo"><td colspan="5"><?= e($cap) ?></td></tr>
        <?php foreach ($lista as $a): ?>
        <tr id="art-<?= (int)$a['id'] ?>" data-art='<?= e(json_encode(['id' => (int)$a['id'], 'c' => $a['codigo'], 't' => $a['titulo'], 'm' => (int)$a['meses'], 'f' => (int)$a['multa']], JSON_UNESCAPED_UNICODE)) ?>' data-g="<?= e($a['gravedad']) ?>" data-txt="<?= e(normaliza($a['codigo'] . ' ' . $a['titulo'] . ' ' . $a['descripcion'])) ?>">
          <td class="cod"><?= e($a['codigo']) ?></td>
          <td><b><?= e($a['titulo']) ?></b> <span class="tag <?= normaliza($a['gravedad']) === 'grave' ? 'tag-bad' : '' ?>"><?= e($a['gravedad']) ?></span><div class="muted" style="font-size:13px"><?= e($a['descripcion']) ?></div></td>
          <td class="num"><?= (int)$a['meses'] ?></td>
          <td class="num"><?= dinero((int)$a['multa']) ?></td>
          <td><button class="add" type="button" title="Añadir a la calculadora" aria-label="Añadir artículo <?= e($a['codigo']) ?>">+</button></td>
        </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <aside class="panel calc">
    <div class="panel-cab"><h2 class="h-sm"><?= icono('calc') ?> Calculadora</h2><button class="btn btn-sm" type="button" id="calc-vaciar">Vaciar</button></div>
    <ul class="calc-lista" id="calc-lista"><li class="muted">Añade artículos con «+».</li></ul>
    <?php foreach (calc_modificadores() as $n => $mo): ?>
      <label class="check-linea" style="margin:6px 0"><input type="checkbox" class="calc-mod" data-pct="<?= (float)$mo['pct'] ?>" data-aplica="<?= e($mo['aplica']) ?>" data-nombre="<?= e($mo['nombre']) ?>">
        <?= e($mo['nombre']) ?> (<?= ($mo['pct'] > 0 ? '+' : '−') . fmt_puntos(abs((float)$mo['pct'])) ?> %<?= $mo['aplica'] !== 'ambos' ? ' en ' . ($mo['aplica'] === 'prision' ? 'prisión' : 'multa') : '' ?>)</label>
    <?php endforeach; ?>
    <div class="campo" style="margin:8px 0"><label for="calc-extra">Ajuste manual (%)</label><input type="number" id="calc-extra" step="1" min="-100" max="500" placeholder="Ej.: -10 o 20"></div>
    <div class="totales">
      <div class="total"><span class="etq">Prisión</span><b id="t-meses">0</b>meses</div>
      <div class="total"><span class="etq">Multa</span><b id="t-multa">0 $</b>total</div>
    </div>
    <p class="muted" style="font-size:12px">Los modificadores se suman entre sí (p. ej. +50 % y −25 % = +25 %).<?php if (es_admin($u)): ?> <a href="<?= e(url('manual/mando?t=ajustes#calculadora')) ?>">Cambiar porcentajes</a><?php endif; ?></p>
    <button class="btn btn-acento btn-titulo" type="button" id="calc-copiar" style="width:100%;justify-content:center"><?= icono('copiar') ?> Copiar resumen</button>
  </aside>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const filas = [...document.querySelectorAll('#tabla-cp tr[data-art]')];
  let g = '', sel = new Map();
  try { JSON.parse(sessionStorage.getItem('doj-calc') || '[]').forEach(([k, v]) => sel.set(k, v)); } catch {}
  const filtrar = () => {
    const q = norm(document.getElementById('filtro').value.trim());
    filas.forEach(f => f.hidden = !(f.dataset.txt.includes(q) && (!g || f.dataset.g === g)));
    document.querySelectorAll('#tabla-cp tr.capitulo').forEach(c => {
      let n = c.nextElementSibling, vis = false;
      while (n && !n.classList.contains('capitulo')) { if (!n.hidden) vis = true; n = n.nextElementSibling; }
      c.hidden = !vis;
    });
  };
  document.getElementById('filtro').addEventListener('input', filtrar);
  document.querySelectorAll('[data-g]').forEach(b => b.tagName === 'BUTTON' && b.addEventListener('click', () => {
    g = b.dataset.g; document.querySelectorAll('button[data-g]').forEach(x => x.classList.toggle('activo', x === b)); filtrar();
  }));
  const fmt = n => n.toLocaleString('es-ES') + ' $';
  const calcular = () => {
    let m = 0, f = 0;
    sel.forEach(({ a, n }) => { m += a.m * n; f += a.f * n; });
    let pm = 0, pf = 0;
    document.querySelectorAll('.calc-mod:checked').forEach(x => { const p = +x.dataset.pct || 0; if (x.dataset.aplica !== 'multa') pm += p; if (x.dataset.aplica !== 'prision') pf += p; });
    const extra = +document.getElementById('calc-extra').value || 0; pm += extra; pf += extra;
    return { m: Math.max(0, Math.round(m * (1 + pm / 100))), f: Math.max(0, Math.round(f * (1 + pf / 100))), pm, pf };
  };
  const pintar = () => {
    const ul = document.getElementById('calc-lista'), E = window.DOJ.esc;
    ul.innerHTML = sel.size ? [...sel.values()].map(({ a, n }) => `<li><span><b>${E(a.c)}</b> ${E(a.t)}${n > 1 ? ' ×' + n : ''}</span><span><button data-mas="${a.id}" title="Sumar otra vez">＋</button><button data-menos="${a.id}" title="Quitar">−</button></span></li>`).join('') : '<li class="muted">Añade artículos con «+».</li>';
    const t = calcular();
    document.getElementById('t-meses').textContent = t.m; document.getElementById('t-multa').textContent = fmt(t.f);
    filas.forEach(fl => fl.querySelector('.add').classList.toggle('on', sel.has(JSON.parse(fl.dataset.art).id)));
    try { sessionStorage.setItem('doj-calc', JSON.stringify([...sel])); } catch {}
  };
  const sumar = a => { const x = sel.get(a.id); sel.set(a.id, { a, n: x ? x.n + 1 : 1 }); pintar(); };
  filas.forEach(fl => fl.querySelector('.add').addEventListener('click', () => sumar(JSON.parse(fl.dataset.art))));
  document.getElementById('calc-lista').addEventListener('click', ev => {
    const mas = ev.target.dataset.mas, menos = ev.target.dataset.menos;
    if (mas) sumar(sel.get(+mas).a);
    if (menos) { const x = sel.get(+menos); x.n > 1 ? x.n-- : sel.delete(+menos); pintar(); }
  });
  document.querySelectorAll('.calc-mod').forEach(x => x.addEventListener('change', pintar));
  document.getElementById('calc-extra').addEventListener('input', pintar);
  document.getElementById('calc-vaciar').addEventListener('click', () => { sel.clear(); pintar(); });
  document.getElementById('calc-copiar').addEventListener('click', async ev => {
    const b = ev.currentTarget, t = calcular();
    const txt = 'Artículos: ' + [...sel.values()].map(({ a, n }) => `${a.c} ${a.t}${n > 1 ? ' x' + n : ''}`).join(', ') + (t.pm || t.pf ? `\nModificadores: ${[...document.querySelectorAll('.calc-mod:checked')].map(x => x.dataset.nombre).concat(+document.getElementById('calc-extra').value ? ['ajuste ' + document.getElementById('calc-extra').value + ' %'] : []).join(', ')}` : '') + `\nCondena: ${t.m} meses y ${fmt(t.f)} de multa.`;
    try { await navigator.clipboard.writeText(txt); b.lastChild.textContent = ' ¡Copiado!'; setTimeout(() => b.lastChild.textContent = ' Copiar resumen', 1800); } catch { prompt('Copia el resumen:', txt); }
  });
  pintar();
  if (location.hash) document.querySelector(location.hash)?.scrollIntoView({ block: 'center' });
});
</script>
<?php endif; manual_fin();
