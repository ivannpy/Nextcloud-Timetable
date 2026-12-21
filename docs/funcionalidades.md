<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Funcionalidades

Qué hace la app Horario (*Timetable* en inglés) en Nextcloud, desde el punto de
vista de quien la usa. Cómo está hecha por dentro se explica en
[arquitectura.md](arquitectura.md).

## La idea en tres frases

- Un **horario** muestra las actividades que se repiten cada semana, como bloques de color.
- Una **lista de tareas** guarda lo que hay que hacer, casi siempre en un día concreto.
- Los **widgets** enseñan lo importante de ambos sin abrir la app.

No es un calendario: un horario no tiene eventos con fecha, invitados ni avisos.

## Conceptos

```mermaid
erDiagram
    HORARIO ||--o{ ACTIVIDAD : contiene
    ACTIVIDAD ||--o{ SESION : "ocurre en"
    LISTA ||--o{ TAREA : contiene

    HORARIO {
        uuid id
        texto nombre
        fecha primer_dia "opcional"
        fecha ultimo_dia "opcional"
        dias dias_visibles
        dia inicio_de_semana "lunes o domingo"
    }
    ACTIVIDAD {
        uuid id
        texto nombre
        color color
        texto notas
    }
    SESION {
        uuid id
        dia dia_de_la_semana
        hora inicio
        hora fin
    }
    LISTA {
        uuid id
        texto nombre "la fecha, al crearla"
        instante creada
    }
    TAREA {
        uuid id
        texto titulo
        texto notas
        fecha vence "opcional"
        instante completada "opcional"
    }
```

El diagrama usa nombres en español. Los del archivo están en
[format.md](format.md).

## Horarios

| Función | Detalle |
| --- | --- |
| Varios horarios | Crear, editar, duplicar y eliminar. Dos horarios no pueden tener el mismo nombre en el formulario. |
| Horario activo | El que enseñan los widgets. Se elige con «Mostrar en los widgets». |
| Vigencia | Primer y último día, ambos opcionales. Fuera de ellos, los widgets no muestran actividades. |
| Días visibles | De uno a siete. Un día oculto aparece de todos modos si tiene una actividad. |
| Inicio de la semana | Lunes o domingo. |
| Orden en la barra lateral | Por nombre o por último cambio. Se recuerda en cada navegador. |

### La semana

| Función | Detalle |
| --- | --- |
| Agregar | Con el botón, o con un clic en un hueco. El hueco propone una hora que no pisa la siguiente actividad. |
| Editar | Con un clic en el bloque: nombre, color, notas y todos sus días y horas. |
| Mover | Arrastrando el bloque a otro día u hora. Conserva su duración y se ajusta a cuartos de hora. Escape cancela. |
| Deshacer y rehacer | Cualquier cambio: agregar, editar, mover o eliminar actividades y editar el horario. Con los botones junto al título o Ctrl/Cmd+Z y Ctrl/Cmd+Mayús+Z. |
| Actividades simultáneas | Se reparten el ancho del día. |
| Actividades sin hora | Salen debajo de la semana, en «Sin hora». |
| Hora actual | Una línea roja en la columna de hoy. |
| Horas visibles | Las 24, desplazándose. Se abre en las que hacen falta para las actividades, con un mínimo de ocho. |

## Listas de tareas

| Función | Detalle |
| --- | --- |
| Crear | Con un clic. La lista recibe como nombre la fecha de hoy y se puede renombrar. |
| Tareas | Título, notas y fecha límite opcional. Una tarea nueva va arriba. Las vencidas muestran la fecha en rojo. |
| Completar | Con la casilla. Las completadas pasan a una sección plegable, la última primero. |
| Seleccionar | Un clic selecciona; Ctrl o Cmd agrega una y Mayús las de en medio. El menú o el clic derecho actúa sobre todas. Doble clic o Enter abre la tarea; en pantallas táctiles, tocarla. |
| Mover | Arrastrando, con el menú de la tarea o con Alt y las flechas, también varias a la vez. Solo las abiertas. |
| Posponer | En una lista que se llama como un día: 1 día, 3 días, 1 semana o 1 mes. La tarea va arriba de la lista de ese día, que se crea si no existe. |
| Deshacer y rehacer | Cualquier cambio de la lista: agregar, completar, editar, mover, posponer o eliminar tareas y renombrar la lista. |
| Orden de las listas | Por fecha, por nombre o por último cambio. Una lista que se llama como un día se ordena por ese día. |
| Otras apps | Si se activa en los ajustes, cada lista es también un calendario de tareas por CalDAV, por ejemplo para Nextcloud Tasks. Viene apagado, porque entonces la app Calendario también las muestra. |

