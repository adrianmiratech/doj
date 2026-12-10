# Web del DOJ · Siega Community

Web pública del Departamento de Justicia + manual interno para miembros, con el mismo estilo y las mismas funciones que la web del LSCSO.

**Tecnología:** PHP 8.1+ y MySQL/MariaDB, sin frameworks ni Composer. Funciona en cualquier hosting compartido con Apache (el mismo tipo de hosting que un WordPress).

## Qué incluye

**Web pública** (`/`)
- Portada, quiénes somos, sedes, divisiones, galería «En servicio», atención ciudadana y «Únete» con enlace a Discord.
- Formulario de **denuncia a un miembro** (`/denuncia`): solo lo lee la administración. Con anti-spam (campo trampa y máximo 3 por hora).

**Manual para miembros** (`/manual`)
- **Cuentas con Discord + PIN de 4 cifras.** Las cuentas nuevas entran como *Pasante* y quedan pendientes hasta que un mando las apruebe. Bloqueo tras 8 intentos fallidos.
- **Panel:** saludo con rango, «te quedaste en…», buscador, accesos rápidos, normativas, checklists, notas y herramientas.
- **Procedimientos:** temario por normativas con índice, «marcar dominado», barra de progreso y **modo memoria** (tapa el texto).
- **Código Penal** con buscador, filtro por gravedad y **calculadora de condenas** (suma meses y multas, reincidencia, conformidad y botón de copiar).
- **Checklists** por situación (se guardan en el dispositivo), **Términos jurídicos** dentro del temario, **Plantillas** que se rellenan solas con tus datos y **Notas extras**.
- **Repaso** (tarjetas con repetición espaciada), **Test** (preguntas generadas solas a partir del manual y del Código Penal, ponderando lo que más fallas) y **Huecos** (frases con una palabra tapada).
- **Mi expediente:** estadísticas, avance por normativa, cambiar nombre y PIN, código de mando y borrar progreso.
- **Asistente del manual** (botón abajo a la derecha). Sin configurar nada, responde con los apartados más parecidos. Si pones una clave de la API de Anthropic en `config.php`, responde con IA usando solo el manual.
- **Exámenes oficiales:** los crea un mando (preguntas, qué entra, para quién, nota para aprobar, máximo 40 minutos). Mientras un miembro hace un examen **no puede abrir nada del manual**, ni desde otra pestaña: al entrar con su usuario va directo al examen. Cada vez que cambia de pestaña, minimiza o sale de la ventana recibe un aviso y **al tercero queda expulsado**. Si se acaba el tiempo se entrega solo. Las respuestas correctas solo están en el servidor. El mando ve la nota, los avisos, la duración y cada respuesta, y puede dejarle repetir.
- **Cuenta pendiente:** al registrarse, el usuario ve que su cuenta está pendiente y que tiene que aprobarla un mando.
- **Modo oscuro:** sigue el tema del sistema y se cambia con el botón de sol/luna.
- **Panel de mando:** aprobar cuentas, poner rangos, nº de placa, roles, suspender, ver el progreso de cada miembro, leer denuncias y **editar todo el contenido**.

## Instalación

**No hay que instalar nada.** La primera vez que abres la web se crean solas la base de datos `doj`, las tablas, el contenido de ejemplo y la cuenta admin. Cuando subas una versión nueva, las tablas nuevas también se crean solas: no hay que reinstalar ni se pierde nada.

- **XAMPP:** copia la carpeta en `htdocs` y abre `http://localhost/doj-web`. `config.php` ya viene con usuario `root` sin contraseña.
- **Hosting:** pon en `config.php` el usuario y la contraseña de MySQL que te dé el panel y sube la carpeta (con el archivo oculto `.htaccess`).

Después entra en `/manual` con Discord `admin` y PIN `0000` y **cambia el PIN** en *Mi expediente*. Cambia también el código de mando en `config.php`. `install.php` ya solo sirve para comprobar que todo va bien: puedes borrarlo.

## Cómo meter el Código Penal

Ve a **Panel de mando**. Tienes tres formas:

- **Código Penal › Importar:** copia las filas desde Excel o Google Sheets y pégalas. Columnas, en este orden:
  `capítulo ; artículo ; delito ; descripción ; multa ; meses ; gravedad`
  Deja marcada la casilla para borrar los 8 artículos de ejemplo. Con esto funcionan la calculadora, el test y el buscador.
- **Temario › Importar temario de golpe:** si el código penal está en texto (con explicaciones), pégalo con encabezados:
  ```
  # Código Penal (IC)
  ## 1 Delitos contra las personas
  ### 1.1 Agresión
  Texto del artículo…
  ```
