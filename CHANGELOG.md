# Changelog

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

Each version has a section **For clients** with what changed in the API and the
file format. Every change there needs at least that version of the server, and the
section says how a client finds out whether the server has it. "Must" marks what a
client has to do to keep working or to not lose data. The details are in
[docs/api.md](docs/api.md) and [docs/format.md](docs/format.md).

## 0.7.0 - 2026-12-20

### Added

- Tasks of a list that is named after a day can be postponed by 1 day, 3 days, 1 week or 1 month, from their menu, like in the Apple clients. The task goes to the top of the list for that day, which is made if there is none, and leaves the old one. A due date on the day of the old list moves with it; a later one stays. A list older than yesterday counts as the one for yesterday. The notice that appears has "Undo".
- Every change to a timetable or a list can be undone and done again, like in the Apple clients: adding, completing, reopening, editing, moving, postponing and deleting tasks, deleting completed ones, renaming a list, and adding, editing, moving and deleting activities and editing a timetable. The buttons are next to the title, and the keys are Ctrl+Z and Ctrl+Shift+Z or Ctrl+Y (Cmd on a Mac). Undo takes back only that change, not what happened after it, also on other devices. Creating, deleting and archiving whole timetables and lists can not be undone, as before.

- Several tasks can be selected, like on macOS: a click selects a task, Ctrl or Cmd adds one, and Shift adds the ones in between. The menu "…" of a selected task, which a right click also opens, acts on all of them: complete or reopen, postpone, move and delete. A drag and Alt+Up or Alt+Down move them together. A double click or Enter opens a task, and Escape ends the selection. On a touch screen a tap still opens the task.

### Changed

- A click on a task selects it instead of opening it. A double click or Enter opens it, and the menu has "Edit".
- A new task goes to the top of the list, like in the Apple clients. Before, it went to the bottom.
- The menu of a task is always "…", also when it only has "Delete". Before, the only open task showed a loose trash icon instead.

