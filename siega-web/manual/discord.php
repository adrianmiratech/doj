<?php
/* Entrar con Discord (OAuth2, permiso «identify»: solo se lee el ID y el nombre).
 * - Cuenta ya vinculada a ese Discord → entra.
 * - Cuenta creada a mano con ese nombre y sin vincular → se vincula y entra.
 * - Sin cuenta → se crea pendiente de aprobación (o activa si viene de /contratar, que ya la habrá creado). */
require_once __DIR__ . '/../inc/bootstrap.php';

$fallo = function (string $msg) { flash($msg, 'error'); redirigir('manual/entrar'); };
if (!discord_oauth_listo()) $fallo('El acceso con Discord aún no está configurado. Avisa a la administración.');

// 1) Ir a Discord (con ?vincular=1 y sesión iniciada: vincula la cuenta actual en vez de entrar)
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $_SESSION['oauth_state'] = bin2hex(random_bytes(16));
    $_SESSION['oauth_vincular'] = !empty($_GET['vincular']) && usuario() ? (int)usuario()['id'] : 0;
    header('Location: https://discord.com/oauth2/authorize?' . http_build_query([
        'response_type' => 'code', 'client_id' => ajuste('discord_client_id'), 'scope' => 'identify',
        'state' => $_SESSION['oauth_state'], 'redirect_uri' => discord_redirect_uri(), 'prompt' => 'none',
    ]));
    exit;
}

// 2) Vuelta de Discord
if (isset($_GET['error'])) $fallo('Has cancelado el acceso con Discord.');
if (!hash_equals((string)($_SESSION['oauth_state'] ?? ''), (string)($_GET['state'] ?? ''))) $fallo('La sesión ha caducado. Vuelve a pulsar «Entrar con Discord».');
unset($_SESSION['oauth_state']);

[$c, $tok] = http_json('POST', 'https://discord.com/api/oauth2/token', [
    'client_id' => ajuste('discord_client_id'), 'client_secret' => ajuste('discord_client_secret'),
    'grant_type' => 'authorization_code', 'code' => (string)$_GET['code'], 'redirect_uri' => discord_redirect_uri(),
], [], true);
if ($c !== 200 || empty($tok['access_token'])) { actividad('Error al entrar con Discord', 'Token: HTTP ' . $c . ' ' . json_encode($tok), 'sistema', 'Sistema'); $fallo('Discord no ha aceptado el acceso. Revisa la configuración en Ajustes.'); }
[$c, $yo] = http_json('GET', 'https://discord.com/api/users/@me', null, ['Authorization: Bearer ' . $tok['access_token']]);
if ($c !== 200 || empty($yo['id'])) $fallo('No he podido leer tu cuenta de Discord. Prueba otra vez.');

$did = (string)$yo['id']; $nombre = (string)$yo['username']; $visible = trim((string)($yo['global_name'] ?? '')) ?: $nombre;

// Vincular la cuenta con la que ya se ha entrado
$vinc = (int)($_SESSION['oauth_vincular'] ?? 0); unset($_SESSION['oauth_vincular']);
if ($vinc && ($yoCta = usuario()) && (int)$yoCta['id'] === $vinc) {
    $otra = fila('SELECT id, personaje FROM usuarios WHERE discord_id = ? AND id <> ?', [$did, $vinc]);
    if ($otra) { flash("Esa cuenta de Discord (@$nombre) ya está vinculada a «{$otra['personaje']}». Pide a administración que la desvincule primero.", 'error'); redirigir('manual/expediente'); }
    q('UPDATE usuarios SET discord_id = ? WHERE id = ?', [$did, $vinc]);
    actividad('Cuenta vinculada a Discord', "{$yoCta['personaje']} ↔ @$nombre ($did)", 'sistema', $yoCta['personaje']);
    flash("Cuenta vinculada a Discord: @$nombre. Ya puedes entrar con «Entrar con Discord».");
    redirigir('manual/expediente');
}

$u = fila('SELECT * FROM usuarios WHERE discord_id = ?', [$did]);
if (!$u) {
    $u = fila('SELECT * FROM usuarios WHERE LOWER(discord) = LOWER(?) AND discord_id IS NULL', [$nombre]);
    if ($u) { q('UPDATE usuarios SET discord_id = ? WHERE id = ?', [$did, $u['id']]); actividad('Cuenta vinculada a Discord', "@$nombre ($did)", 'sistema', $u['personaje']); }
}
if (!$u) {
    $login = valor('SELECT COUNT(*) FROM usuarios WHERE LOWER(discord) = LOWER(?)', [$nombre]) ? $did : $nombre;
    q('INSERT INTO usuarios (discord, discord_id, personaje, pin_hash, rango, estado, rol, alta) VALUES (?,?,?,?,?,?,?,?)',
      [$login, $did, mb_substr($visible, 0, 60), password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), rangos()[0], 'pendiente', 'miembro', ahora()]);
    $u = fila('SELECT * FROM usuarios WHERE id = ?', [(int)db()->lastInsertId()]);
    $_SESSION['recien_registrado'] = 1;
    actividad('Solicitud de cuenta (Discord)', "$visible (@$nombre)", 'sistema', $visible);
    discord_encolar('aviso_direccion', ['titulo' => '🆕 Cuenta pendiente de aprobar', 'texto' => "<@$did> (**$visible**) ha pedido acceso al panel.", 'enlace' => 'manual/mando?t=miembros']);
}
// El nombre con el que se entra con PIN no se toca: la cuenta se reconoce por el ID de Discord.

iniciar_sesion((int)$u['id']);
q('UPDATE usuarios SET pin_fallos = 0, pin_bloqueo = NULL WHERE id = ?', [$u['id']]);
redirigir($u['estado'] === 'activa' ? 'manual/panel' : 'manual/entrar');
