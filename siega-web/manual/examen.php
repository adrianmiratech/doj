<?php
require_once __DIR__ . '/../inc/bootstrap.php';
$u = exigir_usuario(false, true);
$uid = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'empezar') {
    exigir_csrf();
    $ex = fila('SELECT * FROM examenes WHERE id = ?', [(int)($_POST['examen'] ?? 0)]);
    $err = $ex ? examen_empezar($ex, $uid) : 'Ese examen no existe.';
    if ($err) flash($err, 'error');
    redirigir('manual/examen');
}

$i = examen_en_curso($uid);

/* =================== EXAMEN EN CURSO (pantalla bloqueada) =================== */
if ($i):
    $ex = fila('SELECT * FROM examenes WHERE id = ?', [$i['examen_id']]);
    $pregs = examen_preguntas_publicas($i);
    $resp = json_decode($i['respuestas'] ?: '{}', true) ?: [];
    head_html('Examen en curso · ' . cfg('siglas'));
?>
<body class="modo-examen">
<header class="examen-barra">
  <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="" width="32" height="32">
  <div class="examen-tit"><span class="mono">Examen oficial · <?= e($u['personaje']) ?></span><b><?= e($ex['titulo'] ?? 'Examen') ?></b></div>
  <div class="examen-dato" title="Tiempo restante"><span class="etq">Tiempo</span><b id="reloj">--:--</b></div>
  <div class="examen-dato" title="Avisos por cambiar de pantalla"><span class="etq">Avisos</span><b><span id="avisos"><?= (int)$i['avisos'] ?></span>/<?= EXAMEN_MAX_AVISOS ?></b></div>
  <button class="btn btn-acento btn-titulo" type="button" id="btn-entregar">Entregar</button>
</header>
<main class="examen-cuerpo">
  <div class="alerta alerta-info" style="font-size:14px">🔒 Durante el examen no puedes abrir el resto del portal. Si cambias de pestaña, minimizas o sales de la ventana recibes un aviso; al <b>tercer aviso</b> quedas expulsado. El examen se entrega solo al acabarse el tiempo.</div>
  <div class="examen-mapa" id="mapa" aria-label="Preguntas"></div>
  <section class="tarjeta-estudio" id="pregunta" aria-live="polite"></section>
  <div class="botonera" style="justify-content:space-between">
    <button class="btn btn-titulo" type="button" id="ant">← Anterior</button>
    <span class="contador" id="contestadas"></span>
    <button class="btn btn-titulo" type="button" id="sig">Siguiente →</button>
  </div>
