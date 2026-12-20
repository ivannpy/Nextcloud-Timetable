<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Guía de estilo visual

Cómo se ve y se comporta Horario, en la web y en los clientes nativos, para que
otras apps de la misma familia, como Calendario, se sientan iguales. Los valores
salen del código; al final se dice de qué archivo. Lo marcado como **propuesta**
todavía no existe en Horario.

## Principios

1. **El color es del contenido.** Los bloques llevan color sólido. Todo lo demás es neutro: fondo, texto, líneas y el acento del sistema.
2. **La plataforma manda.** Se usan los componentes, tipografías y fondos de Nextcloud o de Apple. Solo se dibuja lo que no existe: la rejilla de la semana.
3. **De un vistazo.** Primero el nombre, después la hora. Si algo no cabe, se quita entero: nunca media hora ni media línea.
4. **Directo.** Se hace clic donde se quiere crear, se arrastra lo que se quiere mover y casi todo se puede deshacer.
5. **Tranquilo.** Sin adornos, degradados ni animaciones que no expliquen un cambio. El rojo se reserva para «ahora», «vencida», errores y acciones destructivas.

## Color

### Paleta de contenido

Es la del tema clásico, y la que se guarda en los archivos.

![Los once colores de la paleta](img/paleta.svg)

| Nº | Nombre | Hex | Texto | Contraste |
| --- | --- | --- | --- | --- |
| 1 | Rojo | `#c62828` | Blanco | 5.6 |
| 2 | Naranja | `#c43e00` | Blanco | 5.2 |
| 3 | Amarillo | `#f9a825` | Negro | 10.7 |
| 4 | Verde | `#2e7d32` | Blanco | 5.1 |
| 5 | Turquesa | `#007680` | Blanco | 5.4 |
| 6 | Azul | `#0072b1` | Blanco | 5.2 |
| 7 | Índigo | `#283593` | Blanco | 10.4 |
| 8 | Morado | `#6a1b9a` | Blanco | 9.4 |
| 9 | Rosa | `#ad1457` | Blanco | 7.0 |
| 10 | Café | `#5d4037` | Blanco | 9.3 |
| 11 | Gris | `#546e7a` | Blanco | 5.4 |

- **Texto:** blanco o negro, el que tenga más contraste según la fórmula de WCAG 2. En toda la paleta supera 4.5.
- **Color nuevo:** el primero de la paleta que menos se haya usado.
- **Otros colores:** el usuario puede elegir cualquiera. La regla del texto sigue valiendo.
- **Modo oscuro:** los colores no cambian. Índigo, morado y café se separan poco del fondo oscuro, así que el texto del bloque nunca puede faltar.
- **El color nunca es la única señal:** siempre va con un nombre, y cada color tiene el suyo para los lectores de pantalla.

### Temas

Un tema cambia todos los colores a la vez: los bloques, el acento y el fondo. Se
elige en los ajustes, no en cada actividad.

![Los ocho temas, sobre fondo claro y oscuro](img/temas.svg)

| Tema | Carácter | Acento claro | Acento oscuro | Fondo claro | Fondo oscuro |
| --- | --- | --- | --- | --- | --- |
| Clásico | Los colores de siempre, con el acento y el fondo del sistema | Sistema | Sistema | Sistema | Sistema |
| Pastel | Claros y suaves | `#6355a2` | `#a39add` | `#f6f6ff` | `#1d1b28` |
| Vivo | Los mismos tonos que el clásico, más intensos | `#2e48e9` | `#7fa0fd` | `#f3f7ff` | `#181d29` |
| Océano | Azules y verdes de mar | `#0b6b95` | `#64aed8` | `#eff8fe` | `#111f27` |
| Bosque | Verdes, ocres y tierra | `#277539` | `#7ab582` | `#f2f9f2` | `#152016` |
| Atardecer | Rojos, naranjas y morados | `#af2f09` | `#ed8368` | `#fff4f1` | `#271915` |
| Frambuesa | Rosas y violetas | `#ab1d72` | `#e979b2` | `#fef4f8` | `#26181f` |
| Grafito | Solo grises | `#5c646f` | `#9ea5af` | `#f5f7f9` | `#1b1d1f` |

