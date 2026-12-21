// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Three-way merges of timetables and lists of tasks, like the ones of the Apple
 * clients (Sources/TimetableCore/Merge.swift). Undo uses them to take back a
 * change without losing what happened after it. They never change their arguments.
 */

const isSame = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
const find = (items, id) => items.find((item) => item.id === id)

/**
 * @param {unknown} base - The common version
 * @param {unknown} local - The version that wins if both changed it
 * @param {unknown} remote - The other version
 * @return {unknown} The merged value
 */
const value = (base, local, remote) => isSame(local, base) || isSame(local, remote) ? remote : local

/**
 * Matches items by ID. What one side deleted and the other one did not change is gone.
 *
 * @param {object[]} base - The common version
 * @param {object[]} local - The version that wins
 * @param {object[]} remote - The other version, whose order stays
 * @param {(base: object, local: object, remote: object) => object} combine - Merges one item
 * @return {object[]} The merged items
 */
function list(base, local, remote, combine) {
	const result = []
	for (const item of remote) {
		const [old, mine] = [find(base, item.id), find(local, item.id)]
		if (old && mine) {
			result.push(combine(old, mine, item))
		} else if (old) {
			if (!isSame(item, old)) {
				result.push(item)
			}
		} else if (mine) {
			result.push(combine(item, mine, item))
		} else {
			result.push(item)
		}
	}
	for (const item of local) {
		if (!find(remote, item.id) && !isSame(find(base, item.id), item)) {
			result.push(item)
		}
	}
	return result
}

/**
 * @param {object} result - The merged document
 * @param {boolean} archived - Whether it is archived
 * @return {object} The document with the field only if it is archived
 */
function withArchived(result, archived) {
	const changed = { ...result, archived: true }
	if (!archived) {
		delete changed.archived
	}
	return changed
}

/**
 * Applies the changes between `base` and `local` to `remote`.
 *
 * @param {object} local - The version with the changes to apply
 * @param {object} remote - The newest version
 * @param {object} base - What `local` started from
 * @return {object} The merged timetable
 */
export function mergeTimetable(local, remote, base) {
	const dates = value(
		{ start: base.startDate, end: base.endDate },
		{ start: local.startDate, end: local.endDate },
		{ start: remote.startDate, end: remote.endDate },
	)
	const result = {
		...remote,
		name: value(base.name, local.name, remote.name),
		startDate: dates.start,
		endDate: dates.end,
		days: value(base.days, local.days, remote.days),
		firstDay: value(base.firstDay, local.firstDay, remote.firstDay),
		activities: list(base.activities, local.activities, remote.activities, (old, mine, theirs) => ({
			...theirs,
			name: value(old.name, mine.name, theirs.name),
			color: value(old.color, mine.color, theirs.color),
			notes: value(old.notes, mine.notes, theirs.notes),
			// Day and times belong together: mixing them could make an end before the start.
			sessions: list(old.sessions, mine.sessions, theirs.sessions, value),
		})),
	}
	return withArchived(result, value(base.archived === true, local.archived === true, remote.archived === true))
}

/**
 * Applies the changes between `base` and `local` to `remote`.
 *
 * @param {object} local - The version with the changes to apply
 * @param {object} remote - The newest version
 * @param {object} base - What `local` started from
 * @return {object} The merged list
 */
export function mergeTaskList(local, remote, base) {
	const tasks = list(base.tasks, local.tasks, remote.tasks, (old, mine, theirs) => {
		const result = {
			...theirs,
			title: value(old.title, mine.title, theirs.title),
			notes: value(old.notes, mine.notes, theirs.notes),
			due: value(old.due, mine.due, theirs.due),
		}
		if (mine.completedAt !== old.completedAt) {
			// If both devices completed it, the first one counts.
			const both = [mine.completedAt, theirs.completedAt].filter((time) => time !== null)
			result.completedAt = both.length === 2 && theirs.completedAt !== old.completedAt ? both.sort()[0] : mine.completedAt
		}
		return result
	})
	// Tasks that only `local` has go back next to the ones that were around them, for example after a
	// deletion was undone. New ones at the end stay at the end.
	const known = new Set([...remote.tasks, ...base.tasks].map(({ id }) => id))
	local.tasks.forEach((task, index) => {
		if (known.has(task.id)) {
			return
		}
		const has = (item) => tasks.some(({ id }) => id === item.id)
		const below = local.tasks.slice(index + 1).find((item) => known.has(item.id) && has(item))
		const from = tasks.findIndex(({ id }) => id === task.id)
		if (!below || from === -1) {
			return
		}
		const [moved] = tasks.splice(from, 1)
		const above = local.tasks.slice(0, index).findLast(has)
		const place = above
			? tasks.findIndex(({ id }) => id === above.id) + 1
			: tasks.findIndex(({ id }) => id === below.id)
		tasks.splice(place, 0, moved)
	})
	const result = {
		...remote,
		name: value(base.name, local.name, remote.name),
		tasks,
	}
	return withArchived(result, value(base.archived === true, local.archived === true, remote.archived === true))
}
