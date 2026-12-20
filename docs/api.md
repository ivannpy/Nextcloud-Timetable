<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# API for clients

[openapi.json](../openapi.json) has every endpoint and type, and can generate a
client. This page explains how to use them. The [changelog](../CHANGELOG.md) says
what is new for clients in each version.

## Connecting

1. Log in with [Login Flow v2](https://docs.nextcloud.com/server/latest/developer_manual/client_apis/LoginFlow/index.html#login-flow-v2).
   It returns an app password, which belongs in the keychain. The user can
   revoke it, so expect `401` at any time.
2. Ask `GET /ocs/v2.php/cloud/capabilities`. If the app is installed, there is a
   `timetable` entry with `apiVersions`, `schemaVersion`, `folder` and `maxFiles`.
   `folder` is `.Timetable` since the version after 0.5.0, and was `Timetable` before.
   `archive` is `true` if the server keeps `archived` in documents, see
   [the format](format.md#both).
   A server with task lists also has `taskListSchemaVersion` there.

All requests use HTTP Basic authentication and the headers
`OCS-APIRequest: true` and `Accept: application/json`. The base URL is
`<server>/ocs/v2.php/apps/timetable/api/v1`. The answer is in `ocs.data`.

| Request | Purpose |
| --- | --- |
| `GET /timetables` | All timetables without their activities, the `activeId`, and files with problems |
| `GET /timetables/{id}` | One timetable |
| `PUT /timetables/{id}` | Create or replace a timetable. Body: `{"timetable": {…}}` in the [file format](format.md) |
| `DELETE /timetables/{id}` | Delete a timetable. It goes to the trash bin, if the server has one |
| `GET /active` | The timetable that widgets show |
| `PUT /active` | Choose it. Body: `{"id": "…"}` |
| `GET /tasklists` | All task lists without their tasks, but with `taskCount` and `openCount` |
| `GET /tasklists/{id}` | One task list |
| `PUT /tasklists/{id}` | Create or replace a list. Body: `{"taskList": {…}}` in the [file format](format.md) |
| `DELETE /tasklists/{id}` | Delete a list |
| `GET /tasklists/active` | The list that widgets show, see [below](#the-list-for-today) |
| `PUT /tasklists/active` | Choose it. Body: `{"id": "…"}`, or `{"id": null}` for none |
| `PUT /tasklists/settings` | Settings of the lists. Body: `{"followsToday": true}` for whether widgets switch to the list for today, `{"caldav": true}` for [CalDAV](#other-apps), or both. What is left out stays as it is. The answer has both |

Timetables and task lists work the same way. What this page says about
timetables is also true for lists.

## Syncing

Each version of a timetable has an `etag`. It depends only on the content of the
file. It is not the ETag that WebDAV returns for the same file.

- **Look for changes:** get the list and fetch the timetables whose `etag` is new.
- **Create:** choose a UUID and send `If-None-Match: *`. This also works for
  timetables that were made offline. After a lost answer, send it again: `412`
  means that the first attempt worked.
- **Change or delete:** send `If-Match: "<etag>"` with the version that the change
  is based on.
- **Conflict:** `412` means that the timetable changed in the meantime. Fetch it,
  apply the change of the user again and repeat. Never drop either version
  without asking.

Two devices often change different tasks of one list. Keep the change of the user
as an operation, such as "complete task X", and apply it to the new version after
a conflict. Then nobody has to be asked. If both completed the same task, the
first `completedAt` counts.

### Moving tasks

The order of the tasks is the one of the array, so a move is a normal `PUT` of the
list. There is no number to sort by. To not undo what another device did, keep a
move as an operation with three IDs:

- `move`: the task.
- `after`: the open task that the user sees above the new place, or `null` at the top.
- `before`: the open task that they see below it, or `null` at the bottom.

Apply it to the version that you have, and again to the newer one after a `412`:

1. If the list does not have the task any more, there is nothing to do.
2. Take the task out of the array. If `after` is `null`, put it first.
3. Otherwise, put it directly after `after`. If that task is gone, put it directly
   before `before`.
4. If both are gone, leave the task where it is.

Completed tasks stay in the array and can be neighbors there, but never `after` or
`before` when the user makes the move. If another device completes one of the two
later, it still counts.

So two devices can move different tasks of a list, and both moves stay. If both
move the same task, the one that is sent last wins. Send the moves in the order in
which the user made them. Never ask the user about the order, and never make a copy
of the list because of it. [move-tasks.json](move-tasks.json) has cases that every
client should pass.

If a deletion is undone, the task goes back to its place by the same rules.

### Damaged files

Files can be damaged, for example by a crash or by an editor. The server never
changes or deletes such a file and never saves a second one with its ID. The
list has it in `problems`, with a `reason` and, if it can still be read, its `id`.
Requests for that `id` fail with `503`, whatever they do. This is the same for
timetables and task lists, but each list has only the problems of its own kind.

So a missing timetable is not always a deleted one. It was deleted only if it is
not in a list that has

- no `unreadable`, `too_many_files` or `locked` problem,
- no problem with the `id` of the timetable, and
- no problem without `id` that is new since the last list, or that was new when
  the timetable disappeared. Not even the ID is left in such a file, so it may be
  this timetable. `duplicate_id` does not count: it is an extra copy.

`locked` means that the file could not be read because it is locked, for example
while another request writes it. It has no `id`. While there is one, requests for a
timetable that is not in the list, and new timetables, get `423` with the error
`locked`: try again later.

Keep the local copy in all other cases, and after any other error. After a `404`
for a single timetable, get the list and decide with these rules. When the file is
repaired, or restored from its versions, the timetable is in the list again.

### A server that lost its data

`folderId` in the lists of timetables and task lists says which folder the server
uses. It is another one, or `null` if there is none, after the server lost its data
or somebody deleted the folder. Then what is missing was not deleted one by one:

- Get the list before you send changes, and compare `folderId` with the last one.
- If it changed, keep the local copies of everything that is missing, and ask the user
  whether to upload or to delete them. Do not upload only some of them.
- Another device may have uploaded an older version already. So keep what only this
  device has when you merge the two, also if it was on the old server.

The server sends it since the version after 0.5.0. Without it, a list in which nothing
of before is left is a sign of the same.

Several timetables can have the same name, because two devices can make them at
the same time. Tell them apart by `id`.

| Status | Meaning |
| --- | --- |
| `400` | The timetable or list is not valid. `field` says where. |
| `403` | The folder can not be read or changed, or the app password has no access to the files (`not_permitted`). Keep your copies. |
| `409` | `.Timetable` is a file (`folder_blocked`), a folder of another user (`folder_shared`) or an end-to-end encrypted folder (`folder_encrypted`) |
| `423` | Another device is saving, or a file is locked (see `locked` above). Try again after a moment. An editor that has the file open, such as Text, does not cause it: the server saves through its lock. |
| `428` | Neither `If-Match` nor `If-None-Match: *` was sent |
| `429` | More than 120 changes in a minute |
| `503` | The storage, or a file in it, can not be read right now |
| `507` | The storage is full, or a limit of the format was reached |

## Widgets

A widget needs only `GET /active`. Send `If-None-Match: "<etag>"` with
the last `etag` from the body, in quotes, and the answer is an empty `304` if
nothing changed.

Store the timetable on the device and calculate the next activities there: the
schedule repeats every week, so a widget keeps working offline and can plan its
entries in advance. Respect `startDate` and `endDate`.

A widget for tasks needs only `GET /tasklists/active?today=YYYY-MM-DD`, which
answers `304` in the same way.

### The list for today

Lists are often for one day and have its date as their name. Widgets show the one
for today, even if another list is newer. `GET /tasklists` has what a client needs
to find it without a connection: `chosenId`, the list that the user pinned or
`null`, and `followsToday`, a setting of the user that is `true` at first. Servers
before version 0.3 do not send `followsToday`: use `true` on the device.

1. Take the pinned list. If there is none, or it was deleted, take the newest one
   by `createdAt`, and the smaller `id` if two are equal.
2. If `followsToday` is off, show it.
3. If it is the pinned one, and it is named after today or not after any day, show it.
4. Otherwise, show the list that is named after today. If there are several, the
   order is: names with nothing but the date, then the older `createdAt`, then the
   smaller `id`.
5. If there is no list for today, show the one from step 1.

So a pinned "Pendientes de la semana" stays, and a pinned list for yesterday is
replaced as soon as there is one for today. `chosenId` does not change by that.
If the file of the pinned list is damaged, `activeId` is `null` and
`GET /tasklists/active` fails with `503`: keep showing the local copy.

[format.md](format.md#names-with-a-date) says which names stand for a day.
[lists-for-today.json](lists-for-today.json) has cases for names and for these
rules. The server runs them as tests, and clients should too.

**Today is the day on the clock of the device.** Send it as `today` with
`GET /tasklists` and `GET /tasklists/active`. Without it, the server uses the time
zone of the user, which can be another one. Plan an entry of the widget for
midnight, because the list for tomorrow may exist already, and decide again after
every change of a name, list, choice or setting.

`activeId` is the answer of the server to the same rules. Calculate it on the
device instead of storing it. Changes to the choice and the setting that were made
offline are sent later, and the last one wins.

## Other apps

Task apps do not need this API. If the user turns it on, every list is also a
calendar for tasks (`VTODO`) in the CalDAV server of Nextcloud, at
`<server>/remote.php/dav/calendars/<user>/app-generated--timetable--<list id>/`.
Apps that find calendars on their own need only the address of the server.

It is off by default, because the Calendar app of Nextcloud shows every calendar,
also these. `caldav` in the list of task lists says whether it is on, and
`PUT /tasklists/settings` changes it. When it is off, the calendars are not there at
all, so task apps drop their copies. The files stay as they are.

They can add, change, complete and delete tasks, and rename and delete lists.
Fields that the file format does not have, such as a priority or a reminder, are
kept in `caldav`.

The order of the tasks is also the one of other apps. Nextcloud Tasks and others
sort by the number in `X-APPLE-SORT-ORDER`. The server writes these numbers after
the order of the array and keeps them in `caldavOrder`, so that a move gives a new
number, and a new ETag, to as few tasks as possible. If another app changes the
number of a task, the server moves it in the array: before the first one with the
same or a higher number. In Nextcloud Tasks, the order is only visible if the list
is sorted manually there.

Not supported:

- **Making lists:** a new list in another app becomes a normal Nextcloud calendar,
  which Timetable does not show.
- **Events and sharing:** the calendars only accept tasks of their user.
- **Timetables:** they are not in CalDAV.

If the file of a list is damaged, requests for its calendar fail with `503`, so
that other apps do not take it for deleted. It is missing in the list of all
calendars, though, and apps that only look there may hide it until the file is
repaired.