#### Plantilla de colores

Cada tema tiene un color para cada uno de los once de la paleta, en el mismo orden.

| Se guarda como | Clásico | Pastel | Vivo | Océano | Bosque | Atardecer | Frambuesa | Grafito |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Rojo | `#c62828` | `#f8a4a1` | `#f22a36` | `#095475` | `#235430` | `#972527` | `#80183d` | `#43484e` |
| Naranja | `#c43e00` | `#f9bb92` | `#fa7c20` | `#2584b2` | `#3b8040` | `#d7352d` | `#c8115e` | `#797e85` |
| Amarillo | `#f9a825` | `#f6e193` | `#f9cc21` | `#74c4e3` | `#72ba63` | `#f47249` | `#ef6a9a` | `#b4b9c0` |
| Verde | `#2e7d32` | `#a1dca2` | `#3bbc4a` | `#0b736a` | `#b4da83` | `#fb9f44` | `#f6b5cd` | `#5e6369` |
| Turquesa | `#007680` | `#97ddd8` | `#1dcbbc` | `#37a69a` | `#2b635c` | `#f9d46b` | `#6d2073` | `#969ba2` |
| Azul | `#0072b1` | `#82c7f0` | `#1899ec` | `#8cdcd1` | `#529c89` | `#782c5c` | `#b135b1` | `#d2d8df` |
| Índigo | `#283593` | `#a0adeb` | `#3250f0` | `#1d377b` | `#666723` | `#c93f76` | `#d78adb` | `#50555b` |
| Morado | `#6a1b9a` | `#c59fe1` | `#a347ef` | `#3263c3` | `#a49c38` | `#f290a0` | `#452e86` | `#878d94` |
| Rosa | `#ad1457` | `#f4b6d2` | `#f41f94` | `#7fa4ea` | `#65452a` | `#562b71` | `#7951ca` | `#c3c8d0` |
| Café | `#5d4037` | `#ceb196` | `#a06024` | `#526771` | `#a57543` | `#9555b0` | `#ae94e6` | `#6b7077` |
| Gris | `#546e7a` | `#c1ccd7` | `#6e8398` | `#b3c7d6` | `#d5ba82` | `#885538` | `#6e5c72` | `#a5aab1` |

#### Reglas

- **El archivo no cambia.** Una actividad guarda siempre el color clásico, y cada tema muestra el suyo. Por eso cada dispositivo puede tener otro tema sin afectar a los demás.
- **Los colores propios se respetan.** Un color que no es de la paleta se ve igual en todos los temas.
- **Dónde se elige:** en Apple, hay uno para la app y otro para los widgets, que al principio es «Igual que la aplicación». En la web hay uno por navegador. El widget del panel de Nextcloud usa siempre el clásico.
- **Lo que no cambia:** el rojo de «ahora», vencido y errores, y el texto, que sigue la regla de blanco o negro.
- **Un tema nuevo** necesita once colores distintos entre sí, un acento con contraste de al menos 4.5 sobre blanco en claro y sobre su fondo en oscuro, y un fondo casi blanco y otro casi negro con un toque del acento.

### Colores de la interfaz

Se piden por su función, nunca con un valor fijo, para que sigan el tema y el modo
oscuro.

| Función | Web | Apple | Web, tema claro |
| --- | --- | --- | --- |
| Fondo | `--color-main-background` | Fondo del sistema | `#ffffff` |
| Texto | `--color-main-text` | `.primary` | `#222222` |
| Texto secundario, horas, notas | `--color-text-maxcontrast` | `.secondary` | `#6b6b6b` |
| Líneas de la rejilla | `--color-border` | `.separator` | `#ededed` |
| Columna de hoy, fila señalada | `--color-background-hover` | `.quinary` | `#f5f5f5` |
| Acento: botón principal, lugar donde caerá una tarea | `--color-primary-element` | `.tint` | El del servidor |
| Hora actual | `--color-element-error` | `.red` | `#c90000` |
| Error, tarea vencida | `--color-text-error` | `.red` | `#bf0000` |
| Conexión sin cifrar | – | `.orange` | – |

