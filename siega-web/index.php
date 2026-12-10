<?php
require __DIR__ . '/inc/bootstrap.php';
$S = $GLOBALS['SITIO']; $sig = cfg('siglas');
$iconosDiv = ['mazo', 'balanza', 'escudo', 'ojo'];
$imgsZona = ['zona-ls.svg', 'zona-ss.svg'];
head_html("$sig · Departamento de Justicia de San Andreas");
?>
<body>
<a class="saltar" href="#contenido">Saltar al contenido</a>
<header class="mast" id="inicio">
  <a class="marca" href="#inicio"><img src="<?= e(url('assets/img/logo.svg')) ?>" alt=""><span><b><?= e($sig) ?></b><small>Department of Justice</small></span></a>
  <button class="menu-btn" type="button" aria-label="Menú" onclick="this.nextElementSibling.classList.toggle('abierto')"><?= icono('menu') ?></button>
  <nav>
    <a class="l" href="#departamento">El departamento</a>
    <a class="l" href="#sedes">Sedes</a>
    <a class="l" href="#divisiones">Divisiones</a>
    <a class="l" href="#servicio">En servicio</a>
    <a class="l" href="#ciudadanos">Ciudadanos</a>
    <a class="l" href="#unete">Únete</a>
    <?= boton_tema() ?>
    <a class="btn btn-negro btn-sm" href="<?= e(url('manual')) ?>"><?= icono('libro') ?> Portal del <?= e(cfg('siglas')) ?> <?= icono('flecha') ?></a>
  </nav>
</header>

