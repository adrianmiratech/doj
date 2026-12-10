<?php
/* Conexión PDO (MySQL en producción, SQLite para pruebas) y esquema. */

function cfg(string $k, $def = null) { return $GLOBALS['CFG'][$k] ?? $def; }

/** Conexión cifrada (SSL) si la pide config/variable DOJ_DB_SSL: necesaria en MySQL en la nube (TiDB, Aiven…). */
function mysql_opciones(): array {
    $m = cfg('mysql');
    if (empty($m['ssl'])) return [];
    $ca = $m['ssl_ca'] ?? '';
    if ($ca === '' || !is_file($ca)) foreach (['/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/ssl/cert.pem'] as $c) if (is_file($c)) { $ca = $c; break; }
    return $ca ? [PDO::MYSQL_ATTR_SSL_CA => $ca, PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true] : [PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false];
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (cfg('db_driver') === 'sqlite') {
        $path = cfg('sqlite_path');
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $m = cfg('mysql');
        try {
            $pdo = new PDO("mysql:host={$m['host']};port=" . (int)($m['port'] ?? 3306) . ";dbname={$m['name']};charset={$m['charset']}", $m['user'], $m['pass'], mysql_opciones());
        } catch (PDOException $ex) {
            if ((int)($ex->errorInfo[1] ?? 0) !== 1049 && !str_contains($ex->getMessage(), '1049')) error_bd($ex);
            // La base de datos no existe todavía: se crea sola.
            try {
                $raiz = new PDO("mysql:host={$m['host']};port=" . (int)($m['port'] ?? 3306) . ";charset={$m['charset']}", $m['user'], $m['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION] + mysql_opciones());
                $raiz->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $m['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo = new PDO("mysql:host={$m['host']};port=" . (int)($m['port'] ?? 3306) . ";dbname={$m['name']};charset={$m['charset']}", $m['user'], $m['pass'], mysql_opciones());
            } catch (PDOException $ex2) { error_bd($ex2); }
        }
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    actualizar_bd($pdo);
    return $pdo;
}

/** Sube este número cuando cambie el esquema: las tablas nuevas se crean solas sin reinstalar. */
const ESQUEMA_VERSION = 13;   // v13: agenda judicial, sentencias y citaciones · v12: envíos del bot sin duplicar (bot_envios) · v5: examen_preguntas · v6: términos al temario · v7: actividad, papelera, cola Discord, sanciones, oposiciones · v8: tickets · v9: anuncios · v10: sesiones y copias en BD (Vercel) · v11: repara instalaciones sin cuentas

/** Crea o actualiza las tablas automáticamente (y carga el contenido de ejemplo la primera vez). */
function actualizar_bd(PDO $pdo): void {
    try { $v = (int)$pdo->query("SELECT valor FROM ajustes WHERE clave = 'esquema'")->fetchColumn(); }
    catch (PDOException) { $v = 0; }
    if ($v >= ESQUEMA_VERSION) return;
    foreach (esquema_sql() as $sql) $pdo->exec($sql);
    // v3: vínculo con la cuenta de Discord (ID numérico) para el bot /contratar
    if ($v < 3) {
        try { $pdo->exec('ALTER TABLE usuarios ADD COLUMN discord_id VARCHAR(32) NULL'); } catch (PDOException) { /* ya existe */ }
        try { $pdo->exec('CREATE UNIQUE INDEX usuarios_discord_id ON usuarios (discord_id)'); } catch (PDOException) { /* ya existe */ }
    }
    // v4: exámenes personalizables (preguntas propias por tipo, puntos y corrección manual)
    if ($v < 4) {
        foreach ([
            'ALTER TABLE examenes ADD COLUMN barajar INT NOT NULL DEFAULT 1',
            'ALTER TABLE examenes ADD COLUMN mostrar_resultado INT NOT NULL DEFAULT 1',
            'ALTER TABLE examen_intentos ADD COLUMN puntos DECIMAL(8,2) NOT NULL DEFAULT 0',
            'ALTER TABLE examen_intentos ADD COLUMN puntos_max DECIMAL(8,2) NOT NULL DEFAULT 0',
            'ALTER TABLE examen_intentos ADD COLUMN pendientes INT NOT NULL DEFAULT 0',
            'ALTER TABLE examen_intentos ADD COLUMN correccion TEXT NULL',
            'ALTER TABLE examen_intentos ADD COLUMN nota_manual INT NULL',
            'ALTER TABLE examen_intentos ADD COLUMN comentario TEXT NULL',
        ] as $sql) { try { $pdo->exec($sql); } catch (PDOException) { /* ya existe */ } }
    }
    // v6: los códigos de radio no se usan en el DOJ; los términos jurídicos pasan al temario.
    // Solo copia: la tabla codigos se deja tal cual (no se borra nada).
    if ($v > 0 && $v < 6 && !$pdo->query("SELECT COUNT(*) FROM normativas WHERE titulo = 'Términos jurídicos'")->fetchColumn()) {
        $terms = $pdo->query("SELECT codigo, significado FROM codigos WHERE grupo NOT LIKE 'C%digos%' ORDER BY orden, id")->fetchAll(PDO::FETCH_ASSOC);
        if ($terms) {
            $pdo->prepare('INSERT INTO normativas (titulo, ambito, orden) VALUES (?,?,?)')
                ->execute(['Términos jurídicos', 'IC', (int)$pdo->query('SELECT COALESCE(MAX(orden),0)+1 FROM normativas')->fetchColumn()]);
            $nid = (int)$pdo->lastInsertId(); $o = 0;
            $st = $pdo->prepare('INSERT INTO apartados (normativa_id, numero, titulo, contenido, nivel, orden) VALUES (?,?,?,?,?,?)');
            foreach ($terms as $t) {
                $c = trim((string)$t['significado']); if ($c !== '' && !preg_match('/[.!?]$/u', $c)) $c .= '.';
                $st->execute([$nid, '', $t['codigo'], $c, 1, ++$o]);
            }
        }
    }
    // v7: bloqueo de PIN por cuenta e intentos/fecha límite en exámenes (las tablas nuevas están en esquema_sql)
    if ($v < 7) {
        foreach ([
            'ALTER TABLE usuarios ADD COLUMN pin_fallos INT NOT NULL DEFAULT 0',
            'ALTER TABLE usuarios ADD COLUMN pin_bloqueo VARCHAR(32) NULL',
            'ALTER TABLE examenes ADD COLUMN intentos_max INT NOT NULL DEFAULT 1',
            'ALTER TABLE examenes ADD COLUMN fecha_limite VARCHAR(32) NULL',
        ] as $sql) { try { $pdo->exec($sql); } catch (PDOException) { /* ya existe */ } }
    }
    $pdo->prepare('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute(['esquema', (string)ESQUEMA_VERSION]);
    // Primera instalación, o una que se quedó a medias sin ninguna cuenta (pasó en Vercel con el esquema 10)
    if ($v === 0 || !(int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()) instalar_contenido($pdo);
}

/** Contenido de ejemplo y cuenta admin, solo si la base de datos está vacía. */
function instalar_contenido(PDO $pdo): void {
    $vacio = fn($t) => !(int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    $ins = function (string $sql, array $p) use ($pdo) { $pdo->prepare($sql)->execute($p); return $pdo->lastInsertId(); };
    $s = require __DIR__ . '/semilla.php';
    if ($vacio('normativas')) {
        $on = 0;
        foreach ($s['normativas'] as [$tit, $amb, $aps]) {
            $nid = $ins('INSERT INTO normativas (titulo, ambito, orden) VALUES (?,?,?)', [$tit, $amb, ++$on]); $oa = 0;
            foreach ($aps as [$num, $t, $niv, $c]) $ins('INSERT INTO apartados (normativa_id, numero, titulo, contenido, nivel, orden) VALUES (?,?,?,?,?,?)', [$nid, $num, $t, $c, $niv, ++$oa]);
        }
    }
    if ($vacio('articulos')) { $o = 0; foreach ($s['articulos'] as $a) $ins('INSERT INTO articulos (capitulo, codigo, titulo, descripcion, multa, meses, gravedad, orden) VALUES (?,?,?,?,?,?,?,?)', [...$a, ++$o]); }
    if ($vacio('checklists')) { $o = 0; foreach ($s['checklists'] as [$c, $cod, $t, $p]) $ins('INSERT INTO checklists (categoria, codigo, titulo, pasos, orden) VALUES (?,?,?,?,?)', [$c, $cod, $t, json_encode($p, JSON_UNESCAPED_UNICODE), ++$o]); }
    if ($vacio('codigos')) { $o = 0; foreach ($s['codigos'] as $c) $ins('INSERT INTO codigos (grupo, codigo, significado, orden) VALUES (?,?,?,?)', [...$c, ++$o]); }
    if ($vacio('plantillas')) { $o = 0; foreach ($s['plantillas'] as $p) $ins('INSERT INTO plantillas (grupo, titulo, descripcion, cuerpo, orden) VALUES (?,?,?,?,?)', [...$p, ++$o]); }
    if (!(int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'admin'")->fetchColumn()) {
        $ins('INSERT INTO usuarios (discord, personaje, pin_hash, rango, estado, rol, alta, placa) VALUES (?,?,?,?,?,?,?,?)',
            [cfg('admin_discord'), 'Administración', password_hash((string)cfg('admin_pin'), PASSWORD_DEFAULT), (($r = $GLOBALS['RANGOS'] ?? null) ? end($r) : 'Administración'), 'activa', 'admin', date('Y-m-d H:i:s'), '0001']);
    }
}

function error_bd(Throwable $ex): never {
    $msg = $ex->getMessage(); $pista = 'Revisa los datos de MySQL en config.php.';
    if (str_contains($msg, '1045')) $pista = 'Usuario o contraseña de MySQL incorrectos en config.php. En XAMPP es usuario «root» sin contraseña.';
    if (str_contains($msg, '2002')) $pista = 'MySQL no está arrancado. Enciéndelo en el panel de XAMPP.';
    if (function_exists('es_serverless') && es_serverless()) {
        // En Vercel: sin detalles técnicos en la página (quedan en el log)
        error_log('BD: ' . $msg);
        $pista = 'Revisa las variables DOJ_DB_HOST, DOJ_DB_PORT, DOJ_DB_USER, DOJ_DB_PASS y DOJ_DB_SSL del proyecto.';
        $msg = 'Detalle en los logs del despliegue.';
    }
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Error de base de datos</title><body style="font-family:system-ui;max-width:640px;margin:60px auto;padding:0 16px">'
       . '<h1>No se puede conectar con la base de datos</h1><p><b>' . htmlspecialchars($pista) . '</b></p><p style="color:#666;font-size:14px">' . htmlspecialchars($msg) . '</p>';
    exit;
}

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function fila(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function filas(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function valor(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }
function ahora(): string { return date('Y-m-d H:i:s'); }

/** Esquema en un dialecto neutro; se traduce a MySQL o SQLite. */
function esquema_sql(): array {
    $mysql = cfg('db_driver') !== 'sqlite';
    $PK  = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $STR = $mysql ? 'VARCHAR(191)' : 'TEXT';
    $TXT = $mysql ? 'MEDIUMTEXT' : 'TEXT';
    $END = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    return [
"CREATE TABLE IF NOT EXISTS ajustes (
  clave $STR NOT NULL PRIMARY KEY, valor $TXT)$END",
"CREATE TABLE IF NOT EXISTS usuarios (
  id $PK, discord $STR NOT NULL UNIQUE, personaje $STR NOT NULL, pin_hash $STR NOT NULL,
  rango $STR NOT NULL DEFAULT 'Pasante', placa $STR NULL, estado $STR NOT NULL DEFAULT 'pendiente',
  rol $STR NOT NULL DEFAULT 'miembro', alta $STR NOT NULL, ultimo_apartado INT NULL,
  racha INT NOT NULL DEFAULT 0, ultimo_dia $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS normativas (
  id $PK, titulo $STR NOT NULL, ambito $STR NOT NULL DEFAULT 'IC', orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS apartados (
  id $PK, normativa_id INT NOT NULL, numero $STR NULL, titulo $STR NOT NULL, contenido $TXT,
  nivel INT NOT NULL DEFAULT 1, orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS articulos (
  id $PK, capitulo $STR NOT NULL, codigo $STR NOT NULL, titulo $STR NOT NULL, descripcion $TXT,
  multa INT NOT NULL DEFAULT 0, meses INT NOT NULL DEFAULT 0, gravedad $STR NOT NULL DEFAULT 'Leve',
  orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS checklists (
  id $PK, categoria $STR NOT NULL, codigo $STR NULL, titulo $STR NOT NULL, pasos $TXT, orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS codigos (
  id $PK, grupo $STR NOT NULL, codigo $STR NOT NULL, significado $STR NOT NULL, orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS plantillas (
  id $PK, grupo $STR NOT NULL, titulo $STR NOT NULL, descripcion $STR NULL, cuerpo $TXT, orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS notas (
  id $PK, titulo $STR NOT NULL, contenido $TXT, creada $STR NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS dominados (
  usuario_id INT NOT NULL, apartado_id INT NOT NULL, PRIMARY KEY (usuario_id, apartado_id))$END",
"CREATE TABLE IF NOT EXISTS repaso (
  usuario_id INT NOT NULL, item $STR NOT NULL, caja INT NOT NULL DEFAULT 0, proxima $STR NOT NULL,
  PRIMARY KEY (usuario_id, item))$END",
"CREATE TABLE IF NOT EXISTS intentos (
  id $PK, usuario_id INT NOT NULL, tipo $STR NOT NULL, total INT NOT NULL, aciertos INT NOT NULL, creada $STR NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS fallos (
  usuario_id INT NOT NULL, item $STR NOT NULL, veces INT NOT NULL DEFAULT 0, PRIMARY KEY (usuario_id, item))$END",
"CREATE TABLE IF NOT EXISTS denuncias (
  id $PK, nombre $STR NOT NULL, telefono $STR NOT NULL, fecha_hechos $STR NOT NULL, lugar $STR NOT NULL,
  acusados $TXT, relato $TXT, pruebas $TXT, testigos $TXT, estado $STR NOT NULL DEFAULT 'nueva',
  nota_interna $TXT, creada $STR NOT NULL, ip $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS examenes (
  id $PK, titulo $STR NOT NULL, descripcion $TXT, grupos $TXT, num_preguntas INT NOT NULL DEFAULT 20,
  minutos INT NOT NULL DEFAULT 40, nota_minima INT NOT NULL DEFAULT 70, destinatarios $TXT,
  activo INT NOT NULL DEFAULT 1, creado $STR NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS examen_intentos (
  id $PK, examen_id INT NOT NULL, usuario_id INT NOT NULL, preguntas $TXT, respuestas $TXT,
  inicio $STR NOT NULL, limite $STR NOT NULL, fin $STR NULL, estado $STR NOT NULL DEFAULT 'en_curso',
  avisos INT NOT NULL DEFAULT 0, aciertos INT NOT NULL DEFAULT 0, total INT NOT NULL DEFAULT 0, eventos $TXT)$END",
"CREATE TABLE IF NOT EXISTS actividad (
  id $PK, fecha $STR NOT NULL, usuario_id INT NULL, quien $STR NOT NULL, origen $STR NOT NULL DEFAULT 'web',
  accion $STR NOT NULL, detalle $TXT, ip $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS papelera (
  id $PK, fecha $STR NOT NULL, tipo $STR NOT NULL, etiqueta $STR NOT NULL, datos $TXT, borrado_por $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS discord_cola (
  id $PK, tipo $STR NOT NULL, datos $TXT, creado $STR NOT NULL, procesado $STR NULL, error $TXT)$END",
"CREATE TABLE IF NOT EXISTS sanciones (
  id $PK, usuario_id INT NULL, discord_id $STR NULL, nombre $STR NOT NULL, tipo $STR NOT NULL, motivo $TXT,
  por $STR NOT NULL, fecha $STR NOT NULL, hasta $STR NULL, estado $STR NOT NULL DEFAULT 'activa')$END",
"CREATE TABLE IF NOT EXISTS oposiciones (
  id $PK, discord_id $STR NOT NULL, discord_nombre $STR NOT NULL, nombre_ic $STR NOT NULL, puesto $STR NOT NULL,
  respuestas $TXT, estado $STR NOT NULL DEFAULT 'pendiente', usuario_id INT NULL, examen_id INT NULL,
  nota_interna $TXT, creada $STR NOT NULL, actualizada $STR NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS tickets (
  id $PK, discord_id $STR NOT NULL, usuario $STR NOT NULL, tipo $STR NOT NULL, asunto $STR NOT NULL, descripcion $TXT,
  canal_id $STR NULL, estado $STR NOT NULL DEFAULT 'abierto', reclamado_por $STR NULL, abierto $STR NOT NULL,
  cerrado $STR NULL, cerrado_por $STR NULL, motivo_cierre $TXT, mensajes INT NOT NULL DEFAULT 0, transcripcion $TXT)$END",
"CREATE TABLE IF NOT EXISTS agenda (
  id $PK, tipo $STR NOT NULL, fecha $STR NOT NULL, lugar $STR NULL, expediente $STR NULL, acusado $STR NULL, cargos $TXT,
  juez $STR NULL, fiscal $STR NULL, defensa $STR NULL, notas $TXT, estado $STR NOT NULL DEFAULT 'programada',
  discord_msg_id $STR NULL, creado_por $STR NOT NULL, creado $STR NOT NULL, actualizado $STR NULL,
  solicitante_id INT NULL, respuesta $TXT, discord_evento_id $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS sentencias (
  id $PK, expediente $STR NULL, tribunal $STR NOT NULL, juez $STR NOT NULL, acusado $STR NOT NULL, delitos $TXT,
  fallo $STR NOT NULL, penas $TXT, resumen $TXT, fecha $STR NOT NULL, estado $STR NOT NULL DEFAULT 'firme', agenda_id INT NULL,
  discord_msg_id $STR NULL, publicado_por $STR NOT NULL, creado $STR NOT NULL, actualizado $STR NULL, recurso $TXT)$END",
"CREATE TABLE IF NOT EXISTS citaciones (
  id $PK, agenda_id INT NULL, citado $STR NOT NULL, discord_id $STR NULL, calidad $STR NOT NULL, fecha $STR NOT NULL, lugar $STR NULL,
  motivo $TXT, estado $STR NOT NULL DEFAULT 'emitida', discord_msg_id $STR NULL, emitida_por $STR NOT NULL, creado $STR NOT NULL, actualizado $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS bot_envios (
  idem VARCHAR(64) NOT NULL PRIMARY KEY, accion $STR NOT NULL, respuesta $TXT, fecha INT NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS sesiones (
  id VARCHAR(128) NOT NULL PRIMARY KEY, datos $TXT, actualizado INT NOT NULL)$END",
"CREATE TABLE IF NOT EXISTS copias_bd (
  nombre $STR NOT NULL PRIMARY KEY, fecha INT NOT NULL, tam INT NOT NULL, datos $TXT)$END",
"CREATE TABLE IF NOT EXISTS anuncios (
  id $PK, discord_msg_id $STR NULL UNIQUE, autor $STR NOT NULL, autor_avatar $STR NULL, titulo $STR NULL, contenido $TXT,
  adjuntos $TXT, fecha $STR NOT NULL, editado $STR NULL)$END",
"CREATE TABLE IF NOT EXISTS examen_preguntas (
  id $PK, examen_id INT NOT NULL, tipo $STR NOT NULL DEFAULT 'test', enunciado $TXT, contexto $TXT,
  opciones $TXT, correcta INT NOT NULL DEFAULT 0, criterios $TXT, puntos DECIMAL(8,2) NOT NULL DEFAULT 1,
  orden INT NOT NULL DEFAULT 0)$END",
"CREATE TABLE IF NOT EXISTS login_fallos (
  ip $STR NOT NULL PRIMARY KEY, veces INT NOT NULL DEFAULT 0, ultimo $STR NOT NULL)$END",
    ];
}
