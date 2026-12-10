<?php
/* Anuncios internos: espejo del canal 📌・anuncios-internos de Discord. Los mandos pueden publicar desde aquí. */
require_once __DIR__ . '/../inc/bootstrap.php';
$yo = usuario();
if ($yo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    if (!es_mando($yo) || $yo['estado'] !== 'activa') { http_response_code(403); exit('Solo mandos.'); }
    $titulo = mb_substr(trim((string)($_POST['titulo'] ?? '')), 0, 200); $texto = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 3800);
    $mencion = in_array($_POST['mencion'] ?? '', ['', 'personal', 'everyone'], true) ? $_POST['mencion'] : '';
    if ($texto === '') flash('Escribe el anuncio.', 'error');
    else {
        discord_encolar('anuncio', ['titulo' => $titulo, 'texto' => $texto, 'por' => $yo['personaje'], 'rango' => $yo['rango'], 'mencion' => $mencion]);
        actividad('Publicar anuncio', $titulo ?: mb_substr($texto, 0, 80));
        flash('Anuncio enviado: el bot lo publica en Discord en unos segundos y aparecerá aquí.');
    }
    redirigir('manual/anuncios');
}
$u = manual_inicio('Anuncios', 'anuncios');
$_SESSION['anuncios_visto'] = ahora();
$f = flash();
$lista = filas('SELECT * FROM anuncios ORDER BY fecha DESC, id DESC LIMIT 60');
/* Formato básico de Discord: **negrita**, *cursiva*, __subrayado__, enlaces y menciones limpias */
$md = function (string $t): string {
    $t = e($t);
    $t = preg_replace('/\*\*(.+?)\*\*/s', '<b>$1</b>', $t);
    $t = preg_replace('/__(.+?)__/s', '<u>$1</u>', $t);
    $t = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<i>$1</i>', $t);
    $t = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $t);
    $t = preg_replace('/&lt;[@#][&!]?\d+&gt;/', '<span class="mencion">@mención</span>', $t);
    return nl2br($t);
};
?>
<div class="mando-cab"><div><span class="kicker">Comunicación interna</span><h1 class="h-lg titulo-pag">Anuncios</h1>
  <p class="intro" style="margin-bottom:0">Lo que se publica en <b>📌・anuncios-internos</b> de Discord aparece aquí, y lo que publica un mando desde aquí sale en Discord.</p></div></div>
<?php if ($f): ?><div class="alerta alerta-<?= $f[0] === 'ok' ? 'ok' : 'error' ?>"><?= e($f[1]) ?></div><?php endif; ?>
<?php if (es_mando($u)): ?>
<details class="editable"><summary><?= icono('editar') ?> Publicar un anuncio</summary><div>
  <form method="post"><?= csrf_campo() ?>
    <div class="campo"><label>Título (opcional)</label><input name="titulo" maxlength="200"></div>
    <div class="campo"><label>Anuncio</label><textarea name="texto" required maxlength="3800" style="min-height:120px"></textarea><span class="ayuda">Admite el formato de Discord: **negrita**, *cursiva*, __subrayado__.</span></div>
    <div class="campo"><label>Avisar</label><div class="pestanas">
      <label class="chip"><input type="radio" name="mencion" value="" checked> Sin mencionar</label>
      <label class="chip"><input type="radio" name="mencion" value="personal"> @Personal DOJ</label>
      <label class="chip"><input type="radio" name="mencion" value="everyone"> @everyone</label></div></div>
    <button class="btn btn-acento btn-titulo">Publicar en Discord</button></form>
</div></details>
<?php endif; ?>
<?php if (!$lista): ?><div class="panel muted">Aún no hay anuncios. En cuanto se publique uno en Discord aparecerá aquí.</div><?php endif; ?>
<div class="anuncios">
<?php foreach ($lista as $a): $adj = json_decode((string)$a['adjuntos'], true) ?: []; ?>
  <article class="panel anuncio">
    <header class="anuncio-cab">
      <?php if ($a['autor_avatar']): ?><img class="anuncio-av" src="<?= e($a['autor_avatar']) ?>" alt="" loading="lazy"><?php else: ?><span class="avatar"><?= e(iniciales($a['autor'])) ?></span><?php endif; ?>
      <div><b><?= e($a['autor']) ?></b><small class="muted"><?= fecha_es($a['fecha']) ?> · <?= date('H:i', strtotime($a['fecha'])) ?><?= $a['editado'] ? ' · editado' : '' ?></small></div>
    </header>
    <?php if ($a['titulo']): ?><h2 class="h-sm" style="margin:10px 0 4px"><?= e($a['titulo']) ?></h2><?php endif; ?>
    <div class="anuncio-txt"><?= $md((string)$a['contenido']) ?></div>
    <?php foreach ($adj as $url): $img = preg_match('/\.(png|jpe?g|gif|webp)(\?|$)/i', $url); ?>
      <?php if ($img): ?><img class="anuncio-img" src="<?= e($url) ?>" alt="" loading="lazy"><?php else: ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer">📎 Adjunto</a><?php endif; ?>
    <?php endforeach; ?>
  </article>
<?php endforeach; ?>
</div>
<?php manual_fin();
