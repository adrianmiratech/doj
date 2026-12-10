<?php
/* Cuentas: Discord + PIN de 4 cifras, aprobación por un mando. */

function usuario(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uid'] ?? null;
    $u = $id ? fila('SELECT * FROM usuarios WHERE id = ?', [$id]) : null;
    return $u;
}
function es_mando(?array $u = null): bool { $u ??= usuario(); return $u && in_array($u['rol'], ['mando', 'admin'], true); }
function es_admin(?array $u = null): bool { $u ??= usuario(); return $u && $u['rol'] === 'admin'; }

/** Páginas del manual: exige cuenta aprobada. */
function exigir_usuario(bool $json = false, bool $paginaExamen = false): array {
    $u = usuario();
    if (!$u) { if ($json) json_out(['error' => 'Sin sesión'], 401); redirigir('manual/entrar'); }
    if ($u['estado'] !== 'activa') { if ($json) json_out(['error' => 'Cuenta pendiente de aprobación'], 403); redirigir('manual/entrar'); }
    // Con un examen en curso no se puede abrir nada más del manual (ni desde otra pestaña).
    if (!$paginaExamen && examen_en_curso((int)$u['id'])) {
        if ($json) json_out(['error' => 'Tienes un examen en curso'], 423);
        redirigir('manual/examen');
    }
    registrar_racha($u);
    mantenimiento_diario();
    return $u;
}
function exigir_mando(): array {
    $u = exigir_usuario();
    if (!es_mando($u)) { http_response_code(403); exit('Solo para mandos.'); }
    return $u;
}

function registrar_racha(array $u): void {
    $hoy = date('Y-m-d');
    if ($u['ultimo_dia'] === $hoy) return;
    $ayer = date('Y-m-d', strtotime('-1 day'));
    $racha = $u['ultimo_dia'] === $ayer ? (int)$u['racha'] + 1 : 1;
    q('UPDATE usuarios SET racha = ?, ultimo_dia = ? WHERE id = ?', [$racha, $hoy, $u['id']]);
}

function bloqueado_login(): bool {
    $f = fila('SELECT * FROM login_fallos WHERE ip = ?', [ip_cliente()]);
    return $f && $f['veces'] >= 8 && strtotime($f['ultimo']) > time() - 900;
}
function fallo_login(): void {
    $ip = ip_cliente();
    $f = fila('SELECT * FROM login_fallos WHERE ip = ?', [$ip]);
    $veces = ($f && strtotime($f['ultimo']) > time() - 900) ? $f['veces'] + 1 : 1;
    q('REPLACE INTO login_fallos (ip, veces, ultimo) VALUES (?,?,?)', [$ip, $veces, ahora()]);
}

function intentar_login(string $discord, string $pin): ?string {
    if (bloqueado_login()) return 'Demasiados intentos. Espera 15 minutos.';
    $u = fila('SELECT * FROM usuarios WHERE LOWER(discord) = LOWER(?)', [trim($discord)]);
    // Bloqueo por cuenta (además del de IP): así no se puede probar PINs cambiando de IP
    if ($u && $u['pin_bloqueo'] && strtotime($u['pin_bloqueo']) > time()) { usleep(400000); return 'Esta cuenta está bloqueada unos minutos por demasiados intentos. Prueba más tarde o entra con Discord.'; }
    if (!$u || !password_verify($pin, $u['pin_hash'])) {
        fallo_login();
        if ($u) {
            $n = (int)$u['pin_fallos'] + 1;
            if ($n >= PIN_MAX_FALLOS) {
                q('UPDATE usuarios SET pin_fallos = 0, pin_bloqueo = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + PIN_BLOQUEO_MIN * 60), $u['id']]);
                actividad('Cuenta bloqueada por PIN', "@{$u['discord']}: " . PIN_MAX_FALLOS . ' PIN incorrectos seguidos', 'sistema', 'Sistema');
                discord_encolar('aviso_direccion', ['titulo' => '🔐 Cuenta bloqueada', 'texto' => "La cuenta **{$u['personaje']}** (@{$u['discord']}) se ha bloqueado " . PIN_BLOQUEO_MIN . " minutos por " . PIN_MAX_FALLOS . " PIN incorrectos seguidos (IP " . ip_cliente() . ').']);
            } else q('UPDATE usuarios SET pin_fallos = ? WHERE id = ?', [$n, $u['id']]);
        }
        usleep(400000); return 'Discord o PIN incorrectos.';
    }
    q('DELETE FROM login_fallos WHERE ip = ?', [ip_cliente()]);
    q('UPDATE usuarios SET pin_fallos = 0, pin_bloqueo = NULL WHERE id = ?', [$u['id']]);
    iniciar_sesion((int)$u['id']);
    return null;
}

function iniciar_sesion(int $uid): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
}

/** ¿Se puede crear cuenta escribiendo el nombre de Discord a mano? (Ajustes). Con «Entrar con Discord» activo, por defecto no. */
function registro_manual_permitido(): bool {
    $a = ajuste('registro_manual');
    return $a === null ? !discord_oauth_listo() : $a === '1';
}

function registrar_cuenta(string $discord, string $personaje, string $pin): ?string {
    if (!registro_manual_permitido()) return 'Para pedir acceso usa el botón «Entrar con Discord».';
    $discord = trim($discord); $personaje = trim($personaje);
    if (mb_strlen($discord) < 2 || mb_strlen($discord) > 60) return 'Escribe tu nombre de Discord.';
    if (mb_strlen($personaje) < 3 || mb_strlen($personaje) > 60) return 'Escribe el nombre de tu personaje.';
    if (!preg_match('/^\d{4}$/', $pin)) return 'El PIN tiene que ser de 4 cifras.';
    if (valor('SELECT COUNT(*) FROM usuarios WHERE LOWER(discord) = LOWER(?)', [$discord])) return 'Ese Discord ya tiene cuenta. Entra con tu PIN.';
    q('INSERT INTO usuarios (discord, personaje, pin_hash, rango, estado, rol, alta) VALUES (?,?,?,?,?,?,?)',
      [$discord, $personaje, password_hash($pin, PASSWORD_DEFAULT), rangos()[0], 'pendiente', 'miembro', ahora()]);
    iniciar_sesion((int)db()->lastInsertId());
    actividad('Solicitud de cuenta', "$personaje (@$discord)");
    discord_encolar('aviso_direccion', ['titulo' => '🆕 Cuenta pendiente de aprobar', 'texto' => "**$personaje** (@$discord) ha pedido acceso al panel.", 'enlace' => 'manual/mando?t=miembros']);
    return null;
}