En el tema clásico, el acento lo decide el administrador en la web y el sistema en
Apple. Los demás temas cambian el acento y el fondo; el resto se deriva de ellos o
se queda igual.

### Marca

| Uso | Valor |
| --- | --- |
| Azul de la familia, y color por defecto | `#0072b1` |
| Fondo del icono de Horario | Degradado vertical de `#0091dc` (arriba) a `#005a94` (abajo) |

## Formas

| Elemento | Web | Apple |
| --- | --- | --- |
| Bloque de la semana | 8 px | 7 pt, esquina continua |
| Bloque en un widget | – | 3 pt, esquina continua |
| Aviso flotante, visor de la cámara | El de Nextcloud | 12 pt |
| Etiqueta «Sin hora» | El de un botón | Cápsula |
| Barra de color en un widget | – | Cápsula de 4 pt de ancho |
| Muestra de color, día elegido | El de `NcColorPicker` y las casillas | Círculo |

- **Sin bordes** en los bloques: los separa un hueco de 2 px.
- **Sombra** solo para lo que flota: el bloque que se arrastra y los avisos.
  - Web: `0 4px 12px var(--color-box-shadow)`.
  - Apple: radio 6 y 3 pt hacia abajo en el bloque; radio 8 en el aviso.
- **Material** (`.regularMaterial`) en Apple para lo que tapa contenido.

## Tipografía

Siempre la fuente del sistema o la de Nextcloud. La jerarquía sale del peso y del
color, más que del tamaño.

| Texto | Web | Apple |
| --- | --- | --- |
| Título de la página | 20 px, negrita | Título de la ventana o de la barra |
| Días de la semana | Normal; hoy en negrita | `.callout`; hoy en seminegrita |
| Horas de la rejilla | 12 px | `.caption`, cifras de ancho fijo |
| Nombre en un bloque | 14 px, negrita, hasta 2 líneas | `.callout`, seminegrita, hasta 3 líneas |
| Hora en un bloque | 12 px | `.caption`, opacidad 0.9 |
| Nombre en un bloque bajo | 12 px, 1 línea | `.caption`, 1 línea |
| Nombre en un bloque estrecho | 11 px, hasta 3 líneas | `.caption2`, las que quepan |
| Título de una tarea | Normal | Cuerpo |
| Notas de una tarea | 13 px, secundario, 1 línea | `.caption`, secundario, 1 línea |
| Encabezado de grupo | El de la barra lateral | `.subheadline`, seminegrita, secundario |

- En Apple se usan estilos de texto, no tamaños fijos, para respetar la letra grande. La semana tiene un tope, porque siempre son siete columnas. Los tamaños fijos (9 a 18 pt) son solo para widgets.
- Los días usan el nombre más largo que quepa **en todos**: todos largos, o todos cortos.
- Los rangos llevan raya corta con espacios: `10:00 – 12:00`. La hora sigue el formato de la región.

## Espacio y tamaño

La unidad es 4: 4, 8, 12 y 16.

| Medida | Web | Apple |
| --- | --- | --- |
| Alto mínimo de una hora | 48 px | 48 pt |
| Ancho de la columna de horas | 64 px; 48 si es estrecho | 60 pt; 44 en el teléfono |
| Separación entre bloques | 2 px | 2 pt de alto, 3 pt de ancho |
| Margen interior del bloque | 4 × 8 px; 2 × 4 si es estrecho | 5 × 7 pt; 3 × 3 en el teléfono |
| Margen de la página | 8 px arriba, 16 px a los lados y abajo | El del sistema |
| Entre campos de un formulario | 12 o 16 px | `Form` agrupado |
| Ancho máximo de una lista | 800 px | El de la ventana |
| Zona que se puede tocar | `--default-clickable-area` (34 px) | 44 × 44 pt en iOS |
| Barra lateral | La de Nextcloud | 210 a 360 pt, ideal 250 |
| Ventana en macOS | – | Mínimo 640 × 440, inicial 1000 × 700 |

