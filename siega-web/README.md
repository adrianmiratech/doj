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
| `DOJ_WEB_TOKEN` (o `DOJ_BOT_TOKEN`) | Clave compartida con el bot: la misma que su `DOJ_WEB_TOKEN` |
| `DOJ_CODIGO_MANDO` | Código para activar el acceso de mando |
| `DOJ_ADMIN`, `DOJ_ADMIN_PIN` | Cuenta admin que se crea si la base de datos está vacía |
| `ANTHROPIC_API_KEY` | Opcional: asistente del manual con IA |

Para pruebas sin MySQL: `DOJ_DB=sqlite`. Monta un **volumen en `/var/www/html/data`**: ahí van las copias de seguridad (y la base SQLite, si la usas). Sin volumen se pierden en cada despliegue.

Cuando la web esté online, pon en el bot `DOJ_WEB_API=https://TU-DOMINIO/api/bot.php` y `DOJ_PANEL_URL=https://TU-DOMINIO/manual/entrar`.

## Despliegue en Vercel

La web funciona en Vercel con el runtime PHP de la comunidad (`vercel-php`, PHP 8.5): `vercel.json` manda todas las peticiones a `api/vercel.php`, que hace lo mismo que `.htaccess`. Vercel no guarda archivos entre peticiones, así que allí las **sesiones** y las **copias de seguridad** se guardan en la base de datos (tablas `sesiones` y `copias_bd`). Se activa solo, porque Vercel define la variable `VERCEL`.

1. **Base de datos MySQL en la nube.** Vercel no la incluye. Sirven, por ejemplo, TiDB Cloud Serverless o Aiven for MySQL, que tienen plan gratis. Las tablas se crean solas.
2. **Proyecto en Vercel:** *Add New › Project*, elige el repo `adrianmiratech/doj` y en **Root Directory** pon `siega-web`. *Framework Preset*: **Other**. No hace falta comando de build.
3. **Environment Variables** (como secretos):

| Variable | Valor |
| --- | --- |
| `DOJ_DB_HOST`, `DOJ_DB_PORT`, `DOJ_DB_NAME`, `DOJ_DB_USER`, `DOJ_DB_PASS` | Los datos de la base de datos |
| `DOJ_DB_SSL` | `1` (TiDB Cloud y Aiven exigen conexión cifrada) |
| `DOJ_WEB_TOKEN` (o `DOJ_BOT_TOKEN`) | Clave compartida con el bot; mínimo 32 caracteres, la misma que su `DOJ_WEB_TOKEN` |
| `DOJ_CODIGO_MANDO` | Código para activar el acceso de mando |
| `DOJ_ADMIN`, `DOJ_ADMIN_PIN` | Cuenta admin inicial (solo si la base de datos está vacía) |

4. **Deploy.** Luego, en Panel de mando › Ajustes, pon la URL pública (`https://….vercel.app` o tu dominio) para que funcionen «Entrar con Discord» y los enlaces del bot.
5. **En el bot** pon `DOJ_WEB_API=https://TU-WEB/api/bot.php` y `DOJ_PANEL_URL=https://TU-WEB/manual/entrar`.

Para pasar los datos de XAMPP: en local, Panel de mando › Ajustes › Copias de seguridad › *Hacer copia ahora*, descárgala y restáurala en la web de Vercel.
