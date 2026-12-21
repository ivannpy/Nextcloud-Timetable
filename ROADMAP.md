<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Hoja de ruta

Qué tiene la app Horario (*Timetable*) para Nextcloud hoy y hacia dónde puede ir.
La primera parte es un hecho; la segunda son **propuestas**, no promesas: cada
una se decide, se diseña y se documenta antes de escribir código.

Versión actual: **0.7.0** (20 de diciembre de 2026). El detalle de cada versión
está en el [CHANGELOG](CHANGELOG.md), y lo que hace la app para quien la usa, en
[funcionalidades.md](docs/funcionalidades.md). Los clientes nativos tienen su
propia [hoja de ruta](../Nextcloud-Timetable-Clients/ROADMAP.md), con las mismas
secciones numeradas que esta.

## Cómo leer esta hoja

| Marca | Significado |
| --- | --- |
| ✅ | Publicado |
| 🔜 Ahora | Lo siguiente que se haría, probablemente en la próxima versión |
| 🧭 Después | Tiene sentido y está pensado, pero espera a lo de «Ahora» |
| 💡 Idea | Por discutir. Puede no hacerse nunca |

Reglas que valen para todo lo de abajo:

- Los archivos JSON siguen siendo la única copia de los datos. Nada nuevo se
  guarda solo en la base de datos.
- Todo cambio en la API o en el formato va al CHANGELOG, en «For clients», con
  cómo lo detecta un cliente. Los clientes nativos viven en otro repositorio y
  siguen esa sección.
- La app no manda nada a otros servidores: sin telemetría, sin recursos externos.

---

## Lo que ya hay

### Horarios ✅

- Vista semanal con actividades como bloques de color, que se arrastran a otro día
  u hora y se ajustan a cuartos de hora (0.1).
- Varios horarios: crear, editar, duplicar y eliminar. Uno es el activo para los
  widgets (0.1).
- Vigencia con primer y último día, días visibles e inicio de semana en lunes o
  domingo (0.1).
- Agregar con un clic en un hueco, deshacer al mover o eliminar, actividades
  simultáneas lado a lado, «Sin hora» y línea de la hora actual (0.1).
- Widget del panel «Próximas actividades», también en las apps móviles de
  Nextcloud (0.1).
- La semana tiene las 24 horas y abre en las que usa el horario (0.6).
- Deshacer y rehacer cualquier cambio de un horario o una lista, con botones junto
  al título o Ctrl/Cmd+Z, como en los clientes Apple (0.7).

### Listas de tareas ✅

- Listas con título, notas, fecha límite y tareas completadas. Una lista nueva se
  llama como el día en que se crea (0.2).
- Cada lista es también un calendario de tareas por CalDAV, por ejemplo para
  Nextcloud Tasks (0.2), mucho más rápido con muchas tareas (0.5). Desde la 0.6
  es un ajuste apagado por defecto, para que no salgan en Calendario.
- Borrar una tarea desde su menú (0.6).
- Archivar horarios y listas, sincronizado en todos los dispositivos (0.6).
- Navegación agrupada, plegable y ordenable; las listas con fecha en el nombre se
  ordenan por esa fecha (0.2).
- La lista de hoy en los widgets, con una lista fijada que se respeta si no es
  de otro día (0.3).
- Mover tareas arrastrando, con el menú o con Alt y las flechas, con el mismo orden
  en otras apps (`X-APPLE-SORT-ORDER`) (0.4).
- Posponer tareas 1 día, 3 días, 1 semana o 1 mes en listas con nombre de fecha;
  las tareas nuevas van arriba; seleccionar varias tareas y actuar sobre todas,
  como en macOS (0.7).

### Apariencia ✅

- Ocho temas de color: Clásico, Pastel, Vivo, Océano, Bosque, Atardecer, Frambuesa
  y Grafito. Los archivos guardan siempre el color clásico (0.5).
- Modo claro y oscuro del sistema; traducción al español (0.1).

### Datos, privacidad y seguridad ✅

- Cada horario y cada lista es un archivo JSON en la carpeta oculta `.Timetable/` (antes `Timetable/`, 0.6): copiar la carpeta
  es una copia de seguridad completa (0.1).
