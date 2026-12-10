<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Test', 'test');
$banco = banco_preguntas();
$fallos = [];
foreach (filas('SELECT item, veces FROM fallos WHERE usuario_id = ?', [$u['id']]) as $f) $fallos[$f['item']] = (int)$f['veces'];
$grupos = array_count_values(array_column($banco, 'grupo'));
$hist = filas('SELECT * FROM intentos WHERE usuario_id = ? AND tipo = ? ORDER BY id DESC LIMIT 5', [$u['id'], 'test']);
?>
<div class="contenido-estrecho">
  <h1 class="h-lg titulo-pag">Test</h1>
  <p class="intro">Elige qué entra y cuántas preguntas. Al responder verás el texto literal del que sale cada respuesta.</p>
  <section class="panel" id="config">
    <span class="etq">Qué entra</span>
    <div class="pestanas" id="grupos" style="margin-top:6px">
      <button class="chip activo" data-g="">Todo <span class="n"><?= count($banco) ?></span></button>
      <?php foreach ($grupos as $g => $n): ?><button class="chip" data-g="<?= e($g) ?>"><?= e($g) ?> <span class="n"><?= $n ?></span></button><?php endforeach; ?>
    </div>
    <span class="etq">Cuántas</span>
    <div class="pestanas" id="cuantas" style="margin-top:6px">
      <?php foreach ([10, 20, 40] as $i => $n): ?><button class="chip<?= $i === 0 ? ' activo' : '' ?>" data-n="<?= $n ?>"><?= $n ?></button><?php endforeach; ?>
      <button class="chip" data-n="0">Todas (<span id="n-todas">0</span>)</button>
    </div>
    <label class="interruptor" style="margin:6px 0;display:flex"><input type="checkbox" id="op-cp" checked><span class="pista"></span> Incluir preguntas del Código Penal (condenas y artículos)</label>
    <label class="interruptor" style="margin:6px 0 16px;display:flex"><input type="checkbox" id="op-fallos" checked><span class="pista"></span> Sacar más lo que suelo fallar</label>
    <div class="botonera">
      <button class="btn btn-acento btn-titulo" id="empezar">Empezar · 0 preguntas</button>
      <button class="btn btn-sm btn-titulo" data-preset="todo-40">Examen completo · 40</button>
      <button class="btn btn-sm btn-titulo" data-preset="cp-15">Código Penal · 15</button>
    </div>
    <?php if ($hist): ?>
      <p class="mono" style="margin-top:18px">Últimos intentos: <?= implode(' · ', array_map(fn($h) => $h['aciertos'] . '/' . $h['total'], $hist)) ?></p>
    <?php endif; ?>
  </section>
  <section id="juego" hidden>
    <div style="display:flex;justify-content:space-between;align-items:center"><span class="contador" id="prog"></span><button class="btn btn-sm" id="salir">Salir</button></div>
    <div class="barra-prog" style="max-width:none"><span id="barra"></span></div>
    <div class="tarjeta-estudio" id="pregunta"></div>
  </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const BANCO = <?= json_encode($banco, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, FALLOS = <?= json_encode((object)$fallos) ?>;
  const E = window.DOJ.esc, $ = id => document.getElementById(id);
  let g = '', n = 10, qs = [], i = 0, ok = 0;
  const pool = () => BANCO.filter(q => (!g || q.grupo === g) && (q.tipo !== 'cp' || $('op-cp').checked || g === 'Código Penal'));
  const actualizar = () => { const p = pool().length; $('n-todas').textContent = p; $('empezar').textContent = `Empezar · ${n ? Math.min(n, p) : p} preguntas`; $('empezar').disabled = !p; };
  const elegir = (sel, attr, set) => document.querySelectorAll(sel + ' .chip').forEach(b => b.addEventListener('click', () => { set(b.dataset[attr]); document.querySelectorAll(sel + ' .chip').forEach(c => c.classList.toggle('activo', c === b)); actualizar(); }));
  elegir('#grupos', 'g', v => g = v); elegir('#cuantas', 'n', v => n = +v);
  $('op-cp').addEventListener('change', actualizar);
  const muestreo = (lista, k) => {
    const peso = q => 1 + ($('op-fallos').checked ? 3 * (FALLOS[q.clave] || 0) : 0);
    const r = lista.map(q => ({ q, s: Math.pow(Math.random(), 1 / peso(q)) })).sort((a, b) => b.s - a.s);  // muestreo ponderado
    const vistos = new Set(), out = [];
    for (const { q } of r) { const key = q.clave + q.pregunta; if (vistos.has(key) && r.length > k * 2) continue; vistos.add(key); out.push(q); if (out.length === k) break; }
    return out;
  };
  const empezar = () => {
    const p = pool(); qs = muestreo(p, n ? Math.min(n, p.length) : p.length); i = 0; ok = 0;
    if (!qs.length) return; $('config').hidden = true; $('juego').hidden = false; pintar();
  };
  const pintar = () => {
    $('prog').textContent = `${i + 1}/${qs.length} · ${ok} bien`; $('barra').style.width = (i * 100 / qs.length) + '%';
    const q = qs[i];
    $('pregunta').innerHTML = `<div class="ruta">${E(q.grupo)}</div><h3 style="font-size:20px">${E(q.pregunta)}</h3>
      <p class="frase-main">«${E(q.cita)}»</p>` + q.opciones.map((o, k) => `<button class="opcion" data-k="${k}"><b>${'ABCD'[k]}.</b> ${E(o)}</button>`).join('');
  };
  const responder = k => {
    const q = qs[i]; if (!q || $('pregunta').querySelector('.opcion.ok')) return;
    const bien = k === q.correcta; if (bien) ok++; else window.DOJ.api('progreso', { accion: 'fallo', item: q.clave }).catch(() => {});
    $('pregunta').querySelectorAll('.opcion').forEach((b, j) => { b.disabled = true; if (j === q.correcta) b.classList.add('ok'); else if (j === k) b.classList.add('mal'); });
    $('pregunta').insertAdjacentHTML('beforeend', `<div class="literal"><span class="mono">${bien ? '✓ Correcto' : '✗ Fallo'} · Texto literal</span><br>${E(q.literal)}</div>
      <div class="botonera"><button class="btn btn-acento btn-titulo" id="sig">${i + 1 < qs.length ? 'Siguiente →' : 'Ver resultado'}</button></div>`);
    $('prog').textContent = `${i + 1}/${qs.length} · ${ok} bien`; $('sig').focus();
  };
  const siguiente = () => {
    i++;
    if (i < qs.length) return pintar();
    $('barra').style.width = '100%';
    const pct = Math.round(ok * 100 / qs.length);
    $('pregunta').innerHTML = `<div class="ruta">Resultado</div><h3 class="h-lg" style="font-weight:800">${ok}/${qs.length}</h3><p>${pct}% de acierto. ${pct >= 80 ? '¡Muy bien!' : pct >= 50 ? 'Vas bien, repasa lo que has fallado.' : 'Toca repasar: los fallos saldrán más en el próximo test.'}</p>
      <div class="botonera"><button class="btn btn-acento btn-titulo" id="otra">Otro test</button><a class="btn" href="${E(window.DOJ.url('manual/repaso'))}">Ir al repaso</a></div>`;
    window.DOJ.api('progreso', { accion: 'intento', tipo: 'test', total: qs.length, aciertos: ok }).catch(() => {});
  };
  $('pregunta').addEventListener('click', ev => { const o = ev.target.closest('.opcion'); if (o) responder(+o.dataset.k); if (ev.target.id === 'sig') siguiente(); if (ev.target.id === 'otra') { $('juego').hidden = true; $('config').hidden = false; } });
  document.addEventListener('keydown', ev => {
    if ($('juego').hidden) return;
    const k = { a: 0, b: 1, c: 2, d: 3, '1': 0, '2': 1, '3': 2, '4': 3 }[ev.key.toLowerCase()]; if (k !== undefined) responder(k);
  });
  $('empezar').addEventListener('click', empezar);
  $('salir').addEventListener('click', () => { $('juego').hidden = true; $('config').hidden = false; });
  document.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
    const [gg, nn] = b.dataset.preset.split('-'); g = gg === 'cp' ? 'Código Penal' : ''; n = +nn;
    document.querySelectorAll('#grupos .chip').forEach(c => c.classList.toggle('activo', c.dataset.g === g)); empezar();
  }));
  actualizar();
});
</script>
<?php manual_fin();
