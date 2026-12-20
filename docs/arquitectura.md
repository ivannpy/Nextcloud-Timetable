<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Arquitectura

Cómo está hecha la app de Nextcloud: sus partes, por dónde pasa un cambio y por
qué es así. Lo que hace para el usuario está en
[funcionalidades.md](funcionalidades.md), y los detalles para otros programas, en
[format.md](format.md) y [api.md](api.md).

## Vista general

```mermaid
flowchart LR
    subgraph clientes [Quién la usa]
        web["Interfaz web<br>(Vue)"]
        apple["Clientes Apple<br>(Swift)"]
        tareas["Apps de tareas<br>(Nextcloud Tasks…)"]
        panel["Panel de Nextcloud<br>y sus apps móviles"]
    end

    subgraph nextcloud [Servidor Nextcloud]
        ocs[API OCS v1]
        dav[CalDAV]
        widget[Widget del panel]
        app[["App timetable<br>(PHP)"]]
        pref[("Base de datos:<br>cuatro preferencias")]
        files[("Carpeta Timetable<br>del usuario: JSON")]
    end

    web --> ocs
    apple --> ocs
    tareas --> dav
    panel --> widget
    ocs --> app
    dav --> app
    widget --> app
    app --> files
    app --> pref
```

Hay tres entradas y un solo lugar donde están los datos. La interfaz web no tiene
ningún privilegio: usa la misma API que los clientes nativos.

## Decisiones principales

| Decisión | Por qué |
| --- | --- |
| Los archivos son la única copia de los datos | El usuario puede copiarlos, moverlos a otro servidor y leerlos sin la app. |
| La identidad es el `id` de dentro del archivo, no su nombre | El usuario puede renombrar el archivo. |
| Cada cambio nombra la versión en la que se basa (`If-Match`) | Dos dispositivos no se pisan en silencio. |
| El ETag sale del contenido (SHA-256 recortado a 32 caracteres) | El de Nextcloud puede no cambiar si un archivo cambia dos veces en un segundo. |
| Un archivo que no se puede leer se avisa y no se toca | Un cliente no debe confundir «dañado» con «eliminado», porque borraría su copia. |
| Horarios y listas comparten el código | Son dos tipos del mismo «documento»: solo cambian la validación, la carpeta y qué se muestra por defecto. |
| CalDAV traduce al vuelo | No hay una segunda copia de las tareas que sincronizar. |

## Capas de PHP

```mermaid
flowchart TD
    subgraph entradas [Entradas]
        PC["PageController<br>página y puntos de color"]
        TC[TimetableController]
        LC[TaskListController]
        UW[UpcomingActivitiesWidget]
        CP[CalendarProvider]
        TLC["TaskListCalendar<br>y TaskObject"]
    end
    subgraph logica [Lógica]
        TS[TimetableService]
        LS[TaskListService]
        AG["Agenda<br>próximas actividades"]
        DN["DayName<br>fechas en los nombres"]
        TO["TaskOrder<br>orden para CalDAV"]
        CONV["TodoConverter<br>tarea ↔ VTODO"]
    end
    subgraph datos [Almacenamiento]
        TST[TimetableStorage]
        LST[TaskListStorage]
        TV[TimetableValidator]
        LV[TaskListValidator]
    end
    NC[("API de archivos, bloqueos<br>y preferencias de Nextcloud")]

    TC --> TS
    LC --> LS
    UW --> TS
    UW --> AG
    CP --> LS
    CP --> TLC
    TLC --> LS
    TLC --> CONV
    TLC --> TO
    LS --> DN
    LS --> TO
    TS --> TST
    LS --> LST
    TST --> TV
    LST --> LV
    TST --> NC
    LST --> NC
    TS --> NC
    LS --> NC
```

Los controladores y `TaskListCalendar` validan lo que llega; el almacenamiento usa
el mismo validador al leer los archivos, porque el usuario puede editarlos.

### Las clases base