- Detección de conflictos con `If-Match` y ETag calculado del contenido (0.1).
- Un archivo abierto en un editor como Text ya no impide guardar, y un archivo
  bloqueado no hace fallar la lista; `folderId` avisa si el servidor perdió sus datos (0.6).
- Archivos dañados, demasiado grandes, de una versión más nueva o duplicados se
  avisan y nunca se tocan (0.1).
- Nunca escribe en una carpeta cifrada de extremo a extremo, compartida por otra
  persona o que es un archivo (0.1, 0.5).
- Límites por usuario y de cambios por minuto en la API (0.1).
- Al desactivar o quitar la app se borran sus cuatro preferencias de la base de
  datos; los archivos se quedan (0.5).
- Una contraseña de aplicación sin acceso a los archivos recibe `403` y no una
  cuenta vacía (0.5).
- Sin telemetría ni recursos de otros sitios; el README explica qué se guarda y
  dónde (0.5).

### Para clientes y desarrollo ✅

- API OCS v1 documentada en [api.md](docs/api.md) y [OpenAPI](openapi.json), con
  capacidades para detectar cada versión.
- Casos de prueba compartidos para clientes: [lista de hoy](docs/lists-for-today.json)
  y [mover tareas](docs/move-tasks.json).
- Clientes nativos para macOS, iPhone y iPad (otro repositorio), con trabajo sin
  conexión, varias cuentas y widgets.
- Nextcloud 33 a 35, PHP 8.2 a 8.5, uso de IA declarado según la política de
  Nextcloud.

---

## Propuestas

### 1. Tableros kanban: un tercer objeto central

Junto a horarios y listas, un **tablero** con columnas y tarjetas que se arrastran
entre ellas. Encaja en lo que ya hay: el código trata horarios y listas como dos
tipos de un mismo «documento» (`DocumentService`, `DocumentStorage`,
`DocumentValidator`), así que un tablero sería el tercero.