La semana tiene las 24 horas y se desplaza en vertical. Se abre en las que hacen
falta, que ocupan todo el alto disponible, con 48 por hora como mínimo. Ese tamaño no
cambia mientras el horario está abierto. Por debajo de 700 px de ancho, la web pasa al modo estrecho.

## La semana

![Partes de la vista de la semana](img/semana.svg)

1. **Hoy:** nombre en negrita y columna con un fondo apenas más oscuro.
2. **Bloque:** color sólido, nombre arriba a la izquierda y la hora debajo.
3. **Ahora:** línea roja de 2 px (1.5 pt en Apple) con un punto al inicio, solo en la columna de hoy.
4. **Simultáneas:** carriles del mismo ancho, uno junto a otro. Nunca se tapan.
5. **Origen al arrastrar:** se queda en su sitio, atenuado (0.4 en la web, 0.35 en Apple).
6. **Destino al arrastrar:** el bloque completo, con sombra y la hora nueva.
7. **Horas:** a la izquierda, alineadas con su línea y en texto secundario. Se abre en las que hacen falta, con un mínimo de ocho, y el resto queda al desplazarse.

El dibujo es un esquema con el tema claro de la web, no una captura.

## Listas

- Casilla a la izquierda, título y notas en medio, fecha a la derecha. En Apple, la casilla es un círculo.
- Una fecha vencida se pone roja. Una tarea completada se tacha y pasa a texto secundario.
- Lo completado va al final, en una sección plegada con su número: «Completadas (3)».
- Al arrastrar, una línea de 2 px con el color de acento marca el destino.
- El campo para agregar está siempre arriba y conserva el foco, para escribir varias seguidas.

## Widgets

```
┌────────────────────┐   Pequeño: una actividad y la siguiente
│ Ahora              │   caption, seminegrita, secundario
│ ┃ Cálculo          │   barra de 4 pt con el color + headline
│ ┃ 10:00 – 12:00    │   subheadline, secundario
│                    │
│ Física             │   caption, peso medio
│ 12:30              │   caption, secundario
└────────────────────┘
```

- **Lista con barra de color**, no con bloques: el fondo es el del sistema y el color solo identifica.
- **Días:** «Ahora», «Hoy», «Mañana» y después el nombre del día. Sin mayúsculas sostenidas.
- **Solo filas completas:** se muestra el mayor número que quepa.
- **Semana:** los mismos bloques con 3 pt de radio y 9 pt de letra. Fuera de las fechas del horario, todo al 50 %.
- **Sin color:** si el sistema quita los colores, los bloques pasan a `.primary` al 20 % con texto normal.
- **Pantalla de bloqueo:** monocromo, con `widgetAccentable` en la barra y el nombre. El círculo se llena mientras ocurre la actividad.
- **Vacío:** un icono y una frase que dice qué pasa («No hay próximas actividades»), centrados y en secundario.

## Iconos

Material Design Icons en la web y SF Symbols en Apple. Los de la interfaz llevan
el color del texto, no uno propio.

