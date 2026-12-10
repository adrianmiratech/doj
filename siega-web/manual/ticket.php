<?php
/* Conversación guardada de un ticket cerrado (solo mandos). */
require_once __DIR__ . '/../inc/bootstrap.php';
$t = fila('SELECT * FROM tickets WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
$yo = manual_inicio('Ticket', 'mando');
if (!es_mando($yo)) { echo '<div class="panel">Solo para mandos.</div>'; manual_fin(); exit; }
if (!$t) { echo '<div class="panel">Ese ticket no existe.</div>'; manual_fin(); exit; }
$msgs = json_decode((string)$t['transcripcion'], true) ?: [];
$num = '#' . str_pad((string)$t['id'], 4, '0', STR_PAD_LEFT);
?>
<p><a href="<?= e(url('manual/mando?t=tickets&e=todos')) ?>">← Volver a los tickets</a></p>
<section class="panel">
  <div class="panel-cab"><div><span class="tag <?= $t['estado'] === 'abierto' ? 'tag-acento' : '' ?>"><?= e($t['estado']) ?></span>
    <h1 class="h-md" style="display:inline;margin-left:8px">Ticket <?= $num ?> · <?= e($t['asunto']) ?></h1></div></div>
  <div class="stats" style="grid-template-columns:repeat(4,1fr)">
    <div class="stat"><span class="etq">Tipo</span><b style="font-size:15px"><?= e(ticket_tipo_nombre($t['tipo'])) ?></b></div>
    <div class="stat"><span class="etq">Abierto por</span><b style="font-size:15px">@<?= e($t['usuario']) ?></b><small class="muted"><?= date('d/m/y H:i', strtotime($t['abierto'])) ?></small></div>
    <div class="stat"><span class="etq">Atendido por</span><b style="font-size:15px"><?= e((string)($t['reclamado_por'] ?: '—')) ?></b></div>
    <div class="stat"><span class="etq">Cerrado por</span><b style="font-size:15px"><?= e((string)($t['cerrado_por'] ?: '—')) ?></b><small class="muted"><?= $t['cerrado'] ? date('d/m/y H:i', strtotime($t['cerrado'])) : '' ?></small></div>
  </div>
  <?php if (trim((string)$t['descripcion']) !== ''): ?><div class="aviso" style="white-space:pre-line"><b>Descripción inicial:</b> <?= e($t['descripcion']) ?></div><?php endif; ?>
  <?php if (trim((string)$t['motivo_cierre']) !== ''): ?><p><b>Motivo del cierre:</b> <?= e($t['motivo_cierre']) ?></p><?php endif; ?>
</section>
<section class="panel transcripcion">
  <h2 class="h-sm" style="margin-bottom:12px">Conversación (<?= count($msgs) ?> mensajes)</h2>
  <?php if (!$msgs): ?><p class="muted"><?= $t['estado'] === 'abierto' ? 'El ticket sigue abierto: la conversación se guarda al cerrarlo.' : 'No hay mensajes.' ?></p><?php endif; ?>
  <?php $ant = null; foreach ($msgs as $m): $mismo = $ant === ($m['autor'] ?? ''); $ant = $m['autor'] ?? ''; ?>
    <div class="tmsg<?= $mismo ? ' seguido' : '' ?><?= !empty($m['bot']) ? ' bot' : '' ?>">
      <?php if (!$mismo): ?><div class="tmsg-cab"><span class="avatar" style="width:30px;height:30px;font-size:13px"><?= e(iniciales((string)($m['nombre'] ?? $m['autor'] ?? '?'))) ?></span>
        <b><?= e((string)($m['nombre'] ?? $m['autor'] ?? '?')) ?></b><?php if (!empty($m['staff'])): ?> <span class="tag tag-acento">DOJ</span><?php endif; ?><?php if (!empty($m['bot'])): ?> <span class="tag">BOT</span><?php endif; ?>
        <small class="muted"><?= e(date('d/m/y H:i', strtotime((string)($m['fecha'] ?? 'now')))) ?></small></div><?php endif; ?>
      <?php if (trim((string)($m['texto'] ?? '')) !== ''): ?><div class="tmsg-txt"><?= nl2br(e((string)$m['texto'])) ?></div><?php endif; ?>
      <?php foreach ((array)($m['embeds'] ?? []) as $em): ?><div class="tmsg-embed"><?= e((string)$em) ?></div><?php endforeach; ?>
      <?php foreach ((array)($m['adjuntos'] ?? []) as $a): ?><div><a href="<?= e((string)$a) ?>" target="_blank" rel="noopener noreferrer">📎 <?= e(basename(parse_url((string)$a, PHP_URL_PATH) ?: 'adjunto')) ?></a></div><?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</section>
<?php manual_fin();
