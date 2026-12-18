<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Cómo publicar la aplicación

Resumen de la [guía de la tienda](https://nextcloudappstore.readthedocs.io/en/latest/developer.html)
y del [manual de desarrollo](https://docs.nextcloud.com/server/latest/developer_manual/app_publishing_maintenance/index.html),
consultados en diciembre de 2026.

## Una sola vez

Antes de empezar, decide el nombre de autor de `appinfo/info.xml` y el correo de
los commits: los dos quedan públicos y no se pueden cambiar en lo ya publicado.

1. **Sube el repositorio a GitHub como público.** La tienda pide el enlace al
   código. La licencia tiene que ser compatible con AGPL-3.0-or-later.
   Activa en el repositorio los reportes privados de vulnerabilidades
   (Settings → Security), porque `SECURITY.md` manda a ese formulario.
2. **Crea una cuenta en [apps.nextcloud.com](https://apps.nextcloud.com)** y
   verifica el correo. Ese correo queda visible en GitHub, porque firma el pull
   request del paso 3.
3. **Pide el certificado** en
   [Submit app for review](https://apps.nextcloud.com/developer/apps/submit) con
   el ID `timetable` y la dirección del repositorio. El botón *Generate key and
   CSR* crea la clave en el navegador. Guárdala en
   `~/.nextcloud/certificates/timetable.key` y haz una copia segura: firma todas
   las versiones y no se debe compartir ni subir a git. La tienda abre un pull
   request en
   [app-certificate-requests](https://github.com/nextcloud/app-certificate-requests),
   que revisa una persona de Nextcloud.
4. **Registra la aplicación** cuando aprueben el certificado, en
   [Register app](https://apps.nextcloud.com/developer/apps/new?app_id=timetable).
   La firma se calcula en el navegador a partir de la clave.
5. **Prepara la publicación automática.** En GitHub, crea el entorno `release`
   (Settings → Environments) y agrega dos secretos: `APP_PRIVATE_KEY`, con el
   contenido de `timetable.key`, y `APPSTORE_TOKEN`, que se obtiene en
   [la cuenta de la tienda](https://apps.nextcloud.com/account/token).

El ID de la aplicación no se puede cambiar después de registrarla.

Las capturas de pantalla son opcionales, pero la tienda las muestra en la lista de
aplicaciones. Cada una es un elemento `<screenshot>` en `appinfo/info.xml` con una
dirección HTTPS a una imagen de 2 MiB como máximo.

## Uso de IA

Nextcloud pide declarar el uso de IA en lo que se envía a sus repositorios
([AI Contribution Policy](https://github.com/nextcloud/.github/blob/master/AI_POLICY.md)),
como la solicitud del certificado:

- Marca la casilla de IA de la plantilla del pull request cuando aplique.
- La línea `Signed-off-by` (`git commit -s`) y la casilla del DCO las pone
  siempre una persona, nunca una herramienta de IA.
- En este repositorio, los commits con contenido asistido por IA llevan la línea
  `Assisted-by: ClaudeCode:<modelo>` al final del mensaje.

## En cada versión

1. Cambia la versión en `appinfo/info.xml` y `package.json`, y agrega una sección
   con ese número en `CHANGELOG.md`.
2. Ejecuta `make check` y, con el servidor de desarrollo abierto, `npm run test:api`.
3. Crea en GitHub un *release* con la etiqueta `v` más la versión, por ejemplo
   `v0.1.0`. El flujo [publish.yml](../.github/workflows/publish.yml) construye,
   firma y sube el paquete a la tienda.

Para publicar a mano: `make appstore` crea `build/artifacts/timetable.tar.gz`. Hay
que descomprimirlo, firmarlo con `occ integrity:sign-app`, comprimirlo de nuevo,
subirlo a una dirección pública y registrar esa dirección en
[Upload app release](https://apps.nextcloud.com/developer/apps/releases/new).

## Para que siga disponible

- Nextcloud publica varias versiones mayores al año. Hay que probar cada una y subir
  `max-version` en `appinfo/info.xml`; si no, la aplicación se desactiva al
  actualizar el servidor.
- Los certificados caducan. Se renuevan con la misma clave, y las versiones
  publicadas se conservan. Si la clave se pierde o se filtra, hay que pedir un
  certificado nuevo y la tienda borra las versiones anteriores.
- La tienda pide responder a los reportes de seguridad. La dirección está en
  `SECURITY.md`.
