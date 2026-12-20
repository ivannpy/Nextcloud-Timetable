<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# Timetable

A Nextcloud app for activities that repeat every week, such as classes, work or
sports: colored blocks that you can drag to another day or time, several
timetables, and a dashboard widget with what comes next. Next to them there are
simple task lists, which start with the date as their name.

Each timetable and each list is one JSON file in the hidden `.Timetable` folder of
the user. The Files app shows it after "Show hidden files" in its settings. There
is nothing in the database except what widgets show and two settings, so a backup
of the files is a complete backup. Native clients use the same API as the web
interface, and other task apps can use the lists over CalDAV if the user turns it
on in the settings.

- [Features](docs/funcionalidades.md), [architecture](docs/arquitectura.md) with diagrams, and
  [visual style guide](docs/guia-de-estilo.md) (in Spanish), with what only Timetable has. What it shares with the Calendar app is in [Nextcloud-Common](https://github.com/ivannpy/Nextcloud-Common)
- [File format](docs/format.md)
- [API for clients](docs/api.md), also as [OpenAPI](openapi.json)
- [Changes for clients](CHANGELOG.md) in each version
- [How to publish a release](docs/publicar.md) (in Spanish)

Supports Nextcloud 33 to 35 with PHP 8.2 to 8.5.

## Encryption

| Encryption of Nextcloud | Timetable |
| --- | --- |
| None | Works |
| Server-side, with the master key (the default) | Works |
| Server-side, with a key per user | Works only if Nextcloud knows the password of the user |
| End-to-end, on the `.Timetable` folder | Not supported |

- **Key per user:** files can not be read after a login without a password, such
  as single sign-on, or after an administrator resets the password. The app
  reports them as unreadable and leaves them as they are.
- **End-to-end:** only the devices of the user have the keys, so the server can
  not read the files. The app says so and never writes into such a folder.
  Other folders can be end-to-end encrypted.

## Privacy

- **No tracking:** the app sends nothing to other servers. It has no statistics,
  no telemetry and no fonts, scripts or pictures from other sites.
- **What it keeps:** timetables and task lists are files in the hidden `.Timetable`
  folder of the user. Like any other file, an administrator can read them, and they are
  in backups, in the versions of a file and, after they are deleted, in the trash
  bin until it is emptied.
- **In the database:** only which timetable and which list widgets show, the
  switch for the list of the day, and whether the lists are calendars over CalDAV. Nextcloud deletes them together with the user.
- **In the browser:** how the lists in the navigation are sorted and folded, and the
  color theme.
- **In the log:** errors of the storage with the name of the PHP class and the
  message of Nextcloud, which can include the name of a file. Never the content.
- **Other apps:** if the user turns it on in the settings, task lists are also
  calendars over CalDAV for the user who owns them, and for nobody else. It is off
  by default, because the Calendar app of Nextcloud then shows them too. Sharing the `.Timetable` folder shares the files.
- **After removing the app:** the files stay, because they belong to the user.
  The four settings above are deleted for all users, also when the app is only
  disabled: widgets then show the default timetable and list again.

## Development

You need PHP, Composer and Node.js 24 or newer. Docker is not needed.

```bash
composer install            # PHP tools
npm ci                      # JavaScript dependencies and tools
npm run build               # or "npm run watch" while you work
scripts/dev-server.sh       # downloads Nextcloud and serves it on localhost:8080
```

The server has the accounts `admin` (password `admin`) and `alice` (password
`alice`). It lives in `.devserver/`, which you can delete at any time.

```bash
make check                  # linters, static analysis and unit tests
npm run test:api            # API tests against the running server
composer openapi            # updates openapi.json after a change to the API
npm run l10n                # updates the translations after a change to l10n/*.json
```

Every change goes into the [changelog](CHANGELOG.md) together with the code. If it
affects the API or the file format, also describe it there under "For clients",
because the native clients are in another repository and follow that section.

## Use of AI

Most of the code, tests and documentation of this app were written with an AI
coding assistant (Claude Code, by Anthropic), directed and reviewed by the
author, who tested the app on a live Nextcloud server and answers for all of it.
This follows the [AI Contribution Policy](https://github.com/nextcloud/.github/blob/master/AI_POLICY.md)
of Nextcloud:

- Commits with AI-assisted content say so with an `Assisted-by:` trailer, such as
  `Assisted-by: ClaudeCode:<model>`. The first commit was made before this rule
  and has none, although it was AI-assisted too.
- Only a person signs off a commit or opens a pull request. Contributions made
  with AI are welcome if they say so and their author understands them.

## License

[AGPL-3.0-or-later](LICENSE)
