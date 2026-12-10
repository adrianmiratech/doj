<?php
/* Sistema: registro de actividad, papelera, copias de seguridad, cola de avisos a Discord
 * e inicio de sesión con Discord. Todo se configura desde Panel de mando › Ajustes. */

const COPIAS_MAX    = 14;
const PIN_MAX_FALLOS = 5;      // por cuenta, luego se bloquea
const PIN_BLOQUEO_MIN = 15;

/* ---------------- Registro de actividad ---------------- */

/** Apunta quién hizo qué. $quien: nombre si no es el usuario con sesión (p. ej. el bot). */
function actividad(string $accion, string $detalle = '', string $origen = 'web', ?string $quien = null): void {
    try {
        $u = $origen === 'web' ? usuario() : null;
        q('INSERT INTO actividad (fecha, usuario_id, quien, origen, accion, detalle, ip) VALUES (?,?,?,?,?,?,?)',
          [ahora(), $u['id'] ?? null, mb_substr($quien ?? ($u ? $u['personaje'] . ' (@' . $u['discord'] . ')' : 'Anónimo'), 0, 190), $origen,
           mb_substr($accion, 0, 190), mb_substr($detalle, 0, 4000), $origen === 'web' ? ip_cliente() : null]);
    } catch (Throwable) { /* el registro nunca debe romper la acción */ }
}

/* ---------------- Papelera ---------------- */

/** Guarda en la papelera las filas que se van a borrar. $consultas: [tabla => [sql, params]]. */
function papelera_guardar(string $tipo, string $etiqueta, array $consultas): void {
    $datos = [];
    foreach ($consultas as $tabla => [$sql, $p]) { $f = filas($sql, $p); if ($f) $datos[$tabla] = $f; }
    if (!$datos) return;
    $u = usuario();
    q('INSERT INTO papelera (fecha, tipo, etiqueta, datos, borrado_por) VALUES (?,?,?,?,?)',
      [ahora(), $tipo, mb_substr($etiqueta, 0, 190), json_encode($datos, JSON_UNESCAPED_UNICODE), $u ? $u['personaje'] : 'Sistema']);
}

/** Vuelve a meter en su sitio lo que había en la papelera. Devuelve un error o null. */
function papelera_restaurar(int $id): ?string {
    $p = fila('SELECT * FROM papelera WHERE id = ?', [$id]);
    if (!$p) return 'Ese elemento ya no está en la papelera.';
    $datos = json_decode($p['datos'] ?: '{}', true) ?: [];
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach ($datos as $tabla => $rows) {
            if (!preg_match('/^[a-z_]+$/', $tabla)) continue;
            foreach ($rows as $r) {
                if (isset($r['id']) && valor("SELECT COUNT(*) FROM $tabla WHERE id = ?", [$r['id']])) continue; // ya existe
                $cols = array_filter(array_keys($r), fn($c) => preg_match('/^[a-z_]+$/', $c));
                q("INSERT INTO $tabla (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_map(fn($c) => $r[$c], $cols));
            }
        }
        q('DELETE FROM papelera WHERE id = ?', [$id]);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return 'No se pudo restaurar: ' . $e->getMessage(); }
    actividad('Restaurar de la papelera', $p['etiqueta']);
    return null;
}

/** Vacía lo que lleve más de N días en la papelera. N se elige en Ajustes; 0 (por defecto) = nunca se vacía sola. */
function papelera_purgar(): void {
    $dias = (int)ajuste('papelera_dias', '0');
    if ($dias > 0) q('DELETE FROM papelera WHERE fecha < ?', [date('Y-m-d H:i:s', time() - $dias * 86400)]);
}

/* ---------------- Copias de seguridad ---------------- */

