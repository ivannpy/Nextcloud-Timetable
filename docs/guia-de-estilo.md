<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Guía de estilo de Horario

Lo que Horario (*Timetable*) comparte con Calendario está en la documentación común
de la familia, en [Nextcloud-Common](https://github.com/ivannpy/Nextcloud-Common):

| Documento común | Qué tiene |
| --- | --- |
| [Guía de estilo visual](https://github.com/ivannpy/Nextcloud-Common/blob/main/guia-de-estilo.md) | Principios, colores de la interfaz, formas, tipografía, espacio, la semana, listas, widgets, iconos, interacción, textos y accesibilidad |
| [Temas de color](https://github.com/ivannpy/Nextcloud-Common/blob/main/temas.md) | Paleta de once colores, los ocho temas y sus reglas |
| [Inicio de sesión](https://github.com/ivannpy/Nextcloud-Common/blob/main/inicio-de-sesion.md) | Cómo se conectan los clientes nativos |

Aquí solo queda lo que tiene Horario y no Calendario. Si algo vale para las dos apps,
va en la guía común y no se repite aquí. Los valores salen del código; al final se
dice de qué archivo.

## Navegación

La barra lateral tiene hasta tres grupos, cada uno plegable. Un grupo vacío no se
muestra.

| Grupo | Icono | Qué tiene | Orden |
| --- | --- | --- | --- |
| Horarios | `mdiCalendarClock` | Los horarios no archivados | Por nombre o por último cambio |
| Listas de tareas | `mdiFormatListChecks` | Las listas no archivadas | Por fecha, por nombre o por último cambio |
| Archivados | `mdiArchiveOutline` | Horarios y listas archivados, juntos | El de cada grupo |

- **El que se ve en los widgets** cambia su icono por `mdiCheckCircle`, con el nombre «Se muestra en los widgets» para los lectores de pantalla.
- **Una lista con tareas abiertas** muestra su número en una burbuja.
- **Archivar** solo cambia de grupo: el horario o la lista sigue pudiendo estar en los widgets. Se sincroniza con todos los dispositivos.
- El grupo que el usuario pliega y el orden elegido se recuerdan en el navegador.

### Menú de cada elemento

| Horario | Lista de tareas | Archivado |
| --- | --- | --- |
| Mostrar en los widgets | Fijar o dejar de fijar en los widgets | Desarchivar |
| Editar | Cambiar nombre | Eliminar… |
| Duplicar | Archivar | |
| Archivar | Eliminar… | |
| Eliminar… | | |

Eliminar un horario o una lista pregunta antes, porque el archivo va a los archivos
borrados y no se deshace desde la app.

## Tareas

Lo que dice la guía común en «Listas» vale aquí. Además:

- **Menú de la tarea («…»):** Subir, Bajar, Mover al principio, Mover al final y Eliminar. Con una sola tarea abierta, o en una completada, solo queda Eliminar, y se muestra directamente como un icono de papelera.
- **Clic en el título:** abre el formulario de la tarea, que también tiene Eliminar.
- **Eliminar una tarea no pregunta:** se puede deshacer en el aviso que aparece abajo.
- **Completadas:** «Eliminar completadas» aparece al abrir la sección, y también se puede deshacer.

## Ajustes

Un diálogo con tres secciones, en este orden:

| Sección | Qué tiene | Dónde se guarda |
| --- | --- | --- |
| Colores | Los ocho temas, con una muestra de cada uno | En el navegador |
| Widgets | «Mostrar la lista de tareas de hoy» | En el servidor, para todos los dispositivos |
| Otras apps | «Mostrar las listas en otras apps de tareas» (CalDAV), apagado | En el servidor, para todos los dispositivos |

Cada interruptor lleva debajo una frase que dice qué cambia y a quién afecta.

## Avisos de archivos

Si hay archivos en `.Timetable` que no se pueden usar, arriba de la página aparece
una tarjeta de aviso (`NcNoteCard`, tipo *warning*) con una fila por archivo: su
nombre y el motivo en una frase («está dañado o no pertenece ahí», «está bloqueado
por otra aplicación en este momento»). La app nunca cambia esos archivos.

## Iconos propios de Horario

Los comunes están en la guía común. Estos solo existen aquí:

| Significado | Web (`@mdi/js`) | Apple (SF Symbols) |
| --- | --- | --- |
| Archivar | `mdiArchiveArrowDown` | `archivebox` |
| Desarchivar | `mdiArchiveArrowUp` | `tray.and.arrow.up` |
| Grupo «Archivados» | `mdiArchiveOutline` | – |
| Subir, bajar una tarea | `mdiArrowUp`, `mdiArrowDown` | – |
| Al principio, al final | `mdiArrowCollapseUp`, `mdiArrowCollapseDown` | – |
| Eliminar completadas | `mdiDeleteSweep` | – |
| Mostrar u ocultar completadas | `mdiChevronRight`, `mdiChevronDown` | – |
| Lista sin tareas abiertas | `mdiCheckAll` | – |

## Icono de la app

En Nextcloud es [app.svg](../img/app.svg), de 20 × 20 y un solo color: un marco de
2 px con tres bloques de distinta altura. El icono de Apple y su fondo están en la
guía común, en «Icono de la app» y «Marca».

## De dónde sale cada valor

| Tema | Web | Apple (repositorio de los clientes) |
| --- | --- | --- |
| Paleta y contraste | [color.js](../src/utils/color.js) | `TimetableCore/HexColor.swift` |
| Temas | [themes.json](../src/themes.json), [theme.js](../src/utils/theme.js) | `TimetableCore/ColorTheme.swift`, `TimetableUI/ThemeViews.swift` |
| Semana | [WeekGrid.vue](../src/components/WeekGrid.vue) | `TimetableUI/WeekGrid.swift`, `BlockView.swift` |
| Carriles y horas visibles | [layout.js](../src/utils/layout.js) | `TimetableCore/WeekLayout.swift` |
| Arrastrar | [useDrag.js](../src/useDrag.js) | `TimetableUI/WeekGrid.swift` |
| Tareas | [TaskList.vue](../src/components/TaskList.vue) | `TimetableUI/TaskListView.swift` |
| Navegación, avisos | [App.vue](../src/App.vue) | `TimetableUI` |
| Ajustes | [SettingsDialog.vue](../src/components/SettingsDialog.vue) | `TimetableUI` |
| Widgets | – | `TimetableUI/WidgetViews.swift`, `TasksWidgetView.swift` |
| Icono | [app.svg](../img/app.svg) | `scripts/make-icon.swift` |

`src/themes.json` es el original de los temas para toda la familia: si cambia, se
copia a los demás repositorios, como dice
[temas.md](https://github.com/ivannpy/Nextcloud-Common/blob/main/temas.md#una-sola-fuente). Si cambia un valor que
está en la guía común, se cambia allá.