```mermaid
classDiagram
    class DocumentOCSController {
        <<abstract>>
        parseEtag()
        conflict()
        storageError()
    }
    class DocumentService {
        <<abstract>>
        list()
        get()
        create()
        update(etag)
        delete(etag)
        active()
        hold()
    }
    class DocumentStorage {
        <<abstract>>
        list()
        create()
        update()
        delete()
        tidy()
    }
    class DocumentValidator {
        <<abstract>>
        validate()
        isId()
    }
    DocumentOCSController <|-- TimetableController
    DocumentOCSController <|-- TaskListController
    DocumentService <|-- TimetableService
    DocumentService <|-- TaskListService
    DocumentStorage <|-- TimetableStorage
    DocumentStorage <|-- TaskListStorage
    DocumentValidator <|-- TimetableValidator
    DocumentValidator <|-- TaskListValidator
    DocumentService --> DocumentStorage
    DocumentStorage --> DocumentValidator
    DocumentStorage ..> Listing : devuelve
    DocumentStorage ..> StoredDocument : devuelve
```

`StoredDocument` es un documento con su ETag, fecha y archivo. `Listing` son todos
los de un tipo, más los archivos con problemas.

| Carpeta | Contenido |
| --- | --- |
| [lib/Controller](../lib/Controller) | La página y la API. Traducen errores a códigos HTTP. |
| [lib/Service](../lib/Service) | Reglas, validación y almacenamiento. |
| [lib/Dav](../lib/Dav) | Las listas de tareas como calendarios CalDAV. |
| [lib/Dashboard](../lib/Dashboard) | El widget del panel. |
| [lib/Model](../lib/Model), [lib/Exception](../lib/Exception) | Tipos que pasan entre las capas. |
| [lib/Migration](../lib/Migration) | Borra las preferencias al desactivar o quitar la app. |
| [lib/Capabilities.php](../lib/Capabilities.php) | Dice a los clientes qué versión de la API y del formato hay. |

## Cómo se guarda un cambio

```mermaid
sequenceDiagram
    autonumber
    participant C as Cliente
    participant K as Controlador
    participant S as Servicio
    participant A as Almacenamiento
    participant F as Archivo

    C->>K: PUT /timetables/{id}<br>If-Match: "etag"
    K->>K: Validar el documento
    K->>S: update(documento, etag)
    S->>S: Bloquear los cambios de este usuario
    S->>A: list()
    A->>F: Leer y validar cada archivo
    A-->>S: Documentos con su ETag
    alt El ETag ya no es el mismo
        S-->>K: ConflictException
        K-->>C: 412 conflict, con el ETag actual
    else Es el mismo
        S->>A: update()
        A->>F: Leer otra vez y comparar
        A->>F: Escribir
        A-->>S: Versión nueva
        S-->>K: Documento guardado
        K-->>C: 200 con el ETag nuevo
    end
    S->>S: Quitar el bloqueo
```

La segunda lectura, justo antes de escribir, existe porque la app Archivos y los
clientes de WebDAV no conocen el bloqueo de esta app.