| Significado | Web (`@mdi/js`) | Apple (SF Symbols) |
| --- | --- | --- |
| Horario | `mdiCalendarClock` | `calendar` |
| Lista de tareas | `mdiFormatListChecks`, `mdiCheckboxMarkedOutline` | `checklist` |
| Crear, agregar | `mdiPlus` | `plus` |
| Se muestra en los widgets | `mdiCheckCircle` | `checkmark.circle.fill` |
| Fijar, dejar de fijar | `mdiPin`, `mdiPinOff` | `pin`, `pin.slash` |
| Editar | `mdiPencil` | `pencil` |
| Duplicar | `mdiContentCopy` | `plus.square.on.square` |
| Eliminar | `mdiDelete` | `trash` |
| Ordenar | `mdiSort` | `arrow.up.arrow.down` |
| Ajustes | `mdiCog` | `gearshape` |
| Cuentas | – | `person.crop.circle` |
| Sincronizar | – | `arrow.clockwise` |
| Sin conexión, que se arregla solo | – | `icloud.slash` |
| Problema que necesita al usuario | Tarjeta de aviso | `exclamationmark.triangle` |

### Icono de la app

**En Nextcloud:** [app.svg](../img/app.svg), de 20 × 20 y un solo color. Un marco
de 2 px con tres bloques de distinta altura.

**En Apple:** sobre un lienzo de 1024, una hoja blanca con bloques de la paleta.

| Parte | Valor |
| --- | --- |
| Ficha en macOS | 824 × 824, radio 185. En iOS llena el lienzo y el sistema la redondea. |
| Fondo | Degradado vertical |
| Hoja | Blanca, 600 × 600, radio 70 |
| Líneas | `#d9e2e9`, de 6 de grosor |
| Bloques | 160 de ancho, radio 28, colores de la paleta |

Para otra app de la familia se conservan la ficha, el degradado, la hoja blanca y
los radios. Cambian el tono del fondo y el dibujo de la hoja.

## Interacción

| Gesto | Ratón | Dedo |
| --- | --- | --- |
| Abrir | Clic | Toque |
| Crear a una hora | Clic en un hueco | Toque en un hueco |
| Mover | Arrastrar (4 o 5 px de tolerancia) | Mantener 0.35 a 0.4 s y arrastrar |
| Cancelar | Escape | – |
| Mover con el teclado | Solo en Apple: ⌥ y flechas | – |

- Un bloque se ajusta a cuartos de hora. Un clic en un hueco propone una hora entera, o menos si no cabe, en medias horas.
- Cerca del borde, la vista se desplaza sola.
- En Apple, una vibración suave confirma que empezó el arrastre y cada cambio de lugar.
- **Animación:** solo al plegar, completar o mover tareas, con la del sistema.

### Formularios y confirmaciones

- Un formulario se abre encima. Guardar a la derecha, como acción principal; Eliminar a la izquierda en la web y en macOS, y al final del formulario en iOS.
- En los ajustes, lo que ocupa mucho espacio, como los temas, va plegado. La fila plegada dice qué está elegido.
- Los errores salen junto al campo, en rojo, y dicen qué hacer.
- **Deshacer antes que preguntar.** Se pregunta solo cuando no se puede deshacer, o cuando un dedo puede equivocarse.
- Un cambio se ve al instante, antes de que responda el servidor.

### Texto

- Frases cortas, de tú y sin signos de exclamación: «Aún no hay tareas», «Todo está hecho».
- Mayúscula solo al principio: «Nueva actividad», no «Nueva Actividad».
- Los puntos suspensivos anuncian que falta un paso: «Eliminar…», «Conectar tu Nextcloud…».
- Un error dice qué pasó y qué hacer, sin códigos.
- El nombre visible no lleva «Nextcloud», que es una marca. «Para Nextcloud» puede ir en la descripción.

## Accesibilidad

- Cada bloque se lee completo: nombre, día y hora.
- Todo lo que se arrastra se puede mover de otra forma: con el formulario, el menú o el teclado.
- El foco del teclado se ve con un contorno de 2 px del color del texto.
- Lo decorativo, como las horas y la línea de ahora, se oculta a los lectores de pantalla.
- Contraste mínimo del texto sobre un bloque: 4.5. Con un color que elija el usuario, la regla de blanco o negro siempre llega a ese mínimo. En Apple, la hora va con opacidad 0.9, y sobre naranja y verde baja a 4.49: no la atenúes más.

## Para la app de Calendario