</main>
<div class="modal" id="modal" hidden><div class="modal-caja" role="dialog" aria-modal="true"><div id="modal-cuerpo"></div><div class="botonera" id="modal-botones"></div></div></div>
<script>
(() => {
  const PREGS = <?= json_encode($pregs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const resp = <?= json_encode((object)$resp) ?>;
  const MAX = <?= EXAMEN_MAX_AVISOS ?>;
  const fin = Date.now() + <?= max(0, strtotime($i['limite']) - time()) ?> * 1000;
  const E = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const $ = id => document.getElementById(id);
  window.DOJ.url = window.DOJ.url || (p => window.DOJ.base + '/' + p);
  let actual = Math.max(0, PREGS.findIndex((_, k) => resp[k] === undefined)), cerrado = false, fuera = false, ultimoAviso = 0;

  const api = async datos => {
    const r = await fetch(window.DOJ.url('api/examen'), { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': window.DOJ.csrf }, body: JSON.stringify(datos) });
    const j = await r.json().catch(() => ({}));
    if (j.fin) { cerrado = true; location.reload(); }
    return j;
  };
  const modal = (html, botones) => {
    $('modal-cuerpo').innerHTML = html; $('modal-botones').innerHTML = '';
    botones.forEach(([txt, cls, fn]) => { const b = document.createElement('button'); b.className = 'btn btn-titulo ' + cls; b.textContent = txt; b.onclick = () => { $('modal').hidden = true; fn && fn(); }; $('modal-botones').appendChild(b); });
    $('modal').hidden = false; $('modal-botones').lastChild?.focus();
  };

  const TIPOS = { test: 'Tipo test', vf: 'Verdadero / Falso', corta: 'Respuesta corta', larga: 'Desarrollo' };
  const MAXTXT = { corta: <?= EXAMEN_MAX_CORTA ?>, larga: <?= EXAMEN_MAX_LARGA ?> };
  const pts = n => (Math.round(n * 100) / 100).toString().replace('.', ',') + (n == 1 ? ' punto' : ' puntos');
  const hecha = k => resp[k] !== undefined && resp[k] !== '';
  const letra = k => String.fromCharCode(65 + k);

  const pintarMapa = () => {
    $('mapa').innerHTML = PREGS.map((_, k) => `<button class="${k === actual ? 'actual ' : ''}${hecha(k) ? 'hecha' : ''}" data-ir="${k}" aria-label="Pregunta ${k + 1}">${k + 1}</button>`).join('');
    $('contestadas').textContent = `${PREGS.filter((_, k) => hecha(k)).length}/${PREGS.length} contestadas`;
  };
  const pintar = () => {
    const q = PREGS[actual], t = q.tipo || 'test';
    let h = `<div class="ruta">Pregunta ${actual + 1} de ${PREGS.length} · ${E(q.grupo)} · ${TIPOS[t] || ''} · ${pts(q.puntos)}</div><h3 style="font-size:20px;white-space:pre-line">${E(q.pregunta)}</h3>`
      + (q.cita ? `<p class="frase-main" style="white-space:pre-line">«${E(q.cita)}»</p>` : '');
    if (t === 'corta') h += `<input class="inp" id="txt" maxlength="${MAXTXT.corta}" autocomplete="off" spellcheck="false" placeholder="Escribe tu respuesta" value="${E(resp[actual] ?? '')}">`;
    else if (t === 'larga') h += `<textarea class="inp" id="txt" maxlength="${MAXTXT.larga}" spellcheck="false" style="min-height:240px;resize:vertical" placeholder="Desarrolla tu respuesta">${E(resp[actual] ?? '')}</textarea>`;
    else h += q.opciones.map((o, k) => `<button class="opcion${resp[actual] === k ? ' elegida' : ''}" data-k="${k}"><b>${letra(k)}.</b> ${E(o)}</button>`).join('');
    if (t === 'corta' || t === 'larga') h += `<div class="muted" style="font-size:12px;margin-top:6px" id="cuenta"></div>`;
    $('pregunta').innerHTML = h;
    const txt = $('txt');
    if (txt) { const cuenta = () => { $('cuenta').textContent = `${txt.value.length}/${MAXTXT[t]} caracteres · se guarda solo`; }; txt.addEventListener('input', () => { escribir(txt.value); cuenta(); }); cuenta(); txt.focus(); }
    pintarMapa();
    $('ant').disabled = actual === 0; $('sig').disabled = actual === PREGS.length - 1;
  };
  const avisarError = j => { if (j && j.error) modal(`<h3>No se ha guardado</h3><p>${E(j.error)}</p>`, [['Vale', 'btn-acento']]); };
  const elegir = async k => {
    if (cerrado) return;
    resp[actual] = k; pintar();
    avisarError(await api({ accion: 'responder', pregunta: actual, opcion: k }));
  };
  // Respuestas escritas: se guardan solas al dejar de escribir
  const esperando = {};
  const guardarTexto = k => { clearTimeout(esperando[k]); delete esperando[k]; return api({ accion: 'responder', pregunta: k, texto: resp[k] ?? '' }).then(avisarError); };
  const escribir = v => { if (cerrado) return; const k = actual; resp[k] = v; pintarMapa(); clearTimeout(esperando[k]); esperando[k] = setTimeout(() => guardarTexto(k), 700); };
  const guardarTodo = () => Promise.all(Object.keys(esperando).map(k => guardarTexto(+k))).catch(() => {});
  const ir = k => { guardarTodo(); actual = k; pintar(); };

  $('pregunta').addEventListener('click', ev => { const o = ev.target.closest('.opcion'); if (o) elegir(+o.dataset.k); });
  $('mapa').addEventListener('click', ev => { const b = ev.target.closest('[data-ir]'); if (b) ir(+b.dataset.ir); });
  $('ant').onclick = () => { if (actual > 0) ir(actual - 1); };
  $('sig').onclick = () => { if (actual < PREGS.length - 1) ir(actual + 1); };
  document.addEventListener('keydown', ev => {
    if (!$('modal').hidden || ev.target.closest('input, textarea')) return;
    const k = ev.key.length === 1 ? ev.key.toLowerCase().charCodeAt(0) - 97 : -1;
    if (k >= 0 && k < (PREGS[actual].opciones || []).length) elegir(k);
    if (ev.key === 'ArrowRight') $('sig').click();
    if (ev.key === 'ArrowLeft') $('ant').click();
  });

  // Entregar
  const entregar = () => guardarTodo().then(() => api({ accion: 'entregar' }));
  $('btn-entregar').onclick = () => {
    const faltan = PREGS.filter((_, k) => !hecha(k)).length;
    modal(`<h3>¿Entregar el examen?</h3><p>${faltan ? `Te quedan <b>${faltan}</b> preguntas sin contestar.` : 'Has contestado todas las preguntas.'} Después no podrás cambiar nada.</p>`,
      [['Seguir con el examen', ''], ['Entregar', 'btn-acento', entregar]]);
  };

  // Reloj (el servidor también controla el tiempo)
  const reloj = () => {
    const s = Math.max(0, Math.round((fin - Date.now()) / 1000));
    $('reloj').textContent = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    $('reloj').parentElement.classList.toggle('urgente', s <= 300);
    if (s === 0 && !cerrado) { cerrado = true; entregar(); }
  };
  setInterval(reloj, 500); reloj();

  // Cambios de pantalla: un aviso por cada vez que sales (pestaña, minimizar, otra ventana)
  const salir = async motivo => {
    if (cerrado || fuera) return;
    fuera = true;
    if (Date.now() - ultimoAviso < 1500) return;
    ultimoAviso = Date.now();
    const j = await api({ accion: 'aviso', motivo });
    if (j.avisos !== undefined && !j.fin) {
      $('avisos').textContent = j.avisos;
      modal(`<h3 style="color:var(--bad-text)">Aviso ${j.avisos} de ${MAX}</h3><p>Has salido de la pantalla del examen. ${MAX - j.avisos === 1 ? 'Al <b>próximo</b> aviso quedarás expulsado.' : `Te quedan ${MAX - j.avisos} avisos antes de la expulsión.`}</p>`, [['Entendido', 'btn-acento']]);
    }
  };
  const volver = () => { fuera = false; };
  document.addEventListener('visibilitychange', () => document.hidden ? salir('oculta') : volver());
  window.addEventListener('blur', () => salir('foco'));
  window.addEventListener('focus', volver);

  // Sin copiar, pegar ni menú contextual
  ['copy', 'cut', 'paste', 'contextmenu', 'dragstart'].forEach(t => document.addEventListener(t, ev => ev.preventDefault()));
  history.pushState(null, '', location.href); window.addEventListener('popstate', () => history.pushState(null, '', location.href));
  setInterval(() => api({ accion: 'estado' }).then(j => { if (j.avisos !== undefined) $('avisos').textContent = j.avisos; }).catch(() => {}), 30000);
  pintar();
})();
</script>
</body>
</html>
<?php exit; endif;

/* =================== LISTA DE EXÁMENES Y RESULTADOS =================== */
manual_inicio('Exámenes', 'examenes');
$f = flash();
$disp = examenes_disponibles($uid);
$hechos = filas('SELECT i.*, e.titulo, e.nota_minima, e.mostrar_resultado FROM examen_intentos i JOIN examenes e ON e.id = i.examen_id WHERE i.usuario_id = ? ORDER BY i.id DESC', [$uid]);
$nombresEstado = ['entregado' => 'Entregado', 'tiempo' => 'Fuera de tiempo', 'expulsado' => 'Expulsado'];
// La nota se ve si el examen la muestra, o en cuanto un mando lo ha corregido a mano
$veNota = fn($h) => (int)$h['mostrar_resultado'] === 1 || examen_tiene_nota_manual($h) || ($h['correccion'] ?? '') !== '';
?>
<div class="contenido-estrecho">
  <h1 class="h-lg titulo-pag">Exámenes</h1>
  <p class="intro">Exámenes oficiales que te asigna el mando. Para practicar sin nota usa el <a href="<?= e(url('manual/test')) ?>">Test</a>.</p>
  <?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
  <?php if ($hechos && $hechos[0]['fin'] && strtotime($hechos[0]['fin']) > time() - 180 && strtotime($hechos[0]['inicio']) > time() - 3600):
    $h = $hechos[0]; $ap = examen_aprobado($h, $h); $esperar = examen_pendiente($h) || !$veNota($h); ?>
    <section class="panel" style="border-color:<?= $esperar ? 'var(--accent)' : ($ap ? 'var(--ok-line)' : 'var(--bad)') ?>">
      <span class="tag <?= $esperar ? 'tag-acento' : ($ap ? 'tag-ok' : 'tag-bad') ?>"><?= $h['estado'] === 'expulsado' ? 'Expulsado' : ($esperar ? 'Entregado' : ($ap ? 'Apto' : 'No apto')) ?></span>
      <h2 class="h-md" style="margin:10px 0 6px"><?= e($h['titulo']) ?></h2>
      <?php if ($h['estado'] === 'expulsado'): ?><p>Has sido expulsado del examen por salir de la pantalla <?= EXAMEN_MAX_AVISOS ?> veces. Habla con un mando.</p>
      <?php elseif ($esperar): ?><p><?= $h['estado'] === 'tiempo' ? 'Se acabó el tiempo y el examen se entregó solo. ' : '' ?>Tu examen se ha entregado. <?= examen_pendiente($h) ? 'Tiene preguntas que corrige un mando: ' : '' ?>verás la nota aquí cuando esté corregido.</p>
      <?php else: ?><p><?= $h['estado'] === 'tiempo' ? 'Se acabó el tiempo y el examen se entregó solo. ' : '' ?>Has sacado <b><?= e(examen_puntos_txt($h)) ?></b> (<?= examen_nota($h) ?>%). Para aprobar hacía falta un <?= (int)$h['nota_minima'] ?>%.</p><?php endif; ?>
    </section>
  <?php endif; ?>
  <?php if (!$disp): ?>
    <div class="panel" style="border-style:dashed;box-shadow:none"><b>No tienes exámenes pendientes</b><p class="muted" style="margin:4px 0 0;font-size:14px">Cuando un mando te asigne uno, aparecerá aquí.</p></div>
  <?php endif; ?>
  <?php foreach ($disp as $ex): ?>
    <section class="panel">
      <span class="tag tag-acento">Pendiente</span>
      <h2 class="h-md" style="margin:10px 0 6px"><?= e($ex['titulo']) ?></h2>
      <?php if ($ex['descripcion']): ?><p class="muted"><?= nl2br(e($ex['descripcion'])) ?></p><?php endif; ?>
      <div class="stats" style="grid-template-columns:repeat(3,1fr)">
        <div class="stat"><span class="etq">Preguntas</span><b><?= examen_num_preguntas($ex) ?></b></div>
        <div class="stat"><span class="etq">Tiempo</span><b><?= min(EXAMEN_MAX_MINUTOS, (int)$ex['minutos']) ?> min</b></div>
        <div class="stat"><span class="etq">Para aprobar</span><b><?= (int)$ex['nota_minima'] ?>%</b></div>
      </div>
      <p class="muted" style="font-size:14px">Intento <?= (int)$ex['intentos_hechos'] + 1 ?> de <?= max(1, (int)$ex['intentos_max']) ?><?php if (!empty($ex['fecha_limite'])): ?> · Disponible hasta el <?= fecha_es($ex['fecha_limite']) ?> a las <?= date('H:i', strtotime($ex['fecha_limite'])) ?><?php endif; ?></p>
      <form method="post" class="form-empezar"><?= csrf_campo() ?><input type="hidden" name="accion" value="empezar"><input type="hidden" name="examen" value="<?= (int)$ex['id'] ?>">
        <button class="btn btn-acento btn-titulo" type="submit">Empezar examen</button></form>
    </section>
  <?php endforeach; ?>

  <?php if ($hechos): ?>
    <section class="panel">
      <h2 class="h-sm" style="margin-bottom:12px">Mis resultados</h2>
      <table class="tabla"><thead><tr><th>Examen</th><th>Fecha</th><th>Estado</th><th class="num">Nota</th><th></th></tr></thead><tbody>
      <?php foreach ($hechos as $h): $ap = examen_aprobado($h, $h); $esperar = $h['estado'] === 'en_curso' || examen_pendiente($h) || !$veNota($h); ?>
        <tr><td><b><?= e($h['titulo']) ?></b></td><td><?= fecha_es($h['inicio']) ?></td><td><?= e($nombresEstado[$h['estado']] ?? $h['estado']) ?></td>
          <td class="num"><?= ($h['estado'] === 'expulsado' && !examen_tiene_nota_manual($h)) || $esperar ? '—' : examen_nota($h) . '%' ?></td>
          <td><?php if ($esperar && $h['estado'] !== 'expulsado'): ?><span class="tag tag-acento">Por corregir</span><?php else: ?><span class="tag <?= $ap ? 'tag-ok' : 'tag-bad' ?>"><?= $ap ? 'Apto' : 'No apto' ?></span><?php endif; ?></td></tr>
        <?php if (trim((string)($h['comentario'] ?? '')) !== '' && !$esperar): ?>
          <tr><td colspan="5" style="padding-top:0;font-size:14px"><span class="muted">Comentario del mando:</span> <?= nl2br(e($h['comentario'])) ?></td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody></table>
    </section>
  <?php endif; ?>
</div>
<div class="modal" id="modal" hidden><div class="modal-caja" role="dialog" aria-modal="true">
  <h3 class="h-md">Antes de empezar</h3>
  <ul class="texto" style="margin:12px 0">
    <li>Mientras dure el examen <b>no podrás abrir el resto del portal</b>, ni desde otra pestaña. Si cierras la web, al volver a entrar seguirás en el examen.</li>
    <li>El tiempo empieza a contar ya y <b>no se para</b>. Cuando se acaba, el examen se entrega solo.</li>
    <li>Cada vez que cambies de pestaña, minimices o salgas de la ventana recibes un aviso. <b>Al tercer aviso quedas expulsado.</b></li>
    <li>Cada vez que empiezas gastas un intento, aunque no lo termines.</li>
  </ul>
  <div class="botonera"><button class="btn btn-titulo" type="button" data-cancelar>Ahora no</button><button class="btn btn-acento btn-titulo" type="button" data-confirmar>Empezar</button></div>
</div></div>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const m = document.getElementById('modal'); let form = null;
  document.querySelectorAll('.form-empezar').forEach(f => f.addEventListener('submit', ev => { if (f.dataset.ok) return; ev.preventDefault(); form = f; m.hidden = false; }));
  m.querySelector('[data-cancelar]').onclick = () => { m.hidden = true; };
  m.querySelector('[data-confirmar]').onclick = () => { form.dataset.ok = 1; form.submit(); };
});
</script>
<?php manual_fin();