Si otro dispositivo está guardando, el servicio espera cerca de un segundo y luego
la API responde `423`. Todos los códigos están en [api.md](api.md#syncing).

## Dónde están los datos

```
.Timetable/             carpeta oculta en los archivos del usuario
├── Timetables/         un JSON por horario
└── Tasks/              un JSON por lista de tareas
```

| Lugar | Qué guarda |
| --- | --- |
| Archivos del usuario | Todo el contenido |
| Base de datos (`IUserConfig`) | `active_timetable`, `active_task_list`, `follows_today` y `caldav` |
| `localStorage` del navegador | Orden de los grupos, cuáles están cerrados y el tema de color |

### Protecciones de la carpeta

Hasta la 0.5.0 la carpeta se llamaba `Timetable`, a la vista en Archivos. Si
`.Timetable` no existe y `Timetable` tiene horarios o listas (las carpetas
`Timetables` o `Tasks`, o archivos JSON), el servidor le cambia el nombre la primera
vez que la usa. Mover conserva su ID, así que `folderId` no cambia y los clientes no
notan nada. Una carpeta `Timetable` sin nada de eso es del usuario y no se toca; si
no se puede renombrar, se sigue usando donde está.

Antes de usar `.Timetable`, el almacenamiento comprueba que:

1. La contraseña de aplicación tenga permiso para usar los archivos.
2. Sea una carpeta y no un archivo.
3. Pertenezca al usuario y no venga de algo compartido. Si no, cualquiera podría
   compartir una carpeta con ese nombre y recibir los datos.
4. No esté cifrada de extremo a extremo.

## CalDAV

Solo para quien lo activa en los ajustes (`caldav`, apagado por defecto): la app
Calendario de Nextcloud muestra todos los calendarios, también estos. Apagado,
`CalendarProvider` no ofrece ninguno.

```mermaid
sequenceDiagram
    participant T as App de tareas
    participant D as CalDAV de Nextcloud
    participant P as CalendarProvider
    participant L as TaskListCalendar
    participant S as TaskListService

    T->>D: PUT …/app-generated--timetable--{id}/tarea.ics
    D->>P: Buscar el calendario
    P->>S: hold(): bloquear hasta el final
    P->>S: list()
    P-->>D: TaskListCalendar
    D->>L: Guardar el VTODO
    L->>L: TodoConverter: VTODO a tarea
    L->>L: TaskOrder: colocarla según X-APPLE-SORT-ORDER
    L->>S: update(lista, etag)
    S-->>L: Lista nueva
    L-->>T: 201 o 204
```

Lo que el formato no conoce, como una prioridad o un recordatorio, se conserva en
el campo `caldav` de la tarea.

## Interfaz web

```mermaid
flowchart TD
    main[main.js] --> App["App.vue<br>navegación, diálogos y operaciones"]
    App --> WG["WeekGrid<br>la semana"]
    App --> TL["TaskList<br>una lista"]
    App --> DLG["ActivityDialog, TaskDialog,<br>TimetableDialog, SettingsDialog"]
    App --> ST["store.js<br>una instancia por tipo"]
    WG --> UD["useDrag.js<br>ratón, dedo y lápiz"]
    TL --> UD
    WG --> LAY["utils/layout.js<br>carriles y horas"]
    WG --> COL["utils/color.js<br>paleta y contraste"]
    DLG --> COL
    ST --> API["services/api.js<br>peticiones"]
    API --> OCS[API OCS]
```

- **`App.vue`** decide qué se ve y qué hace cada acción. Los componentes solo
  reciben datos y emiten eventos.
- **`store.js`** guarda la lista y el documento abierto. `update()` recibe una
  función que cambia el documento: ante un conflicto, pide la versión nueva y la
  aplica otra vez, hasta tres intentos.
- **Cambios inmediatos:** los movimientos de bloques y los cambios de una lista se
  ven antes de que responda el servidor, y se retiran si falla.
- **Tema:** `utils/theme.js` cambia el color guardado por el del tema al mostrarlo, y al
  revés al elegir uno. El acento y el fondo son variables de CSS en `body`.
- **Volver a la página** busca cambios de otros dispositivos.
- Los componentes visuales son los de `@nextcloud/vue`. Lo propio está en la
  [guía de estilo](guia-de-estilo.md).

## Compatibilidad

| Señal | Para qué |
| --- | --- |
| `apiVersions` en las capacidades | Versiones de la API. Ahora `v1`. |
| `schemaVersion`, `taskListSchemaVersion` | Versión del formato. Un campo nuevo necesita un número nuevo. |
| `folderId` en las listas | Si cambia, el servidor perdió sus datos o usa otra carpeta: lo que falta no lo eliminó el usuario. |
| `followsToday` en `GET /tasklists` | El servidor es 0.3 o posterior. |
| [CHANGELOG.md](../CHANGELOG.md), «For clients» | Qué debe cambiar un cliente en cada versión. |
| [lists-for-today.json](lists-for-today.json), [move-tasks.json](move-tasks.json) | Casos que servidor y clientes prueban por igual. |

## Pruebas

| Orden | Qué comprueba |
| --- | --- |
| `composer test:unit` | Reglas, validación y almacenamiento, sin servidor |
| `npm test` | Utilidades y estado de la web |
| `npm run test:api` | La API y CalDAV contra un servidor en marcha |
| `make check` | Análisis estático, estilo, traducciones y las dos primeras |

GitHub Actions ejecuta todo con PHP 8.2 a 8.5 y la API con Nextcloud 33, 34 y 35.

## Dónde cambiar algo

| Quiero… | Empiezo en |
| --- | --- |
| Agregar un campo al formato | El validador del tipo, `ResponseDefinitions.php`, [format.md](format.md) y el número de versión |
| Agregar una petición | El controlador del tipo; después, `composer openapi` y [api.md](api.md) |
| Cambiar qué lista muestran los widgets | `TaskListService::active()`, `lists-for-today.json` y los clientes |
| Cambiar cómo se ve la semana | `WeekGrid.vue`, `utils/layout.js` y la [guía de estilo común](https://github.com/ivannpy/Nextcloud-Common/blob/main/guia-de-estilo.md) |
| Agregar un tipo de documento | Subclases de las cuatro clases base |