- **A mano:** cada artículo, apartado, checklist, código, plantilla y nota se puede crear, editar y borrar desde su pestaña.

> El contenido de ejemplo (normativas, artículos, checklists…) está para que veas cómo queda. Edítalo o bórralo cuando metas el vuestro.

## Personalizar

- **Textos de la portada, divisiones, galería y rangos:** `inc/sitio.php`.
- **Color de acento:** `--accent` al principio de `assets/css/style.css` (ahora dorado).
- **Fotos de la galería:** súbelas a `assets/img/galeria/` y pon el nombre del archivo en `'img'` dentro de `inc/sitio.php`. Mientras tanto se usan ilustraciones.
- **Reincidencia/conformidad de la calculadora:** en `manual/codigo-penal.php` (busca `1.5` y `0.75`).

## Roles

| Rol | Qué puede hacer |
|---|---|
| Miembro | Usar el manual y las herramientas de estudio. |
| Mando | Además, aprobar cuentas, poner rangos y ver el progreso de los miembros. Se activa con el código de mando en *Mi expediente* o lo asigna un admin. |
| Admin | Todo: denuncias, contenido, roles y resetear PIN. |

## Probar en tu ordenador

Sin instalar MySQL, con SQLite:

```bash
DOJ_DB=sqlite php -S localhost:8000 router.php
```

Abre http://localhost:8000 (admin / PIN 0000).

## Alta desde Discord (`/contratar`)

El bot del Discord (Alfonso Miler, carpeta `Desktop\doj-discord\bot`) crea el acceso al panel al contratar a alguien, a través de `api/bot.php`:

- Busca la cuenta por el **ID de Discord** (columna `discord_id`). Si no la encuentra, busca una cuenta creada a mano con el mismo nombre de Discord y la **vincula**.
- Si ya existía, la activa y le pone el nuevo rango. Si no, la crea activa con un **PIN aleatorio** que el bot envía por MD.
- Los jefes de departamento y la Dirección reciben rol de *mando*. El Abogado Privado no recibe acceso.
- Los rangos se editan en **Panel de mando › Ajustes** y tienen que llamarse igual que los cargos del Discord.
- La API se protege con una clave que se ve y se cambia en **Panel de mando › Ajustes**; tiene que ser la misma que `DOJ_WEB_TOKEN` en el bot.

## Exámenes personalizables

Desde **Panel de mando › Exámenes**, sin tocar código:

- **Preguntas propias** de cuatro tipos: tipo test (opciones a tu gusto, la correcta con * delante), verdadero/falso, respuesta corta (con respuestas aceptadas opcionales que se corrigen solas) y desarrollo. Cada una con sus puntos y un texto de apoyo opcional.
- **Preguntas automáticas** tipo test sacadas del manual (0 = ninguna).
- **Opciones:** barajar preguntas y opciones, y enseñar o no la nota al entregar.
- **Corrección:** en «Ver respuestas y corregir» se cambian los puntos de cualquier pregunta, se pone una nota final a mano y un comentario que ve el miembro.

## Gestión del personal y sistema (todo desde Panel de mando)

- **Historial**: quién hizo qué en el panel, desde Discord (bot) y lo que hace el sistema solo.
- **Papelera**: todo lo borrado se puede restaurar (con lo que dependía de ello). Se vacía sola solo si lo indicas en Ajustes.
- **Copias de seguridad**: una automática al día (se guardan 14) en `data/copias`, más las que hagas a mano. Se descargan y restauran desde Ajustes.
- **Entrar con Discord**: en Ajustes pon el Client ID / Client Secret y añade la dirección de redirección que se indica allí en el Developer Portal. El PIN sigue como alternativa; tras 5 fallos la cuenta se bloquea 15 minutos.
- **Sincronización con Discord**: cambiar rango o estado en Miembros cambia los roles en Discord; cambiar cargos en Discord (o salir del servidor) actualiza o suspende la cuenta web. Nunca se borra nada.
- **Comandos del bot**: /contratar, /ascender, /degradar, /despedir (suspende la cuenta web) y /sancionar (también desde la pestaña Sanciones).
- **Oposiciones**: menú en 🎓・oposiciones-doj → pestaña Oposiciones → asignar examen (crea la cuenta y la envía por MD) → Contratar (el bot da los roles).
- **Exámenes**: intentos por miembro, fecha límite, corrección por pregunta en bloque y exportación a CSV.
- **Avisos por Discord** (denuncias, exámenes por corregir, cuentas nuevas y notas por MD): se activan y desactivan en Ajustes.
