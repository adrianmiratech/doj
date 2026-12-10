<?php
/* =========================================================
 *  DOJ · Departamento de Justicia — Configuración
 *  Cambia estos valores antes de subir la web al hosting.
 * ========================================================= */

return [
    // ---- Base de datos -----------------------------------
    // 'mysql' en el hosting. 'sqlite' para probar en local sin instalar nada.
    'db_driver' => getenv('DOJ_DB') ?: 'mysql',
    // XAMPP (local): usuario 'root' sin contraseña. En un hosting: los datos que te dé su panel.
    // La base de datos y sus tablas se crean solas la primera vez que abres la web.
    'mysql' => [
        'host'    => 'localhost',
        'name'    => 'doj',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'sqlite_path' => __DIR__ . '/data/doj.sqlite',

    // ---- Datos del servidor de roleplay ------------------
    'servidor'      => 'Siega Community',
    'siglas'        => 'DOJ',
    'nombre_largo'  => 'San Andreas Department of Justice',
    'discord_url'   => 'https://discord.gg/TU-INVITACION',
    'contacto_ic'   => 'Pide cita en la recepción del Tribunal o llama a la centralita del DOJ desde tu móvil.',

    // ---- Seguridad ---------------------------------------
    // Código que un mando escribe en «Mi expediente» para activar el acceso de mando.
    'codigo_mando'  => 'CAMBIA-ESTE-CODIGO',
    // Cuenta administradora que crea el instalador (luego entra con este Discord + PIN).
    'admin_discord' => 'admin',
    'admin_pin'     => '0000',
    // Clave privada que usa el bot de Discord (/contratar) para crear accesos al panel.
    // Debe coincidir con DOJ_WEB_TOKEN en Desktopdoj-discordotweb.env
    'bot_token'     => getenv('DOJ_BOT_TOKEN') ?: '',

    // ---- Asistente del manual (opcional) ------------------
    // Con clave de Anthropic responde con IA usando el manual como fuente.
    // Sin clave, el asistente funciona igual pero devuelve los apartados más parecidos.
    'anthropic_key'   => getenv('ANTHROPIC_API_KEY') ?: '',
    'anthropic_model' => 'claude-haiku-5-5',
];
