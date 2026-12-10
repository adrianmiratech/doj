<?php
/* Plantilla común del portal de gestión: barra lateral, barra superior y asistente. */

function head_html(string $titulo): void { ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title><?= e($titulo) ?></title>
<link rel="icon" href="<?= e(url('assets/img/logo.svg')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;500;600;700&family=Barlow+Condensed:ital,wght@0,700;0,800;1,700;1,800&family=JetBrains+Mono:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=5">
<script>window.DOJ = { base: <?= json_encode(base()) ?>, csrf: <?= json_encode(csrf()) ?> };</script>
<script>
/* Tema claro/oscuro: elección guardada o, si no hay, el tema del sistema. Va en <head> para que no parpadee. */
(() => {
  const html = document.documentElement, mq = matchMedia('(prefers-color-scheme: dark)');
  const leer = () => { try { return localStorage.getItem('doj-tema'); } catch { return null; } };
  const aplicar = () => { const t = leer(); html.dataset.tema = t === 'claro' || t === 'oscuro' ? t : (mq.matches ? 'oscuro' : 'claro'); };
  aplicar();
  mq.addEventListener?.('change', aplicar);
  window.DOJ.tema = v => { try { v ? localStorage.setItem('doj-tema', v) : localStorage.removeItem('doj-tema'); } catch {} aplicar(); document.dispatchEvent(new Event('doj-tema')); };
  document.addEventListener('click', ev => {
    if (ev.target.closest('[data-tema-toggle]')) window.DOJ.tema(html.dataset.tema === 'oscuro' ? 'claro' : 'oscuro');
  });
})();
</script>
</head>
<?php }

function boton_tema(): string {
    return '<button type="button" class="tema-btn" data-tema-toggle aria-label="Cambiar entre modo claro y oscuro" title="Modo claro / oscuro">'
        . str_replace('<svg', '<svg class="sol"', icono('sol')) . str_replace('<svg', '<svg class="luna"', icono('luna')) . '</button>';
}