function copias_dir(): string {
    $d = DOJ_ROOT . '/data/copias';
    if (!is_dir($d)) mkdir($d, 0775, true);
    if (!is_file("$d/.htaccess")) file_put_contents("$d/.htaccess", "Require all denied\n");
    return $d;
}
function tablas_bd(): array {
    return cfg('db_driver') === 'sqlite'
        ? array_column(filas("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"), 'name')
        : array_map(fn($r) => array_values($r)[0], filas('SHOW TABLES'));
}

/** Copia completa de la base de datos en data/copias (JSON comprimido). Devuelve el nombre del archivo. */
function copia_crear(string $motivo = 'manual'): string {
    $dump = ['version' => ESQUEMA_VERSION, 'fecha' => ahora(), 'motivo' => $motivo, 'tablas' => []];
    foreach (tablas_bd() as $t) if (!in_array($t, ['sesiones', 'copias_bd'], true)) $dump['tablas'][$t] = filas("SELECT * FROM $t");
    $nombre = 'copia_' . date('Y-m-d_His') . '_' . preg_replace('/[^a-z]/', '', $motivo) . '.json.gz';
    copia_guardar($nombre, gzencode(json_encode($dump, JSON_UNESCAPED_UNICODE), 6));
    guardar_ajuste('ultima_copia', ahora());
    $todas = copias_lista();
    foreach (array_slice($todas, COPIAS_MAX) as $vieja)
        es_serverless() ? q('DELETE FROM copias_bd WHERE nombre = ?', [$vieja['nombre']]) : @unlink(copias_dir() . '/' . $vieja['nombre']);
    return $nombre;
}
/** Guarda el archivo de una copia (disco o base de datos) y borra las más viejas. */
function copia_guardar(string $nombre, string $gz): void {
    if (es_serverless()) q('INSERT INTO copias_bd (nombre, fecha, tam, datos) VALUES (?,?,?,?)', [$nombre, time(), strlen($gz), base64_encode($gz)]);
    else file_put_contents(copias_dir() . '/' . $nombre, $gz);
}
/** Sube una copia descargada de otra instalación (p. ej. de XAMPP a Vercel). Devuelve el nombre o lanza un error. */
function copia_subir(array $f): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'] ?? '')) throw new RuntimeException('No ha llegado el archivo. Prueba otra vez.');
    if ($f['size'] > 4 * 1024 * 1024) throw new RuntimeException('El archivo pasa de 4 MB.');
    $gz = (string)file_get_contents($f['tmp_name']);
    $dump = json_decode((string)@gzdecode($gz), true);
    if (!is_array($dump['tablas'] ?? null) || !isset($dump['tablas']['usuarios'])) throw new RuntimeException('No es una copia de seguridad de esta web (descárgala desde Ajustes › Copias de seguridad).');
    $nombre = 'copia_' . date('Y-m-d_His') . '_subida.json.gz';
    copia_guardar($nombre, $gz);
    return $nombre;
}
function copias_lista(): array {
    if (es_serverless()) return array_map(fn($r) => ['nombre' => $r['nombre'], 'tam' => (int)$r['tam'], 'fecha' => (int)$r['fecha']],
        filas('SELECT nombre, tam, fecha FROM copias_bd ORDER BY fecha DESC, nombre DESC'));
    $out = [];
    foreach (glob(copias_dir() . '/copia_*.json.gz') ?: [] as $f) $out[] = ['nombre' => basename($f), 'tam' => filesize($f), 'fecha' => filemtime($f)];
    usort($out, fn($a, $b) => $b['fecha'] <=> $a['fecha']);
    return $out;
}
function copia_ruta(string $nombre): ?string {
    if (!preg_match('/^copia_[\w-]+\.json\.gz$/', $nombre)) return null;
    $f = copias_dir() . '/' . $nombre;
    return is_file($f) ? $f : null;
}
/** Contenido (gzip) de una copia, esté en disco o en la base de datos. */
function copia_datos(string $nombre): ?string {
    if (!preg_match('/^copia_[\w-]+\.json\.gz$/', $nombre)) return null;
    if (es_serverless()) { $b = valor('SELECT datos FROM copias_bd WHERE nombre = ?', [$nombre]); return $b ? (base64_decode((string)$b) ?: null) : null; }
    $f = copia_ruta($nombre);
    return $f ? (string)file_get_contents($f) : null;
}
/** Restaura una copia. Antes hace otra copia del estado actual por si acaso. */
function copia_restaurar(string $nombre, bool $conAjustes = false): ?string {
    $gz = copia_datos($nombre);
    if ($gz === null) return 'No encuentro esa copia.';
    $dump = json_decode((string)gzdecode($gz), true);
    if (!is_array($dump['tablas'] ?? null)) return 'La copia está dañada.';
    copia_crear('antesderestaurar');
    $pdo = db();
    $existentes = tablas_bd();
    $pdo->beginTransaction();
    try {
        foreach ($dump['tablas'] as $t => $rows) {
            if (!in_array($t, $existentes, true) || in_array($t, ['sesiones', 'copias_bd'], true)) continue;
            if ($t === 'ajustes') {   // por defecto se conserva la configuración actual
                if ($conAjustes) foreach ($rows as $r) if (!in_array($r['clave'], ['esquema', 'url_publica', 'ultima_copia'], true)) guardar_ajuste((string)$r['clave'], (string)$r['valor']);
                continue;
            }
            q("DELETE FROM $t");
            foreach ($rows as $r) {
                $cols = array_keys($r);
                q("INSERT INTO $t (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($r));
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return 'No se pudo restaurar: ' . $e->getMessage(); }
    actividad('Restaurar copia de seguridad', $nombre);
    return null;
}
/** Una vez al día: copia automática y limpieza de la papelera. */
function mantenimiento_diario(): void {
    try {
        $ult = (string)ajuste('ultima_copia', '');
        if ($ult !== '' && strtotime($ult) > time() - 86400) return;
        copia_crear('auto');
        papelera_purgar();
    } catch (Throwable) { /* nunca debe romper la página */ }
}

/* ---------------- Avisos a Discord (los recoge el bot) ---------------- */

/** Deja un aviso en la cola. El bot la consulta cada pocos segundos (api/bot.php › cola). */
function discord_encolar(string $tipo, array $datos): void {
    // Interruptores de Ajustes (por defecto todo activado)
    if ($tipo === 'aviso_direccion' && ajuste($datos['ajuste'] ?? 'aviso_cuentas', '1') !== '1') return;
    if ($tipo === 'md' && ajuste('md_resultados', '1') !== '1') return;
    unset($datos['ajuste']);
    try { q('INSERT INTO discord_cola (tipo, datos, creado) VALUES (?,?,?)', [$tipo, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), ahora()]); }
    catch (Throwable) { }
}

/** URL pública de la web (Ajustes); si no está puesta, la del navegador actual. */
function url_publica(): string {
    $u = rtrim((string)ajuste('url_publica', ''), '/');
    if ($u !== '') return $u;
    return (es_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base();
}

/* ---------------- Entrar con Discord (OAuth2) ---------------- */

function discord_oauth_listo(): bool { return ajuste('discord_client_id') && ajuste('discord_client_secret'); }
function discord_redirect_uri(): string { return url_publica() . '/manual/discord'; }

/** Petición HTTP sencilla (curl si está, si no streams). Devuelve [código, json]. */
function http_json(string $metodo, string $url, ?array $datos = null, array $cab = [], bool $form = false): array {
    $body = $datos === null ? null : ($form ? http_build_query($datos) : json_encode($datos));
    if ($body !== null) $cab[] = 'Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json');
    $cab[] = 'User-Agent: DOJ-Web (+https://discord.com)';
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cab, CURLOPT_TIMEOUT => 10]);
        if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $body);
        $resp = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $cab), 'content' => $body ?? '', 'ignore_errors' => true, 'timeout' => 10]]);
        $resp = @file_get_contents($url, false, $ctx);
        $code = (int)(preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
    }
    return [$code, json_decode((string)$resp, true)];
}