Lo que se traslada tal cual: paleta, temas, regla del texto, rejilla, línea de ahora,
radios, espacios, widgets con barra, iconos, gestos y tono de los textos.

| En Horario | En Calendario |
| --- | --- |
| Actividad | Evento |
| Color de la actividad | Color del calendario, o el del evento si tiene uno |
| Horario activo | Calendarios visibles |
| «Sin hora», debajo | Eventos de todo el día, arriba |
| Semana sin fechas | Semana con fechas: nombre del día y número |
| Las 24 horas, abierta en las que hacen falta | Las 24 horas, abierta donde empieza el día |

### Lo que Horario no tiene (propuestas)

| Caso | Propuesta | Razón |
| --- | --- | --- |
| Evento normal | Bloque de color sólido, no un tono transparente con borde | Es la seña más visible de la familia. |
| Evento provisional | Fondo del color al 20 %, borde de 1 px del color y texto normal | Se distingue sin otro color. |
| Evento cancelado | Como el provisional, con el nombre tachado | Igual que una tarea completada. |
| Evento pasado | El mismo bloque al 50 % | Igual que un horario fuera de sus fechas. |
| Todo el día | Franja sólida, una línea, mismo radio que el bloque | Es un bloque sin horas. |
| Número de hoy | Círculo con el acento y texto blanco | Igual que un día elegido en los formularios. |
| Mes | Hasta tres puntos o franjas por día y «+2» | Solo filas completas. |
| Títulos de mes y de día | Texto normal o secundario, nunca rojo | El rojo queda para «ahora» y los problemas. |
| Color que llega del servidor | Se respeta, y se aplica la regla del texto | El usuario ya lo eligió en Nextcloud. |

### Lista de revisión

- [ ] Los bloques son sólidos, sin borde y con 8 px o 7 pt de radio.
- [ ] El texto es blanco o negro según el contraste, también con colores ajenos a la paleta.
- [ ] El rojo solo significa ahora, vencido, error o eliminar.
- [ ] El acento y el fondo salen del tema; en el clásico, del sistema o del servidor.
- [ ] Los ocho temas están, con los mismos nombres y colores.
- [ ] Una hora mide al menos 48, o lo que el usuario elija con un gesto de zoom.
- [ ] Hoy se reconoce por el peso de la letra y el fondo de la columna.
- [ ] Nada aparece cortado, ni en la app ni en los widgets.
- [ ] Funciona en modo oscuro, con letra grande y solo con teclado.
- [ ] Los widgets usan barra de color, «Ahora», «Hoy» y «Mañana».
- [ ] El icono usa la misma ficha, la hoja blanca y los mismos radios.

## De dónde sale cada valor

| Tema | Web | Apple (repositorio de los clientes) |
| --- | --- | --- |
| Paleta y contraste | [color.js](../src/utils/color.js) | `TimetableCore/HexColor.swift` |
| Temas | [themes.json](../src/themes.json), [theme.js](../src/utils/theme.js) | `TimetableCore/ColorTheme.swift`, `TimetableUI/ThemeViews.swift` |
| Semana | [WeekGrid.vue](../src/components/WeekGrid.vue) | `TimetableUI/WeekGrid.swift`, `BlockView.swift` |
| Carriles y horas visibles | [layout.js](../src/utils/layout.js) | `TimetableCore/WeekLayout.swift` |
| Arrastrar | [useDrag.js](../src/useDrag.js) | `TimetableUI/WeekGrid.swift` |
| Listas | [TaskList.vue](../src/components/TaskList.vue) | `TimetableUI/TaskListView.swift` |
| Widgets | – | `TimetableUI/WidgetViews.swift`, `TasksWidgetView.swift` |
| Icono | [app.svg](../img/app.svg) | `scripts/make-icon.swift` |

Si cambia un valor en el código, cambia también aquí. La paleta y los temas
están escritos en la web y en Apple, y tienen que ser iguales. Las pruebas de Apple
los comparan con una copia de `themes.json`: cópialo de nuevo si cambia.
