<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Plantillas', 'plantillas');
$pls = filas('SELECT * FROM plantillas ORDER BY orden, id');
$grupos = [];
foreach ($pls as $p) $grupos[$p['grupo']][] = $p;
?>
<h1 class="h-lg titulo-pag">Plantillas</h1>
<p class="intro">Rellena tus datos una vez y las plantillas se completan solas. Lo que falta sale marcado en ámbar. Pulsa «Copiar» y pégalo donde toque.</p>
<section class="panel" id="datos">
  <span class="etq" style="display:block;margin-bottom:8px">Tus datos</span>
  <div class="fila-campos">
    <div class="campo"><label for="d-RANGO">Rango</label><input id="d-RANGO" data-d="RANGO" value="<?= e($u['rango']) ?>"></div>
    <div class="campo"><label for="d-NOMBRE">Nombre y apellido</label><input id="d-NOMBRE" data-d="NOMBRE" value="<?= e($u['personaje']) ?>"></div>
    <div class="campo"><label for="d-PLACA">Nº de placa / colegiado</label><input id="d-PLACA" data-d="PLACA" value="<?= e((string)$u['placa']) ?>" placeholder="Nº"></div>
    <div class="campo"><label for="d-DESPACHO">Sala / despacho</label><input id="d-DESPACHO" data-d="DESPACHO" placeholder="Tribunal de Los Santos, Sala 1"></div>
  </div>
  <span class="etq" style="display:block;margin:4px 0 8px">Este documento</span>
  <div class="fila-campos">
    <div class="campo"><label for="d-EXPEDIENTE">Nº de expediente</label><input id="d-EXPEDIENTE" data-d="EXPEDIENTE" placeholder="XXXX"></div>
    <div class="campo"><label for="d-FECHA">Fecha</label><input id="d-FECHA" data-d="FECHA"></div>
    <div class="campo"><label for="d-HORA">Hora</label><input id="d-HORA" data-d="HORA"></div>
    <div class="campo"><button class="btn btn-sm btn-titulo" type="button" id="ahora">Fecha y hora de ahora</button></div>
  </div>
</section>
<?php if (!$pls): ?><div class="panel">Todavía no hay plantillas.</div><?php endif; ?>
<?php foreach ($grupos as $g => $lista): ?>
  <h2 class="cat-titulo"><?= e($g) ?></h2>
  <p class="muted" style="margin-top:-8px;font-size:14px"><?= count($lista) ?> plantillas listas para pegar.</p>
  <div class="rejilla-auto" style="grid-template-columns:repeat(auto-fill,minmax(320px,1fr));margin-bottom:28px">
    <?php foreach ($lista as $p): ?>
    <article class="plantilla" id="pl-<?= (int)$p['id'] ?>" data-cuerpo="<?= e($p['cuerpo']) ?>">
      <span class="ruta"><?= e($g) ?> · <?= e($p['titulo']) ?></span>
      <h3><?= e($p['titulo']) ?></h3>
      <?php if ($p['descripcion']): ?><p class="muted" style="margin:0;font-size:13px"><?= e($p['descripcion']) ?></p><?php endif; ?>
      <div class="campos-extra"></div>
      <pre></pre>
      <button class="btn btn-sm btn-acento btn-titulo" type="button" data-copiar style="align-self:flex-start"><?= icono('copiar') ?> Copiar</button>
    </article>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const E = window.DOJ.esc, K = 'doj-plantillas-datos', FIJOS = ['RANGO', 'NOMBRE', 'PLACA', 'DESPACHO', 'EXPEDIENTE', 'FECHA', 'HORA'];
  let guardado = {}; try { guardado = JSON.parse(localStorage.getItem(K) || '{}'); } catch {}
  const datos = () => Object.fromEntries([...document.querySelectorAll('[data-d]')].map(i => [i.dataset.d, i.value.trim()]));
  document.querySelectorAll('[data-d]').forEach(i => { if (guardado[i.dataset.d] && !['FECHA', 'HORA', 'EXPEDIENTE'].includes(i.dataset.d)) i.value = guardado[i.dataset.d]; });
  const ahora = () => { const d = new Date(), p = n => String(n).padStart(2, '0');
    document.getElementById('d-FECHA').value = `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()}`;
    document.getElementById('d-HORA').value = `${p(d.getHours())}:${p(d.getMinutes())}`; };
  ahora();
  const cards = [...document.querySelectorAll('.plantilla')];
  cards.forEach(card => {
    const extras = [...new Set([...card.dataset.cuerpo.matchAll(/\{\{([^}]+)\}\}/g)].map(m => m[1].trim()))].filter(k => !FIJOS.includes(k));
    card.querySelector('.campos-extra').innerHTML = extras.map(k => `<input placeholder="${E(k)}" aria-label="${E(k)}" data-x="${E(k)}">`).join('');
    if (!extras.length) card.querySelector('.campos-extra').remove();
  });
  const render = (card, html) => {
    const d = datos(); card.querySelectorAll('[data-x]').forEach(i => d[i.dataset.x] = i.value.trim());
    return card.dataset.cuerpo.replace(/\{\{([^}]+)\}\}/g, (_, k) => { k = k.trim(); const v = d[k];
      return html ? (v ? E(v) : `<span class="falta">${E(k)}</span>`) : (v || `[${k}]`); });
  };
  const pintar = () => cards.forEach(c => c.querySelector('pre').innerHTML = render(c, true));
  document.addEventListener('input', ev => { if (ev.target.matches('[data-d],[data-x]')) { pintar(); try { localStorage.setItem(K, JSON.stringify(datos())); } catch {} } });
  document.getElementById('ahora').addEventListener('click', () => { ahora(); pintar(); });
  cards.forEach(c => c.querySelector('[data-copiar]').addEventListener('click', async ev => {
    const b = ev.currentTarget, txt = render(c, false);
    try { await navigator.clipboard.writeText(txt); b.lastChild.textContent = ' ¡Copiado!'; setTimeout(() => b.lastChild.textContent = ' Copiar', 1600); }
    catch { prompt('Copia la plantilla:', txt); }
  }));
  pintar();
});
</script>
<?php manual_fin();
