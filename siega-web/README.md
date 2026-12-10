# DOJ | Siega Community · Web y Manual (PHP)

Web pública y manual interno del DOJ (PHP 8 + MySQL/MariaDB o SQLite, sin framework). Funciona junto al bot de `../siega-bot`.

## Instalación

1. Copia la carpeta a tu hosting PHP y renombra `config.example.php` a `config.php` (ahí van los datos de la base de datos).
2. Abre la web: las tablas se crean y actualizan solas.
3. Todo lo demás se configura desde **Panel de mando › Ajustes**: clave del bot, «Entrar con Discord», avisos, tickets, calculadora, rangos y copias de seguridad.

Más detalles en `LEEME.md`.

## Despliegue con Docker (Northflank u otro)

En el servicio, el **contexto de build** es `/siega-web` y el **Dockerfile** está en `/siega-web/Dockerfile`. El puerto es el 80 (o el que diga la variable `PORT`).

Variables de entorno (ponlas como **secretos**):

| Variable | Qué es |
| --- | --- |
| `DOJ_DB_HOST`, `DOJ_DB_PORT`, `DOJ_DB_NAME`, `DOJ_DB_USER`, `DOJ_DB_PASS` | Base de datos MySQL/MariaDB (p. ej. un addon MySQL de Northflank) |
| `DOJ_BOT_TOKEN` | Clave compartida con el bot (es su `DOJ_WEB_TOKEN`) |
| `DOJ_CODIGO_MANDO` | Código para activar el acceso de mando |
| `DOJ_ADMIN`, `DOJ_ADMIN_PIN` | Cuenta admin que se crea si la base de datos está vacía |
| `ANTHROPIC_API_KEY` | Opcional: asistente del manual con IA |

Para pruebas sin MySQL: `DOJ_DB=sqlite`. Monta un **volumen en `/var/www/html/data`**: ahí van las copias de seguridad (y la base SQLite, si la usas). Sin volumen se pierden en cada despliegue.

Cuando la web esté online, pon en el bot `DOJ_WEB_API=https://TU-DOMINIO/api/bot.php` y `DOJ_PANEL_URL=https://TU-DOMINIO/manual/entrar`.
