<?php
/* =========================================================
 *  DOJ · Departamento de Justicia — Configuración
 *  Cambia estos valores antes de subir la web al hosting.
 * ========================================================= */

// Cada valor se puede sobrescribir con una variable de entorno (hosting con Docker, Northflank…).
$e = function (string $k, $defecto) { $v = getenv($k); return ($v === false || $v === '') ? $defecto : $v; };

return [
    // ---- Base de datos -----------------------------------
    // 'mysql' en el hosting. 'sqlite' para probar en local sin instalar nada.
    'db_driver' => getenv('DOJ_DB') ?: 'mysql',
    // XAMPP (local): usuario 'root' sin contraseña. En un hosting: los datos que te dé su panel.
    // La base de datos y sus tablas se crean solas la primera vez que abres la web.
    'mysql' => [
        'host'    => $e('DOJ_DB_HOST', 'localhost'),
        'name'    => $e('DOJ_DB_NAME', 'doj'),
        'user'    => $e('DOJ_DB_USER', 'root'),
        'pass'    => $e('DOJ_DB_PASS', ''),
        'port'    => (int)$e('DOJ_DB_PORT', 3306),
        'charset' => 'utf8mb4',
        // MySQL en la nube (TiDB Cloud, Aiven…) suele exigir conexión cifrada: DOJ_DB_SSL=1
        'ssl'     => $e('DOJ_DB_SSL', '') === '1',
        'ssl_ca'  => $e('DOJ_DB_SSL_CA', ''),
    ],
    'sqlite_path' => $e('DOJ_SQLITE', __DIR__ . '/data/doj.sqlite'),

    // ---- Datos del servidor de roleplay ------------------
    'servidor'      => $e('DOJ_SERVIDOR', 'Siega Community'),
    'siglas'        => 'DOJ',
    'nombre_largo'  => 'San Andreas Department of Justice',
    'discord_url'   => $e('DOJ_DISCORD_URL', 'https://discord.gg/TU-INVITACION'),
    'contacto_ic'   => 'Pide cita en la recepción del Tribunal o llama a la centralita del DOJ desde tu móvil.',

    // ---- Seguridad ---------------------------------------
    // Código que un mando escribe en «Mi expediente» para activar el acceso de mando.
    'codigo_mando'  => $e('DOJ_CODIGO_MANDO', 'CAMBIA-ESTE-CODIGO'),
    // Cuenta administradora que crea el instalador (luego entra con este Discord + PIN).
    'admin_discord' => $e('DOJ_ADMIN', 'admin'),
    'admin_pin'     => $e('DOJ_ADMIN_PIN', '0000'),
    // Clave privada que usa el bot de Discord (/contratar) para crear accesos al panel.
    // Debe coincidir con DOJ_WEB_TOKEN en Desktopdoj-discordotweb.env
    'bot_token'     => $e('DOJ_WEB_TOKEN', $e('DOJ_BOT_TOKEN', '')),   // misma clave que DOJ_WEB_TOKEN del bot (vale cualquiera de los dos nombres)

    // ---- Asistente del manual (opcional) ------------------
    // Con clave de Anthropic responde con IA usando el manual como fuente.
    // Sin clave, el asistente funciona igual pero devuelve los apartados más parecidos.
    'anthropic_key'   => $e('ANTHROPIC_API_KEY', ''),
    'anthropic_model' => 'claude-haiku-5-5',
];