- The visual style guide (`docs/guia-de-estilo.md`) only has what is particular to Timetable: navigation, archived items, tasks, settings and file warnings. What Timetable shares with the Calendar app is in the common documentation, `Nextcloud-Common`, and the guide links to it.
- The links to the common documentation point to its repository on GitHub, [Nextcloud-Common](https://github.com/ivannpy/Nextcloud-Common), instead of a folder next to this one.

### For clients

- Nothing changed in the API or the file format.

## 0.6.0 - 2026-12-20

### Added

- Timetables and lists can be archived, from their menu. They go to the group "Archived" in the navigation, on all devices, and "Unarchive" brings them back.

### Fixed

- A file that an editor keeps open no longer stops the app from saving it. Opening a file of the app in an editor, such as Text in the Nextcloud app for iOS, locks it until the editor closes. An editor that never loaded kept it locked until the background jobs of the server cleaned up, and every change to it failed with "Another device is saving". The app now saves through such a lock, and the editor notices the change. Locks that the user made by hand stay.
- One locked file no longer makes the whole list fail. It is shown as locked, and the others work.

### Changed

- Task lists are no longer calendars over CalDAV unless the user turns it on in the settings, under "Other apps". The Calendar app of Nextcloud showed them next to the real calendars. Who uses them in Nextcloud Tasks or Reminders has to turn it on.
- Each task has its own menu with "Delete", also when it is the only open task and when it is completed. Before, a task could only be deleted from the dialog that opens when its title is clicked, and the menu only had the moves.
- The folder of the app is hidden: it is now `.Timetable` instead of `Timetable`. The Files app shows it after "Show hidden files" in its settings. The server renames the old folder the first time it uses it, if it has timetables or lists. A folder `Timetable` without them is left as it is. The desktop client of Nextcloud only syncs it if it syncs hidden files.
- The week has all 24 hours. It still opens at the hours that the timetable needs, and the others are a scroll away, also in an empty timetable. The title and the button to add an activity stay in place.

### For clients

- **Which folder it is:** the lists of timetables and task lists have the new field `folderId`. If it is another one than before, the server lost its data, and what is missing was not deleted by the user. The rules are in [docs/api.md](docs/api.md#a-server-that-lost-its-data). Older servers do not send it.
- **CalDAV is off by default:** the list of task lists has the new field `caldav`, and `PUT /tasklists/settings` accepts `{"caldav": true}`. Both fields of that request are optional now, and the answer has both. Older servers do not send `caldav`: for them it is on.
- **Archived:** timetables and lists may have `"archived": true` at the top level, and the summaries in both lists have `archived` (true or false). The capability `archive: true` says that the server keeps it; older servers drop the field without an error, so do not send it to them. `schemaVersion` stays 1. Details in [docs/format.md](docs/format.md#both).
- **Locked files:** the lists no longer fail with `423` when a file can not be read because it is locked. The file is in `problems` with the new reason `locked` and no `id`. Treat it like `unreadable`: never drop a local copy while there is one. Requests for a document that is missing from such a list, and new documents, get `423` with `locked`: try again later. Saving through the lock of an editor needs no change in clients.
- **Folder:** the capability `folder` is `.Timetable`. Paths in `fileName` are relative to it, as before. The rename keeps `folderId`, so clients need no change.
- Nothing else changed in the API or the file format.

## 0.5.0 - 2026-12-18

### Security

- Disabling or removing the app deletes what it keeps in the database: which timetable and list widgets show, and the switch for the list of the day. The files stay.
- A folder that another user shared is never used as the `Timetable` folder, also on storages that do not name the owner of a folder.
- An app password without access to the files no longer looks like an account without timetables and lists. The API says that it is not allowed.

### Fixed

- Other task apps that ask for many tasks at once over CalDAV get them much faster: 500 tasks took about 4.5 seconds, and now take about 0.2.

### Added

- Color themes in the settings: Classic, Pastel, Vivid, Ocean, Forest, Sunset, Berry and Graphite. A theme changes the activities, the buttons and the background at once, only in this browser. The widget of the dashboard keeps the classic colors.
- The README says which data the app keeps, where, and what is left after the app or a user is removed.
- The README says that the app was written with an AI coding assistant, as the AI policy of Nextcloud asks.
- Documentation in Spanish: features, architecture with diagrams, and a visual style guide for the web interface and the native clients.

### For clients

- **App passwords without file access:** every request of the API answers `403` with the error `not_permitted`, which already existed. Before, lists were empty with `200`, and a client could take the documents for deleted. A client must keep its copies after this answer, as after any other error. There is no sign for this in the capabilities: older servers answer with empty lists.
- **After the app was disabled:** `chosenId` is `null` and `followsToday` is `true` again, and the active timetable is the first one by name. Clients need no change.
- **Color themes:** only a matter of each client. Files still have the colors of the classic palette, and a client shows the ones of the theme in their place. Colors that are not in the palette stay as they are. The colors are in [src/themes.json](src/themes.json). When the user picks a color of a theme, store the one of the classic palette.
- Nothing else changed in the API or the file format.

## 0.4.0 - 2026-12-17

### Added

- The open tasks of a list can be moved: by dragging them, with the menu of a task, or with Alt and the arrow keys.
- The order is the same in other task apps that sort by `X-APPLE-SORT-ORDER`, such as Nextcloud Tasks, in both directions.

### Fixed

- If the deletion of a task is undone, it goes back to its place and not to the end.

### For clients

- **Moving tasks:** the order of `tasks` is the order that the user sees, as before, so a move works with every server that has task lists. Now that users can change it, clients have to keep a move as an operation with the IDs of its neighbors and apply it again after `412`. The rules are in [docs/api.md](docs/api.md#moving-tasks).
- **Show** open tasks in the order of the array, also in widgets, and completed ones by `completedAt`.
- **Tests:** [docs/move-tasks.json](docs/move-tasks.json) has cases that every client should pass.
- **New field** `caldavOrder` in each task. It is only for the server: clients can ignore it and leave it out. `schemaVersion` is still 1.

## 0.3.0 - 2026-12-17

### Added

- Widgets show the task list for today: the one that is named after the current day, even if another one is newer. A pinned list with another name, such as "Shopping", stays.
- Settings in the web interface, with a switch to turn this off. It applies to all devices of the user.
- Task lists can be pinned to widgets in the web interface, which also marks the list that widgets show.

### For clients

- **List for today:** `GET /tasklists` has the new field `followsToday`, and `PUT /tasklists/settings` changes it. With it and `chosenId`, clients have to find the list to show on their own, also without a connection. The rules are in [docs/api.md](docs/api.md#the-list-for-today), and the names that stand for a day in [docs/format.md](docs/format.md#names-with-a-date).
- **Changed:** `activeId` and `GET /tasklists/active` follow the same rules. Until now, they were the chosen list or the newest one. Send the day of the device as `today` with both requests.
- **Changed:** the choice `null` now means "no list is pinned", and not "always the newest".
- **Tests:** [docs/lists-for-today.json](docs/lists-for-today.json) has cases that every client should pass.
- **Detection:** a server without `followsToday` in `GET /tasklists` is older than 0.3. Clients can use the same rules there, with the setting only on the device.
- The file format did not change.

## 0.2.0 - 2026-12-17

### Added

- Task lists with due dates, notes and completed tasks. A new list is named after the date when it is made.
- Task lists in other apps, such as Nextcloud Tasks, over CalDAV
- The timetables and lists in the navigation can be sorted. Lists that are named after a date follow that date.

### Changed

- The button to add a timetable now offers timetables and task lists, and the navigation groups them. Each group can be folded.
- Timetables are in the subfolder `Timetable/Timetables` and task lists in `Timetable/Tasks`. Timetables from version 0.1 are moved on their own, without a change to their content.
- The limit of 100 files and 8 MiB is for timetables and task lists together.

### Fixed

- A damaged file was reported with the ID of one of its activities if its own ID was lost. Clients could then take the timetable for deleted.

### For clients

Clients for 0.1.0 keep working with timetables, and do not see task lists.

- **Detect:** the capability `taskListSchemaVersion` (now `1`) means that the server has everything in this section, except for the fix of `problems`, which has no sign of its own. A client must not send task lists to a server without it.
- **New endpoints:** `GET /tasklists`, `GET|PUT|DELETE /tasklists/{id}` and `GET|PUT /tasklists/active`. ETags, conflicts, error codes and `problems` work as for timetables. The new error `invalid_task_list` comes with `400`.
- **New format:** task lists with their own `schemaVersion`. A client must send the field `caldav` of a task back unchanged, and `null` for a new task.
- **Conflicts in lists:** if two devices complete the same task, the first `completedAt` counts. This must not make a second copy of the list.
- **List for widgets:** `activeId` is the list that the user chose, or else the one with the newest `createdAt`. `chosenId` is `null` if the user chose none, and `PUT /tasklists/active` with `{"id": null}` goes back to that.
- **Shared limit:** `fileCount` in `GET /timetables` and `GET /tasklists` counts the files of both kinds, and the capability `maxFiles` is the limit. A client that counts files itself must use them.
- **`fileName`** includes the subfolder, such as `Timetables/Term 1.json`. A client must not use it to identify a timetable.
- **`problems[].id`** is only ever the ID of the file itself, and is missing if that is lost. A client must not take a timetable or list for deleted if a problem without `id` is new since the last list. See "Damaged files" in docs/api.md.
- **Names with a date:** the web interface sorts a list such as "16 de diciembre de 2026" by that day and not by `createdAt`. The server does not send this order, so a client that wants the same one has to read the date from the name.

## 0.1.0 - 2026-12-17

### Added

- Weekly view with activities as colored blocks, which can be dragged to another day or time
- Several timetables, with an active one for widgets
- Dashboard widget with the next activities
- Timetables stored as JSON files in the `Timetable` folder
- API with conflict detection for native clients
- Spanish translation
- Files that are damaged, too large, from a newer version or a copy of another one are reported. They are never changed, and no second file with the same ID is made.
- Clear message if the `Timetable` folder is end-to-end encrypted, belongs to another user or is a file, instead of writing there

### For clients

- **Detect:** the capability `timetable` with `apiVersions` (`v1`), `schemaVersion` (`1`) and `folder`
- **Endpoints:** `GET /timetables`, `GET|PUT|DELETE /timetables/{id}` and `GET|PUT /active`
- **Changes** must name their version with `If-Match`, or `If-None-Match: *` for a new timetable. After `412`, a client must not drop either version without asking.
- **Damaged files:** `problems` in the list has a `reason` and, if it can be read, the `id`. Requests for that `id` fail with `503`. A client must keep its copy then.
- **Folder that can not be used:** `409` with `folder_encrypted`, `folder_shared` or `folder_blocked`. A client must keep its copies and tell the user.
- **Try again later:** `423`, `429` and `503`. With `507`, the storage is full or a limit was reached.