¿Por qué no basta [Deck](https://apps.nextcloud.com/apps/deck)? Deck guarda en la
base de datos y no trabaja sin conexión en los widgets de Apple. Aquí un tablero
sería un archivo que el usuario puede copiar y leer sin la app, con el mismo
manejo de conflictos y los mismos clientes.

```mermaid
erDiagram
    TABLERO ||--o{ COLUMNA : contiene
    COLUMNA ||--o{ TARJETA : contiene
    TARJETA }o--o{ ETIQUETA : lleva

    TABLERO {
        uuid id
        texto nombre
        etiquetas etiquetas "nombre y color de la paleta"
    }
    COLUMNA {
        uuid id
        texto nombre
        numero limite "opcional, WIP"
        booleano hecho "sus tarjetas cuentan como terminadas"
    }
    TARJETA {
        uuid id
        texto titulo
        texto notas
        color color "opcional, de la paleta"
        fecha vence "opcional"
        lista checklist "opcional"
        instante archivada "opcional"
    }
```

| Fase | Qué | Estado |
| --- | --- | --- |
| A. Formato y API | Archivos en `.Timetable/Boards`, con su propio `schemaVersion`. Capacidad `boardSchemaVersion`. `GET /boards`, `GET\|PUT\|DELETE /boards/{id}`, `GET\|PUT /boards/active`. Mover tarjetas como operación con los IDs de sus vecinas, igual que las tareas, y casos de prueba en `docs/move-cards.json`. Comparte el límite de archivos. | 🔜 Ahora |
| B. Web | Vista de columnas con arrastrar tarjetas y columnas, teclado (Alt + flechas), deshacer, plegar columnas y archivar tarjetas. Grupo «Tableros» en la navegación y en el botón de agregar. | 🔜 Ahora |
| C. Clientes y widgets | Tablero en los clientes Apple, widget con una columna elegida («En curso»), y widget del panel de Nextcloud. | 🧭 Después |
| D. Integraciones | Tarjetas como tareas por CalDAV (columna ↔ `STATUS` o categoría), convertir una tarea de una lista en tarjeta y al revés, importar un tablero exportado de Deck. | 💡 Idea |

Preguntas abiertas: ¿un tablero puede enlazar actividades de un horario? ¿Qué
pasa al mover una tarjeta a una columna «hecho»: se marca completada en CalDAV?
¿Cuántas tarjetas por tablero (propuesta: 500, como las tareas)?

### 2. Privacidad y seguridad

| Propuesta | Detalle | Estado |
| --- | --- | --- |
| **Cifrado de extremo a extremo** | Hoy la app se niega a usar una carpeta E2EE (pospuesto a propósito). Propuesta: un cifrado propio por documento, en vez del E2EE de Nextcloud. El archivo guarda en claro solo `id`, `schemaVersion` y el tipo, y el resto va cifrado (por ejemplo XChaCha20-Poly1305 o AES-GCM, con la clave derivada de una frase con Argon2id). El servidor sigue detectando conflictos, porque el ETag sale del contenido cifrado. Se pierde en el servidor: validación del contenido, CalDAV, widget del panel y orden por fecha. Primero en los clientes nativos (Keychain); la web pediría la frase en cada sesión. Necesita un documento de diseño y una revisión externa antes de escribir código. | 🧭 Después |
| Diseño del cifrado por escrito | `docs/cifrado.md`: modelo de amenazas, qué queda en claro, rotación y pérdida de la clave, y cómo detecta un cliente un documento cifrado. Es el paso previo de lo anterior. | 🔜 Ahora |
| Auditoría de dependencias en CI | `composer audit` y `npm audit` en cada PR, además de Dependabot. | 🔜 Ahora |
| Análisis de *taint* de Psalm | Activar `--taint-analysis` en `make check` para seguir datos del usuario hasta salidas peligrosas. | 🔜 Ahora |
| Pruebas de *fuzzing* del validador | Archivos JSON al azar contra `TimetableValidator`, `TaskListValidator` y el futuro de tableros: nunca deben lanzar otra cosa que el error esperado. | 🧭 Después |
| Registro más discreto | Opción para no escribir nombres de archivo en el log, solo el `id`. | 🧭 Después |
| Widget del panel discreto | Ajuste para mostrar solo hora y color, sin títulos, en el widget del panel. Los widgets de los clientes ya no reciben notas y en iOS se ocultan con el dispositivo bloqueado. | 🧭 Después |
| Exportar y borrar mis datos | Un botón que descarga un ZIP con todo y otro que lo borra, con confirmación. Ayuda con el RGPD aunque los archivos ya sean del usuario. | 🧭 Después |
| Versiones firmadas y reproducibles | Publicar el hash del paquete y un SBOM (CycloneDX) en cada versión. | 💡 Idea |
| Política de soporte de seguridad | SECURITY.md con tiempos de respuesta y qué versiones reciben arreglos. | 💡 Idea |

### 3. Nuevas funciones

| Propuesta | Detalle | Estado |
| --- | --- | --- |
| Semanas alternas (A/B) | Una actividad puede ser «cada semana», «semana A» o «semana B», con la semana de inicio en el horario. Hoy está en «Lo que no hace». | 🧭 Después |
| Vista «Hoy» | Una página con lo de hoy del horario activo, la lista de hoy y, más adelante, las tarjetas «En curso». | 🧭 Después |
| Exportar | Horario a PDF o para imprimir, y a ICS para un calendario (solo exportar: sigue sin ser un calendario). | 🧭 Después |
| Importar | Desde CSV y desde ICS con eventos semanales. | 💡 Idea |
| Búsqueda de Nextcloud | Encontrar actividades, tareas y tarjetas desde la búsqueda unificada. | 🧭 Después |
| Widget del panel para tareas | La lista de hoy en el panel, como ya tienen los clientes. | 🔜 Ahora |
| Compartir de solo lectura | Enlace público o con otro usuario para ver un horario (por ejemplo, el de clases para la familia). Requiere pensar bien la privacidad y no puede ir con E2EE. | 💡 Idea |
| Horarios por CalDAV de solo lectura | Para verlos en el calendario del teléfono sin la app. | 💡 Idea |
| Etiquetas y filtros | Las mismas etiquetas en tareas y tarjetas. | 💡 Idea |
| Tareas recurrentes y subtareas | Con cuidado de no acercarse demasiado a Nextcloud Tasks. | 💡 Idea |
| Plantillas | Crear un horario o un tablero desde una plantilla (semana escolar, Kanban básico). | 💡 Idea |
| Más idiomas | Llevar las traducciones a Transifex de Nextcloud. | 🧭 Después |
| Accesibilidad | Revisión con lector de pantalla y teclado de la semana y del tablero. | 🔜 Ahora |

### 4. Temas de color inspirados en editores de código

Temas populares de editores y terminales cuya licencia permite usar sus colores.
Se revisaron los archivos de licencia de cada proyecto el 19 de diciembre de 2026.
Ninguno exige más que conservar el aviso de copyright y la licencia, así que cada
tema nuevo lleva su crédito en `src/themes.json` (campo propuesto `source`) y en
la guía común de [temas](https://github.com/ivannpy/Nextcloud-Common/blob/main/temas.md).

| Tema | Variantes | Licencia | Fuente |
| --- | --- | --- | --- |
| Solarized | Claro y oscuro | MIT, Ethan Schoonover | [altercation/solarized](https://github.com/altercation/solarized) |
| Gruvbox | Claro y oscuro | MIT/X11 (según su README) | [morhetz/gruvbox](https://github.com/morhetz/gruvbox) |
| One Dark / One Light (Atom) | Claro y oscuro | MIT, GitHub | [atom/atom](https://github.com/atom/atom) |
| Nord | Solo oscuro | Apache-2.0 | [nordtheme/nord](https://github.com/nordtheme/nord) |
| Dracula | Solo oscuro | MIT | [dracula/dracula-theme](https://github.com/dracula/dracula-theme) |
| Catppuccin | Latte (claro) y Mocha (oscuro) | MIT | [catppuccin/catppuccin](https://github.com/catppuccin/catppuccin) |
| Tokyo Night | Day (claro) y Night (oscuro) | Apache-2.0 | [folke/tokyonight.nvim](https://github.com/folke/tokyonight.nvim) |
| Rosé Pine | Dawn (claro) y Main (oscuro) | MIT | [rose-pine/rose-pine-theme](https://github.com/rose-pine/rose-pine-theme) |
| Everforest | Claro y oscuro | MIT | [sainnhe/everforest](https://github.com/sainnhe/everforest) |
| Kanagawa | Lotus (claro) y Wave (oscuro) | MIT | [rebelot/kanagawa.nvim](https://github.com/rebelot/kanagawa.nvim) |
| Ayu | Light, Mirage y Dark | MIT | [ayu-theme/ayu-colors](https://github.com/ayu-theme/ayu-colors) |

Descartados: **Monokai** (el original no publica una licencia clara y Monokai Pro
es comercial) y **Material Theme** (dejó de ser libre).

Cómo se haría (🔜 Ahora, empezando por Solarized, Gruvbox, One y Catppuccin):

- **Mismas reglas que hoy** ([temas](https://github.com/ivannpy/Nextcloud-Common/blob/main/temas.md#reglas)): once
  colores distintos en el orden de la paleta clásica, acento con contraste de 4.5
  como mínimo y fondos casi blanco y casi negro. Si un color del tema original no
  llega al contraste, se ajusta su luminosidad y se anota.
- **Temas solo oscuros** (Nord, Dracula): el fondo claro se deriva de su color más
  claro, o el tema se marca como «solo oscuro» y en modo claro usa el fondo del
  sistema. Hay que decidir cuál.
- **Nada cambia en los archivos**: siguen guardando el color clásico.
- **Clientes**: copiar `themes.json` a los clientes Apple y anotar los temas en
  «For clients» del CHANGELOG.
- **Elegir mejor**: con 19 temas, el selector de ajustes necesita vista previa y
  grupos («De Horario» y «De editores»).

### 5. Plataforma y publicación

| Propuesta | Estado |
| --- | --- |
| Publicar en la tienda de apps de Nextcloud (el certificado está en revisión) | 🔜 Ahora |
| Soporte de Nextcloud 36 en cuanto salga | 🧭 Después |
| Clientes para Android y escritorio Linux, sobre la misma API | 💡 Idea |

## Lo que no está previsto

Para que Horario siga siendo simple: eventos con fecha, invitados, recordatorios y
notificaciones push. Para eso está Calendario de Nextcloud.
