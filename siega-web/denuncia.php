<?php
require_once __DIR__ . '/inc/bootstrap.php';
$sig = cfg('siglas');
$err = null; $hecho = false; $v = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_csrf();
    $c = fn($k, $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $d = ['nombre' => $c('nombre', 80), 'telefono' => $c('telefono', 30), 'fecha' => $c('fecha', 20), 'lugar' => $c('lugar', 150),
          'acusados' => $c('acusados', 1000), 'relato' => $c('relato', 5000), 'pruebas' => $c('pruebas', 2000), 'testigos' => $c('testigos', 1000)];
    $recientes = (int)valor('SELECT COUNT(*) FROM denuncias WHERE ip = ? AND creada > ?', [ip_cliente(), date('Y-m-d H:i:s', time() - 3600)]);
    if (!empty($_POST['web'])) $hecho = true; // trampa anti-bots: fingimos éxito
    elseif ($recientes >= 3) $err = 'Has enviado varias denuncias en la última hora. Espera un poco.';
    elseif (!$d['nombre'] || !$d['telefono'] || !$d['fecha'] || !$d['lugar'] || !$d['acusados'] || !$d['relato']) $err = 'Rellena todos los campos obligatorios (*).';
    elseif (mb_strlen($d['relato']) < 30) $err = 'Cuenta lo que pasó con un poco más de detalle.';
    elseif (empty($_POST['verdad'])) $err = 'Tienes que confirmar que lo que cuentas es verdad.';
    else {
        q('INSERT INTO denuncias (nombre, telefono, fecha_hechos, lugar, acusados, relato, pruebas, testigos, estado, creada, ip) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$d['nombre'], $d['telefono'], str_replace('T', ' ', $d['fecha']), $d['lugar'], $d['acusados'], $d['relato'], $d['pruebas'], $d['testigos'], 'nueva', ahora(), ip_cliente()]);
        $hecho = true; $num = db()->lastInsertId();
        actividad('Denuncia recibida', "#$num de {$d['nombre']} contra {$d['acusados']}", 'publico', $d['nombre']);
        discord_encolar('aviso_direccion', ['ajuste' => 'aviso_denuncias', 'titulo' => "🗂️ Denuncia nueva #$num",
            'texto' => "**Denunciante:** {$d['nombre']}
**Contra:** " . mb_substr($d['acusados'], 0, 300) . "
**Lugar:** {$d['lugar']}

" . mb_substr($d['relato'], 0, 600) . (mb_strlen($d['relato']) > 600 ? '…' : ''),
            'enlace' => 'manual/mando?t=denuncias']);
    }
}
head_html("Denuncia a un miembro · $sig");
?>
<body>
<div class="franja"><a href="<?= e(url('')) ?>"><img src="<?= e(url('assets/img/logo.svg')) ?>" alt="<?= e($sig) ?>"></a><span><span class="acento"><?= e($sig) ?></span> · Denuncia a un miembro</span><span style="margin-left:auto"><?= boton_tema() ?></span></div>
<main class="form-denuncia panel" id="contenido">
<?php if ($hecho): ?>
  <h1 class="h-md">DENUNCIA ENVIADA</h1>
  <p>Gracias. La dirección del <?= e($sig) ?> la revisará y se pondrá en contacto contigo en el juego<?= isset($num) ? ' (referencia <strong>#' . (int)$num . '</strong>)' : '' ?>.</p>
  <a class="btn btn-acento" href="<?= e(url('')) ?>">Volver a la web</a>
<?php else: ?>
  <h1 class="h-md">DENUNCIA A UN MIEMBRO DEL <?= e($sig) ?></h1>
  <p class="muted">Para denunciar la actuación de un juez, fiscal, abogado o cualquier miembro del <?= e(cfg('nombre_largo')) ?>. Cuenta lo que pasó con el mayor detalle posible.</p>
  <div class="alerta alerta-info">🔒 Solo la lee la dirección del <?= e($sig) ?>. El miembro denunciado y el resto del departamento no la ven.</div>
  <p class="muted" style="font-size:13px">Las denuncias contra otro civil no van aquí: se ponen en comisaría.</p>
  <?php if ($err): ?><div class="alerta alerta-error"><?= e($err) ?></div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_campo() ?>
    <h3>Tus datos</h3>
    <div class="fila-campos">
      <div class="campo"><label for="nombre">Tu nombre en el juego *</label><input id="nombre" name="nombre" maxlength="80" placeholder="Jack Sullivan" value="<?= e($v['nombre'] ?? '') ?>" required></div>
      <div class="campo"><label for="telefono">Tu teléfono en el juego *</label><input id="telefono" name="telefono" maxlength="30" value="<?= e($v['telefono'] ?? '') ?>" required></div>
    </div>
    <h3>Qué pasó</h3>
    <div class="fila-campos">
      <div class="campo"><label for="fecha">Fecha y hora de los hechos *</label><input id="fecha" type="datetime-local" name="fecha" value="<?= e($v['fecha'] ?? '') ?>" required></div>
      <div class="campo"><label for="lugar">Lugar *</label><input id="lugar" name="lugar" maxlength="150" placeholder="Sala 2 del Tribunal de Los Santos…" value="<?= e($v['lugar'] ?? '') ?>" required></div>
    </div>
    <div class="campo"><label for="acusados">Miembro o miembros que denuncias *</label><textarea id="acusados" name="acusados" maxlength="1000" style="min-height:70px" placeholder="Nombre, número o, si no lo sabes, su cargo y cómo era." required><?= e($v['acusados'] ?? '') ?></textarea></div>
    <div class="campo"><label for="relato">Cuéntalo todo *</label><textarea id="relato" name="relato" maxlength="5000" style="min-height:180px" data-contador required><?= e($v['relato'] ?? '') ?></textarea><span class="ayuda" data-contador-de="relato">0/5000</span></div>
    <div class="campo"><label for="pruebas">Pruebas (opcional)</label><textarea id="pruebas" name="pruebas" maxlength="2000" style="min-height:70px" placeholder="Enlaces a vídeos o capturas."><?= e($v['pruebas'] ?? '') ?></textarea></div>
    <div class="campo"><label for="testigos">Testigos (opcional)</label><textarea id="testigos" name="testigos" maxlength="1000" style="min-height:70px"><?= e($v['testigos'] ?? '') ?></textarea></div>
    <div class="trampa" aria-hidden="true"><label>Web <input name="web" tabindex="-1" autocomplete="off"></label></div>
    <label class="check-linea"><input type="checkbox" name="verdad" value="1" <?= !empty($v['verdad']) ? 'checked' : '' ?>> Lo que cuento es verdad. Sé que una denuncia falsa puede tener consecuencias.</label>
    <button class="btn btn-acento btn-titulo" type="submit">Enviar la denuncia</button>
  </form>
  <script>
    const t = document.getElementById('relato'), c = document.querySelector('[data-contador-de]');
    const f = () => c.textContent = t.value.length + '/5000'; t.addEventListener('input', f); f();
  </script>
<?php endif; ?>
</main>
</body>
</html>