<main id="contenido">
  <section class="hero">
    <div class="hero-bg"></div>
    <span class="kicker"><?= e($S['hero']['kicker']) ?></span>
    <h1 class="h-xl"><?= e($S['hero']['titulo'][0]) ?><br><?= e($S['hero']['titulo'][1]) ?><br><span class="acento"><?= e($S['hero']['titulo'][2]) ?></span></h1>
    <p class="sub"><?= e($S['hero']['subtitulo']) ?></p>
    <div class="acciones">
      <a class="btn btn-acento" href="<?= e(url('manual')) ?>">Acceso miembros <?= icono('flecha') ?></a>
      <a class="btn" href="<?= e(url('denuncia')) ?>"><?= icono('editar') ?> Presentar una denuncia</a>
    </div>
    <div class="hero-pie" style="margin-top:60px">
      <span class="mono"><span class="acento"><?= icono('pin') ?></span> <?= e($S['hero']['sedes'][0]) ?> <span class="acento">/</span> <?= e($S['hero']['sedes'][1]) ?></span>
      <a class="mono" href="#departamento">Explorar el departamento <span class="acento">↓</span></a>
    </div>
  </section>

  <section class="seccion" id="departamento">
    <div class="dos-col">
      <div>
        <span class="kicker">Quiénes somos</span>
        <h2 class="h-lg" style="margin:18px 0 26px"><?= e($S['quienes']['titulo'][0]) ?><br><?= e($S['quienes']['titulo'][1]) ?></h2>
        <?php foreach ($S['quienes']['parrafos'] as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
        <a class="btn" href="#sedes" style="margin-top:12px">Ver sedes <?= icono('abajo') ?></a>
      </div>
      <div class="tarjeta-img"><div class="etq"><span class="mono"><?= e($S['quienes']['etiqueta'][0]) ?></span><b><?= e($S['quienes']['etiqueta'][1]) ?></b></div></div>
    </div>
  </section>

  <section class="seccion seccion-blanca" id="sedes">
    <div class="cabecera-sec"><span class="kicker">Sedes judiciales</span></div>
    <div class="zonas">
      <?php foreach ($S['sedes'] as $i => $z): ?>
      <article class="zona" style="background-image:url(<?= e(url('assets/img/' . ($imgsZona[$i] ?? $imgsZona[0]))) ?>)">
        <span class="mono">Sede judicial</span>
        <h3 class="h-md"><?= e($z['nombre']) ?></h3>
        <p><?= e($z['texto']) ?></p>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="seccion seccion-oscura" id="divisiones">
    <div class="cabecera-sec"><span class="kicker">Organización del departamento</span><h2 class="h-lg" style="margin-top:18px">DIVISIONES.</h2></div>
    <div class="divisiones">
      <?php foreach ($S['divisiones'] as $i => $d): ?>
      <article class="division">
        <span class="ico"><?= icono($iconosDiv[$i % 4]) ?></span>
        <span class="mono"><?= e($d['area']) ?></span>
        <h3 class="h-md"><?= e($d['siglas']) ?></h3>
        <p><?= e($d['texto']) ?></p>
      </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="seccion" id="servicio">
    <div class="cabecera-sec" style="display:flex;justify-content:space-between;align-items:end;gap:20px;flex-wrap:wrap">
      <div><span class="kicker">Galería del tribunal</span><h2 class="h-lg" style="margin-top:18px">EN SERVICIO.</h2></div>
      <span class="mono" id="galeria-cuenta">01 / <?= str_pad((string)count($S['galeria']), 2, '0', STR_PAD_LEFT) ?></span>
    </div>
    <div class="galeria">
      <div class="galeria-pista" id="galeria">
        <?php foreach ($S['galeria'] as $i => $g):
          $img = $g['img'] ? url('assets/img/galeria/' . $g['img']) : url('assets/img/' . ['sala.svg','hero.svg','zona-ls.svg','zona-ss.svg'][$i % 4]); ?>
        <figure class="foto" style="margin:0;background-image:url(<?= e($img) ?>)">
          <figcaption><span class="num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span><span class="h-sm"><?= e($g['titulo']) ?></span></figcaption>
        </figure>
        <?php endforeach; ?>
      </div>
      <div class="galeria-ctrl"><button type="button" data-gal="-1" aria-label="Anterior">←</button><button type="button" data-gal="1" aria-label="Siguiente">→</button></div>
    </div>
  </section>

  <section class="seccion seccion-blanca" id="ciudadanos">
    <div class="cabecera-sec"><span class="kicker">Atención ciudadana</span><h2 class="h-lg" style="margin-top:18px">PARA CIUDADANOS.</h2></div>
    <div class="ciudadanos">
      <div class="caja">
        <h3 class="h-md">CÓMO PEDIR AYUDA</h3>
        <p><?= e($S['ciudadanos']['ayuda']) ?></p>
        <div class="contacto"><?= e(cfg('contacto_ic')) ?></div>
      </div>
      <div class="caja caja-acento">
        <h3 class="h-md">¿PROBLEMAS CON UN MIEMBRO DEL <?= e($sig) ?>?</h3>
        <p><?= e($S['ciudadanos']['denuncia']) ?></p>
        <a class="btn btn-negro" href="<?= e(url('denuncia')) ?>"><?= icono('editar') ?> Presentar una denuncia</a>
      </div>
    </div>
  </section>

  <section class="seccion seccion-oscura unete" id="unete">
    <span class="kicker">Ingreso en el departamento</span>
    <h2 class="h-xl" style="margin-top:22px">ÚNETE AL <span class="acento"><?= e($sig) ?>.</span></h2>
    <p><?= e($S['unete']) ?></p>
    <a class="btn btn-acento" href="<?= e(cfg('discord_url')) ?>" target="_blank" rel="noopener">Acceder a Discord <?= icono('flecha') ?></a>
  </section>
</main>

<footer class="pie">
  <a href="#inicio" class="marca" style="margin:0"><img src="<?= e(url('assets/img/logo.svg')) ?>" alt=""><span style="color:#fff"><?= e(cfg('nombre_largo')) ?> · <?= e(cfg('servidor')) ?></span></a>
  <span><a href="<?= e(url('manual')) ?>">Portal del personal</a><a href="<?= e(url('denuncia')) ?>">Denuncias</a><a href="#inicio">Volver arriba ↑</a></span>
</footer>
<script>
(() => {
  const pista = document.getElementById('galeria'), cuenta = document.getElementById('galeria-cuenta');
  const total = pista.children.length, pad = n => String(n).padStart(2, '0');
  const paso = () => pista.children[0].getBoundingClientRect().width + 20;
  document.querySelectorAll('[data-gal]').forEach(b => b.addEventListener('click', () => pista.scrollBy({ left: paso() * +b.dataset.gal, behavior: 'smooth' })));
  pista.addEventListener('scroll', () => { cuenta.textContent = pad(Math.min(total, Math.round(pista.scrollLeft / paso()) + 1)) + ' / ' + pad(total); }, { passive: true });
  document.querySelectorAll('.mast nav a').forEach(a => a.addEventListener('click', () => a.parentElement.classList.remove('abierto')));
})();
</script>
</body>
</html>
