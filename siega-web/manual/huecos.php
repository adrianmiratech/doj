<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = manual_inicio('Huecos', 'huecos');
$frases = frases_temario();
$items = [];
foreach ($frases as $i => $f) {
    $w = palabra_clave($f['frase']);
    if (!$w) continue;
    $pos = mb_strpos($f['frase'], $w);
    $mismo = fn($j) => isset($frases[$j]) && $frases[$j]['ap']['id'] === $f['ap']['id'] ? $frases[$j]['frase'] : '';
    $items[] = ['grupo' => $f['norm']['titulo'], 'ruta' => $f['norm']['titulo'] . ' › ' . trim(($padre = $f['ap'])['numero'] . ' ' . $padre['titulo']),
        'antes' => $mismo($i - 1), 'despues' => $mismo($i + 1), 'a' => mb_substr($f['frase'], 0, $pos), 'w' => $w, 'b' => mb_substr($f['frase'], $pos + mb_strlen($w)),
        'clave' => 'ap:' . $f['ap']['id'], 'enlace' => url('manual/temario?n=' . $f['norm']['id'] . '#ap-' . $f['ap']['id'])];
}
shuffle($items);
$grupos = array_count_values(array_column($items, 'grupo'));
?>
<div class="contenido-estrecho">
  <div style="display:flex;justify-content:space-between;align-items:end"><h1 class="h-lg titulo-pag">Huecos</h1><span class="contador" id="contador"></span></div>
  <div class="pestanas" id="grupos">
    <button class="chip activo" data-g="">Todo <span class="n"><?= count($items) ?></span></button>
    <?php foreach ($grupos as $g => $n): ?><button class="chip" data-g="<?= e($g) ?>"><?= e($g) ?> <span class="n"><?= $n ?></span></button><?php endforeach; ?>
  </div>
  <p class="muted" style="font-size:14px">Frases literales con una parte tapada y las líneas de alrededor para que sepas de qué va. Escríbela o dila en voz alta y destápala.</p>
  <div class="barra-prog" style="max-width:none"><span id="barra" style="width:0"></span></div>
  <div class="tarjeta-estudio" id="tarjeta"></div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const TODOS = <?= json_encode($items, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const E = window.DOJ.esc, t = document.getElementById('tarjeta');
  const norm = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9ñ]/g, '');
  let g = '', cola = [], i = 0, bien = 0, hechas = 0, destapado = false, pista = 0;
  const filtrar = () => { cola = TODOS.filter(x => !g || x.grupo === g); i = 0; bien = 0; hechas = 0; pintar(); };
  const pintar = () => {
    document.getElementById('contador').textContent = cola.length ? `${Math.min(i + 1, cola.length)}/${cola.length} · ${bien}/${hechas} bien` : '';
    document.getElementById('barra').style.width = (cola.length ? i * 100 / cola.length : 0) + '%';
    const x = cola[i]; destapado = false; pista = 0;
    if (!x) { t.innerHTML = '<h3>¡Terminado!</h3><p>' + (hechas ? `${bien} de ${hechas} bien.` : 'No hay frases en este apartado todavía.') + '</p>';
      if (hechas) window.DOJ.api('progreso', { accion: 'intento', tipo: 'huecos', total: hechas, aciertos: bien }).catch(() => {}); return; }
    t.innerHTML = `<div class="ruta">${E(x.ruta)}</div>
      ${x.antes ? `<p class="frase-ctx">• ${E(x.antes)}</p>` : ''}
      <p class="frase-main">• ${E(x.a)}<span class="hueco" id="hueco">${E(x.w)}</span>${E(x.b)}</p>
      ${x.despues ? `<p class="frase-ctx">• ${E(x.despues)}</p>` : ''}
      <div style="display:flex;gap:10px;margin-top:16px"><input class="inp" id="resp" placeholder="Escribe lo que falta (opcional)" autocomplete="off"><button class="btn btn-sm btn-titulo" id="comprobar">Comprobar</button></div>
      <div class="botonera"><button class="btn btn-acento btn-titulo" id="destapar">Destapar <span class="tag">Espacio</span></button><button class="btn btn-sm" id="pista">Pista <span class="tag">P</span></button><a class="mono" href="${E(x.enlace)}" style="margin-left:auto">Ver en el temario</a></div>`;
  };
  const destapar = acierto => {
    const x = cola[i]; if (!x || destapado) return; destapado = true;
    const h = document.getElementById('hueco'); h.classList.add(acierto === true ? 'ok' : acierto === false ? 'mal' : 'ok');
    const bot = t.querySelector('.botonera');
    if (acierto === undefined) bot.innerHTML = `<span class="mono">¿Lo sabías?</span><button class="btn btn-sm" data-r="0">No</button><button class="btn btn-sm btn-acento" data-r="1">Sí</button>`;
    else bot.innerHTML = `<button class="btn btn-acento btn-titulo" data-r="${acierto ? 1 : 0}">Siguiente →</button>`;
    bot.querySelector('[data-r]').focus();
  };
  const siguiente = sabia => { hechas++; if (sabia) bien++; else window.DOJ.api('progreso', { accion: 'fallo', item: cola[i].clave }).catch(() => {}); i++; pintar(); };
  t.addEventListener('click', ev => {
    const id = ev.target.closest('button')?.id, r = ev.target.closest('[data-r]');
    if (id === 'destapar') destapar();
    if (id === 'comprobar') { const v = document.getElementById('resp').value; if (v.trim()) destapar(norm(v) === norm(cola[i].w)); }
    if (id === 'pista') { const w = cola[i].w; pista = Math.min(w.length - 1, pista + 1); document.getElementById('resp').placeholder = 'Empieza por: ' + w.slice(0, pista) + '…'; }
    if (r) siguiente(r.dataset.r === '1');
  });
  t.addEventListener('keydown', ev => { if (ev.target.id === 'resp' && ev.key === 'Enter') document.getElementById('comprobar').click(); });
  document.addEventListener('keydown', ev => {
    if (/INPUT|TEXTAREA/.test(document.activeElement.tagName)) return;
    if (ev.code === 'Space' && !destapado) { ev.preventDefault(); destapar(); }
    if (ev.key.toLowerCase() === 'p' && !destapado) document.getElementById('pista')?.click();
  });
  document.querySelectorAll('#grupos [data-g]').forEach(b => b.addEventListener('click', () => { g = b.dataset.g; document.querySelectorAll('#grupos .chip').forEach(c => c.classList.toggle('activo', c === b)); filtrar(); }));
  filtrar();
});
</script>
<?php manual_fin();
