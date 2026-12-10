/* DOJ · JavaScript común del manual (buscador, asistente, guardado). */
(() => {
  const D = window.DOJ || { base: '', csrf: '' };
  const u = p => D.base + '/' + p.replace(/^\//, '');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const estado = document.getElementById('estado-guardado');

  /** POST JSON a la API con indicador «Guardando…». */
  async function api(ruta, datos = {}) {
    if (estado) { estado.textContent = 'GUARDANDO'; estado.classList.add('guardando'); }
    try {
      const r = await fetch(u('api/' + ruta), { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': D.csrf }, body: JSON.stringify(datos) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.error || 'Error ' + r.status);
      return j;
    } finally {
      if (estado) { estado.textContent = 'GUARDADO'; estado.classList.remove('guardando'); }
    }
  }
  window.DOJ.api = api; window.DOJ.url = u; window.DOJ.esc = esc;

  /* ---------- Buscador global (atajo «/») ---------- */
  const caja = document.querySelector('[data-buscador]');
  if (caja) {
    const inp = caja.querySelector('input'), res = caja.querySelector('.resultados');
    let t, sel = -1;
    const pintar = items => {
      sel = -1;
      res.innerHTML = items.length
        ? items.map(i => `<a href="${esc(u(i.enlace))}"><small>${esc(i.tipo)}</small>${esc(i.titulo)}${i.extra ? ` <span class="muted" style="font-size:13px">· ${esc(i.extra)}</span>` : ''}</a>`).join('')
        : '<div class="vacio">Sin resultados. Prueba con otra palabra o pregunta al asistente.</div>';
      res.classList.add('abierto');
    };
    inp.addEventListener('input', () => {
      clearTimeout(t);
      const qv = inp.value.trim();
      if (qv.length < 2) { res.classList.remove('abierto'); return; }
      t = setTimeout(async () => {
        const r = await fetch(u('api/buscar?q=' + encodeURIComponent(qv)));
        pintar(await r.json());
      }, 160);
    });
    inp.addEventListener('keydown', ev => {
      const links = [...res.querySelectorAll('a')];
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault(); sel = (sel + (ev.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
        links.forEach((l, i) => l.classList.toggle('sel', i === sel));
      } else if (ev.key === 'Enter' && links.length) { ev.preventDefault(); location.href = (links[sel] || links[0]).href; }
      else if (ev.key === 'Escape') { res.classList.remove('abierto'); inp.blur(); }
    });
    document.addEventListener('click', ev => { if (!caja.contains(ev.target)) res.classList.remove('abierto'); });
    document.addEventListener('keydown', ev => {
      if (ev.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) { ev.preventDefault(); inp.focus(); }
    });
  }

  /* ---------- Asistente del manual ---------- */
  const panel = document.querySelector('.asistente');
  if (panel) {
    const msgs = panel.querySelector('.asis-msgs'), form = panel.querySelector('form'), inp = form.querySelector('input');
    const CLAVE = 'doj-asistente';
    let historial = [];
    try { historial = JSON.parse(sessionStorage.getItem(CLAVE) || '[]'); } catch { historial = []; }
    const guardar = () => { try { sessionStorage.setItem(CLAVE, JSON.stringify(historial.slice(-20))); } catch {} };
    const burbuja = (m) => {
      const d = document.createElement('div');
      d.className = 'msg' + (m.rol === 'user' ? ' yo' : '');
      d.textContent = m.texto;
      if (m.fuentes && m.fuentes.length) {
        const f = document.createElement('div'); f.className = 'fuentes';
        f.innerHTML = '<span class="mono">Míralo en</span>' + m.fuentes.map(x => `<a href="${esc(u(x.enlace))}">${esc(x.titulo)}</a>`).join('');
        d.appendChild(f);
      }
      msgs.appendChild(d); msgs.scrollTop = msgs.scrollHeight; return d;
    };
    const saludo = { rol: 'assistant', texto: 'Hola. Pregúntame lo que necesites del manual: procedimientos, artículos del Código Penal, condenas, códigos o plantillas.\n\nSi la duda es sobre un caso concreto que el manual no cubre, te diré que lo consultes con un superior.' };
    const pintarTodo = () => { msgs.innerHTML = ''; burbuja(saludo); historial.forEach(burbuja); };
    document.querySelector('[data-asistente-abrir]').addEventListener('click', () => { panel.classList.add('abierto'); pintarTodo(); inp.focus(); });
    panel.querySelector('[data-asistente-cerrar]').addEventListener('click', () => panel.classList.remove('abierto'));
    panel.querySelector('[data-asistente-nuevo]').addEventListener('click', () => { historial = []; guardar(); pintarTodo(); });
    form.addEventListener('submit', async ev => {
      ev.preventDefault();
      const texto = inp.value.trim(); if (!texto) return;
      inp.value = '';
      const yo = { rol: 'user', texto }; historial.push(yo); burbuja(yo);
      const espera = burbuja({ rol: 'assistant', texto: 'Buscando en el manual…' });
      try {
        const r = await api('asistente', { pregunta: texto, historial: historial.slice(-8, -1) });
        espera.remove();
        const m = { rol: 'assistant', texto: r.respuesta, fuentes: r.fuentes || [] };
        historial.push(m); burbuja(m); guardar();
      } catch (e) { espera.textContent = 'No he podido responder: ' + e.message; }
    });
  }
})();
