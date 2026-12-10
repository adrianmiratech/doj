<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Repaso', 'repaso');
$items = items_estudio();
$prog = [];
foreach (filas('SELECT item, caja, proxima FROM repaso WHERE usuario_id = ?', [$u['id']]) as $r) $prog[$r['item']] = $r;
$ahora = ahora();
$due = [];
foreach ($items as $k => $it) {
    $p = $prog[$k] ?? null;
    if ($p && $p['proxima'] > $ahora) continue;
    $it['html'] = formato($it['texto']); $it['enlace'] = url($it['enlace']); $it['orden'] = $p ? 0 : 1; // primero los que tocan, luego los nuevos
    unset($it['texto']);
    $due[] = $it;
}
usort($due, fn($a, $b) => $a['orden'] <=> $b['orden']);
$grupos = array_count_values(array_column($due, 'grupo'));
?>
<div class="contenido-estrecho">
  <div style="display:flex;justify-content:space-between;align-items:end"><h1 class="h-lg titulo-pag">Repaso</h1><span class="contador" id="contador"></span></div>
  <div class="pestanas" id="grupos">
    <button class="chip activo" data-g="">Todo <span class="n"><?= count($due) ?></span></button>
    <?php foreach ($grupos as $g => $n): ?><button class="chip" data-g="<?= e($g) ?>"><?= e($g) ?> <span class="n"><?= $n ?></span></button><?php endforeach; ?>
  </div>
  <div class="barra-prog" style="max-width:none"><span id="barra" style="width:0"></span></div>
  <div class="tarjeta-estudio" id="tarjeta"></div>
  <a href="#" id="ver" class="mono" style="color:var(--enlace);font-weight:700;text-decoration:none">Ver en el temario</a>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const TODOS = <?= json_encode($due, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const E = window.DOJ.esc, t = document.getElementById('tarjeta');
  let g = '', cola = [], i = 0, hechas = 0, abierta = false;
  const filtrar = () => { cola = TODOS.filter(x => !g || x.grupo === g); i = 0; hechas = 0; pintar(); };
  const pintar = () => {
    document.getElementById('contador').textContent = cola.length ? `${Math.min(i + 1, cola.length)}/${cola.length} · hechas ${hechas}` : '';
    document.getElementById('barra').style.width = (cola.length ? hechas * 100 / cola.length : 0) + '%';
    const x = cola[i]; abierta = false;
    if (!x) { t.innerHTML = '<h3>¡Al día!</h3><p class="muted">No te queda nada por repasar aquí. Vuelve mañana: los elementos reaparecen cuando toca repasarlos.</p>'; document.getElementById('ver').hidden = true; return; }
    document.getElementById('ver').hidden = false; document.getElementById('ver').href = x.enlace;
    t.innerHTML = `<div class="ruta">${E(x.grupo)}</div><h3>${E(x.titulo)}</h3><p class="muted">${E(x.pregunta)}</p>
      <div class="botonera"><button class="btn btn-acento btn-titulo" data-mostrar>Mostrar respuesta <span class="tag">Espacio</span></button></div>`;
  };
  const mostrar = () => {
    const x = cola[i]; if (!x || abierta) return; abierta = true;
    t.querySelector('.botonera').outerHTML = `<div class="respuesta texto">${x.html}</div>
      <div class="botonera"><span class="mono">¿Qué tal?</span>
      <button class="btn btn-sm" data-nota="otra">1 · Otra vez</button><button class="btn btn-sm" data-nota="dificil">2 · Difícil</button>
      <button class="btn btn-sm btn-acento" data-nota="bien">3 · Bien</button><button class="btn btn-sm" data-nota="facil">4 · Fácil</button></div>`;
  };
  const calificar = async nota => {
    const x = cola[i]; if (!x || !abierta) return;
    if (nota === 'otra') cola.push(x); else hechas++;
    i++; pintar();
    try { const r = await window.DOJ.api('progreso', { accion: 'repaso', item: x.clave, nota });
      const b = document.querySelector('.nav-item.activo .badge'); if (b) b.textContent = r.pendientes; } catch (e) { console.warn(e); }
  };
  t.addEventListener('click', ev => { if (ev.target.closest('[data-mostrar]')) mostrar(); const n = ev.target.closest('[data-nota]'); if (n) calificar(n.dataset.nota); });
  document.addEventListener('keydown', ev => {
    if (/INPUT|TEXTAREA/.test(document.activeElement.tagName)) return;
    if (ev.code === 'Space') { ev.preventDefault(); mostrar(); }
    const m = { '1': 'otra', '2': 'dificil', '3': 'bien', '4': 'facil' }[ev.key]; if (m) calificar(m);
  });
  document.querySelectorAll('#grupos [data-g]').forEach(b => b.addEventListener('click', () => { g = b.dataset.g; document.querySelectorAll('#grupos .chip').forEach(c => c.classList.toggle('activo', c === b)); filtrar(); }));
  filtrar();
});
</script>
<?php manual_fin();
