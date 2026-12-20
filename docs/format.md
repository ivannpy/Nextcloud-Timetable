<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

# File format

Each timetable and each task list is one UTF-8 JSON file. The API sends and
receives the same objects.

```
.Timetable/
├── Timetables/    one file per timetable
└── Tasks/         one file per task list
```

The dot hides the folder in the Files app. Up to version 0.5.0 it was `Timetable`,
and the server renames it the first time it uses it.

The folder decides what a file is. Version 0.1 kept timetables directly in
the folder itself. They are still read there, and the server moves them to `Timetables`
when a client asks for the list or changes something. Files with problems stay
where they are.

## Timetables

```json
{
    "schemaVersion": 1,
    "id": "3f2a9c1e-0b1d-4c5e-8f00-112233445566",
    "name": "Semestre 2027-1",
    "startDate": "2026-08-10",
    "endDate": null,
    "days": [1, 2, 3, 4, 5],
    "firstDay": 1,
    "activities": [
        {
            "id": "…",
            "name": "Cálculo",
            "color": "#0072b1",
            "notes": "",
            "sessions": [
                { "id": "…", "day": 1, "start": "10:00", "end": "12:00" }
            ]
        }
    ]
}
```

| Field | Meaning |
| --- | --- |
| `schemaVersion` | Always `1`. A higher number means that the file is from a newer app: do not write it. |
| `id` | UUID. The identity of the timetable, activity or session. The server returns it in lower case. IDs of activities and sessions are unique within the file. |
| `name` | 1 to 100 characters. |
| `startDate`, `endDate` | First and last day with activities as `YYYY-MM-DD`, or `null` for no limit. Widgets show nothing outside of them. |
| `days` | Days to show: 1 is Monday and 7 is Sunday. Also show a day that is not listed if it has a session. |
| `firstDay` | Day that starts the week: 1 (Monday) or 7 (Sunday). Monday if it is missing. |
| `color` | `#rrggbb`. Clients choose black or white text by contrast. |
| `notes` | Up to 2000 characters, may have line breaks. |
| `sessions[].start`, `end` | `HH:MM` from `00:00` to `23:59`. `end` is after `start`. |

A timetable has up to 100 activities, and an activity has up to 50 sessions.

**Times have no time zone.** An activity at 10:00 is at 10:00 on the clock of the
device, also when daylight saving time begins or the user travels.

**Sessions have no order.** Sort them by day, from `firstDay`, and time to show them.

**Sessions may overlap,** and an activity may have no sessions. Show both.

## Task lists

```json
{
    "schemaVersion": 1,
    "id": "7b1e4d52-93c0-4f0a-a1de-665544332211",
    "name": "17 de diciembre de 2026",
    "createdAt": "2026-12-17T19:38:08Z",
    "tasks": [
        {
            "id": "…",
            "title": "Comprar cuaderno",
            "notes": "",
            "due": "2026-12-18",
            "completedAt": null,
            "caldav": null,
            "caldavOrder": 1048576
        }
    ]
}
```

| Field | Meaning |
| --- | --- |
| `schemaVersion` | Always `1`, as for timetables. |
| `id` | UUID. The identity of the list or task. IDs of tasks are unique within the file. |
| `name` | 1 to 100 characters. Clients name a new list after the local date, in the language of the user, and add a number if the name is taken. |
| `createdAt` | When the list was made, in UTC as `YYYY-MM-DDThh:mm:ssZ`. Newer lists go first. |
| `title` | 1 to 250 characters. |
| `notes` | Up to 2000 characters, may have line breaks. |
| `due` | Last day to do it as `YYYY-MM-DD`, without time zone, or `null`. |
| `completedAt` | When it was done, in UTC as above, or `null` if it is open. |
| `caldav` | What another app stored with the task and this format has no field for, or `null`. Send it back unchanged, and `null` for new tasks. |
| `caldavOrder` | Only for the server: the number by which task apps sort (`X-APPLE-SORT-ORDER`). Clients can ignore it and leave it out. |

A list has up to 500 tasks.

### Names with a date

Clients show the [list for today](api.md#the-list-for-today) in widgets, so all of
them have to find the same day in a name. This does not depend on the language of
the device. Replace every run of white space with one space, remove it at both
ends, and ignore upper and lower case. The name has to begin with one of these:

| Date | Examples |
| --- | --- |
| `<day> de <month>[ de\|del <year>]` with a Spanish month | `17 de diciembre de 2026`, `17 de diciembre` |
| `<month> <day>[[,] <year>]` with an English month | `December 17, 2026`, `December 17` |
| `<day> <month>[[,] <year>]` with an English month | `17 December 2026` |
| `<year>-<month>-<day>` with 4, 2 and 2 digits | `2026-12-17` |

- The day has one or two digits, and the year has four. Months are written in full. `setiembre` is also September.
- What follows must not be a letter or a digit. `17 de diciembre (2)` and `17 de diciembre, compras` are for that day, and `Compras del 17 de diciembre` is not.
- Without a year, it is the one that puts the day closest to the UTC day of `createdAt`: that year, the one before or the one after.
- A day that does not exist, such as February 30, is no date.

Dates in other languages are not found yet, and such lists count as lists with
another name.

**Tasks have an order,** which is the one of the array and nothing else. Users can
change it, and [api.md](api.md#moving-tasks) says how to do that without losing the
change of another device. New tasks go to the end. Show the open tasks first, in
this order. Completed tasks keep their place in the array, so that they are back
there when they are opened again, but are shown by `completedAt`, the last one first.

## Both

A file has up to 256 KiB, and both folders together have up to 100 files with
8 MiB in total.

**The name of the file has no meaning.** The app names new files after the
timetable or list, and users may rename them. If two files have the same `id`, the older
one counts. Files that are not valid are reported and never changed. Hidden
files, whose names start with a dot, are ignored.

**Unknown fields are dropped** when the server saves a file. A new field
therefore needs a new `schemaVersion`, or a capability that says that the server
keeps it, as with `archived`.

**Archived:** timetables and lists may have `"archived": true` at the top level.
Clients then show them apart, in a group "Archived", on all devices. Nothing else
changes: an archived one can still be shown in widgets, and the rule of the list
for today does not skip it. The server keeps only `true`, and leaves the field out
for `false`. Servers without the capability `archive` drop it, so clients keep the
choice on the device for them.