function manual_inicio(string $titulo, string $activo): array {
    $u = exigir_usuario();
    $totalAp = (int)valor("SELECT COUNT(*) FROM apartados WHERE contenido IS NOT NULL AND contenido <> ''");
    $dom = (int)valor('SELECT COUNT(*) FROM dominados WHERE usuario_id = ?', [$u['id']]);
    $pct = $totalAp ? round($dom * 100 / $totalAp) : 0;
    $pend = pendientes_repaso((int)$u['id']);
    $nExam = count(examenes_disponibles((int)$u['id']));
    $sig = cfg('siglas');
    head_html("$titulo · " . nombre_portal() . " $sig");
    $nav = [
        'Normativa' => [
            ['panel', 'Panel', 'panel', 'manual/panel'],
            ['temario', 'Procedimientos', 'libro', 'manual/temario'],
            ['codigo-penal', 'Código Penal', 'balanza', 'manual/codigo-penal'],
            ['checklists', 'Checklist procedimientos', 'check', 'manual/checklists'],
            ['plantillas', 'Plantillas', 'plantilla', 'manual/plantillas'],
            ['notas', 'Notas extras', 'nota', 'manual/notas'],
        ],
        'Herramientas' => [
            ['examenes', 'Exámenes', 'examen', 'manual/examen', $nExam],
            ['repaso', 'Repaso', 'capas', 'manual/repaso', $pend],
            ['test', 'Test', 'test', 'manual/test'],
            ['huecos', 'Huecos', 'huecos', 'manual/huecos'],
        ],
        'Juzgado' => [
            ['agenda', 'Agenda judicial', 'calendario', 'manual/agenda', puede_gestionar('agenda_gestionar', $u) ? (int)valor("SELECT COUNT(*) FROM agenda WHERE estado = 'solicitada'") : 0],
            ['citaciones', 'Citaciones', 'persona', 'manual/citaciones'],
            ['sentencias', 'Sentencias', 'mazo', 'manual/sentencias'],
        ],
        'Miembro' => [['anuncios', 'Anuncios', 'alerta', 'manual/anuncios', (int)valor('SELECT COUNT(*) FROM anuncios WHERE fecha > ?', [$_SESSION['anuncios_visto'] ?? date('Y-m-d H:i:s', strtotime('-3 days'))])],
                      ['expediente', 'Mi expediente', 'expediente', 'manual/expediente']],
    ];
    // Juzgado: cada rango ve solo las secciones que tiene permitidas (Ajustes › Juzgado)
    $nav['Juzgado'] = array_values(array_filter($nav['Juzgado'], fn($it) => puede_gestionar("{$it[0]}_ver", $u)));
    if (!$nav['Juzgado']) unset($nav['Juzgado']);
    if (es_mando($u)) $nav['Miembro'][] = ['mando', 'Panel de mando', 'mando', 'manual/mando'];
    ?>
<body>
<a class="saltar" href="#contenido">Saltar al contenido</a>
<div class="app">
  <aside class="lateral" id="lateral">
    <a class="marca" href="<?= e(url('manual/panel')) ?>"><img src="<?= e(url('assets/img/logo.svg')) ?>" alt=""><span><b><?= e(mb_strtoupper(nombre_portal())) ?> <?= e($sig) ?></b><small>Departamento de Justicia · <?= e(cfg('servidor')) ?></small></span></a>
    <div class="progreso-mini" title="Temario dominado: <?= $pct ?>%"><span style="width:<?= $pct ?>%"></span></div>
    <nav class="lateral-nav" aria-label="Menú del portal">
    <?php foreach ($nav as $grupo => $items): ?>
      <div class="nav-grupo"><span><?= e($grupo) ?></span></div>
      <?php foreach ($items as $it): ?>
        <a class="nav-item<?= $activo === $it[0] ? ' activo' : '' ?>" href="<?= e(url($it[3])) ?>"><?= icono($it[2]) ?><?= e($it[1]) ?><?php if (!empty($it[4])): ?><span class="badge"><?= (int)$it[4] ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </nav>
    <div class="usuario-flota">
      <div class="usuario-card">
        <a class="usuario-link" href="<?= e(url('manual/expediente')) ?>" title="Mi expediente">
          <span class="avatar"><?= e(iniciales($u['personaje'])) ?><i class="punto-online" aria-hidden="true"></i></span>
          <span class="usuario-txt"><b><?= e($u['personaje']) ?></b><small><?= e($u['rango']) ?></small>
            <em class="usuario-rol rol-<?= e($u['rol']) ?>"><?= e(['miembro' => 'Miembro', 'mando' => 'Mando', 'admin' => 'Admin'][$u['rol']] ?? $u['rol']) ?></em></span>
        </a>
        <a class="usuario-salir" href="<?= e(url('manual/entrar?salir=1')) ?>" title="Cerrar sesión" aria-label="Cerrar sesión"><?= icono('salir') ?></a>
      </div>
    </div>
  </aside>
  <div class="principal">
    <header class="barra">
      <button class="btn btn-sm solo-movil" type="button" onclick="document.getElementById('lateral').classList.toggle('abierto')" aria-label="Menú"><?= icono('menu') ?></button>
      <h2><?= e($titulo) ?></h2>
      <div class="buscador" data-buscador>
        <?= str_replace('<svg', '<svg class="lupa"', icono('buscar')) ?>
        <input type="search" placeholder="Buscar normativa, artículo o código…" aria-label="Buscar en la normativa" autocomplete="off">
        <span class="kbd">/</span>
        <div class="resultados" role="listbox"></div>
      </div>
      <span class="estado-guardado" id="estado-guardado">GUARDADO</span>
      <?= boton_tema() ?>
    </header>
    <main class="contenido" id="contenido">
<?php
    return $u;
}

function manual_fin(): void { ?>
    </main>
  </div>
</div>
<button class="asistente-btn" type="button" data-asistente-abrir aria-label="Abrir el asistente"><?= icono('robot') ?></button>
<section class="asistente" aria-label="Asistente">
  <div class="asis-cab">
    <span class="avatar" style="background:var(--accent)"><?= icono('robot') ?></span>
    <span><b>Asistente del DOJ</b><small>● Responde al momento</small></span>
    <button type="button" data-asistente-nuevo title="Nueva conversación"><?= icono('editar') ?></button>
    <button type="button" data-asistente-cerrar title="Cerrar" style="margin-left:6px"><?= icono('cerrar') ?></button>
  </div>
  <div class="asis-msgs"></div>
  <form class="asis-form"><input type="text" placeholder="Escribe tu pregunta…" maxlength="500" aria-label="Pregunta"><button type="submit" aria-label="Enviar">↑</button></form>
  <div class="asis-nota">Responde con la normativa y las notas, pero puede equivocarse: comprueba la fuente.</div>
</section>
<script src="<?= e(url('assets/js/app.js')) ?>?v=2"></script>
</body>
</html>
<?php }