### Qué lista muestran los widgets

```mermaid
flowchart TD
    A{"¿Hay una lista fijada<br>que todavía existe?"}
    A -- Sí --> B[Candidata: la fijada]
    A -- No --> C[Candidata: la más nueva]
    B --> D{"¿Está activado «Mostrar la<br>lista de tareas de hoy»?"}
    C --> D
    D -- No --> Z([Mostrar la candidata])
    D -- Sí --> E{"¿Es la fijada, y se llama como hoy<br>o no se llama como ningún día?"}
    E -- Sí --> Z
    E -- No --> F{"¿Hay una lista que<br>se llame como hoy?"}
    F -- Sí --> G([Mostrar la de hoy])
    F -- No --> Z
```

Así, una lista fijada que se llama «Compras» se queda, y una fijada de ayer deja
su lugar a la de hoy. Las reglas exactas, con los empates, están en
[api.md](api.md#the-list-for-today).

## Temas de color

En los ajustes se elige entre ocho temas, que cambian a la vez los bloques, los
botones y el fondo: Clásico, Pastel, Vivo, Océano, Bosque, Atardecer, Frambuesa y
Grafito. Vale solo para ese navegador y no cambia los archivos. Los colores están en
la guía común de [temas](https://github.com/ivannpy/Nextcloud-Common/blob/main/temas.md).

## Widget del panel

«Próximas actividades» sale en el panel de Nextcloud y en los widgets de sus
aplicaciones móviles. Muestra las siguientes actividades del horario activo, con
su color, el día y la hora. No hay un widget del panel para las tareas.

## Archivos y seguridad de los datos

| Situación | Qué hace la app |
| --- | --- |
| Copias de seguridad | Cada horario y cada lista es un archivo JSON en la carpeta oculta `.Timetable`. Copiar la carpeta basta. Archivos la muestra con «Mostrar archivos ocultos» en sus ajustes. |
| Dos dispositivos cambian lo mismo | Ninguno pisa al otro en silencio: el segundo recibe un aviso de conflicto y aplica su cambio a la versión nueva. |
| Archivo dañado o de una versión más nueva | Se avisa y no se toca. |
| Eliminar | El archivo va a la papelera de Nextcloud, si está activada. |
| Carpeta cifrada de extremo a extremo, compartida por otra persona, o un archivo con ese nombre | Se explica el problema y no se escribe nada. |
| Desinstalar la app | Los archivos se quedan. |

## Límites

| Qué | Máximo |
| --- | --- |
| Horarios y listas, juntos | 100 archivos y 8 MiB |
| Tamaño de un archivo | 256 KiB |
| Actividades por horario | 100 |
| Sesiones por actividad | 50 |
| Tareas por lista | 500 |
| Nombre de un horario, una actividad o una lista | 100 caracteres |
| Título de una tarea | 250 caracteres |
| Notas | 2000 caracteres |
| Cambios por la API | 120 por minuto en cada operación |

## Lo que no hace

- Semanas alternas (A/B), eventos con fecha, invitados y recordatorios.
- Compartir un horario o una lista desde la app.
- Cifrado de extremo a extremo.
- Ofrecer los horarios por CalDAV. Solo las listas de tareas.

## Dónde está cada función

| Función | Web | macOS | iPhone y iPad |
| --- | --- | --- | --- |
| Horarios, actividades y arrastrar | Sí | Sí | Sí |
| Listas de tareas y mover tareas | Sí | Sí | Sí |
| Trabajar sin conexión | No | Sí | Sí |
| Usar sin cuenta | No | Sí | Sí |
| Varias cuentas a la vez | No | Hasta 5 | Hasta 5 |
| Temas de color | Sí | Para la app y para los widgets | Para la app y para los widgets |
| Widget de próximas actividades | Panel | Sí | Sí, también en la pantalla de bloqueo |
| Widget de la semana | No | Sí | Sí |
| Widget de tareas | No | Sí | Sí, también en la pantalla de bloqueo |
