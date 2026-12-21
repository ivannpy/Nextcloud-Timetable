// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { getCanonicalLocale } from '@nextcloud/l10n'
import { nameKey, uuid } from './document.js'

/**
 * Helpers for lists of tasks. Like the ones for timetables, they never change
 * their arguments. The format is described in docs/format.md.
 */

const SCHEMA_VERSION = 1

/** Limits of the server */
export const MAX_TASKS = 500
export const MAX_TITLE_LENGTH = 250

/**
 * @param {Date} date - A point in time
 * @return {string} The time as the server stores it
 */
export const timestamp = (date = new Date()) => date.toISOString().replace(/\.\d+Z$/, 'Z')

/**
 * @param {object} values - Values that differ from the defaults
 * @return {object} A list without tasks
 */
export function createTaskList(values = {}) {
	return {
		schemaVersion: SCHEMA_VERSION,
		id: uuid(),
		name: '',
		createdAt: timestamp(),
		tasks: [],
		...values,
	}
}

/**
 * @param {object} values - Values that differ from the defaults
 * @return {object} A task
 */
export function createTask(values = {}) {
	return {
		id: uuid(),
		title: '',
		notes: '',
		due: null,
		completedAt: null,
		// What other apps save with CalDAV. Always send it back unchanged.
		caldav: null,
		...values,
	}
}

/**
 * @param {Date} date - The day
 * @param {string[]} others - Names that are in use
 * @return {string} The date in the language of the user, with a number if there is such a list already
 */
export function dateName(date, others) {
	const name = new Intl.DateTimeFormat(getCanonicalLocale(), { dateStyle: 'long' }).format(date)
	const keys = new Set(others.map(nameKey))
	for (let number = 1; ; number++) {
		const result = number === 1 ? name : `${name} (${number})`
		if (!keys.has(nameKey(result))) {
			return result
		}
	}
}

/**
 * @param {Date} date - A point in time
 * @return {string} The day on the clock of the user, such as `2026-12-17`
 */
export function localDay(date = new Date()) {
	const pad = (number) => String(number).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * @param {string} day - A day such as `2026-12-17`
 * @param {Date} now - The current time
 * @return {string} The day as the user expects to read it, with the year only if it is another one
 */
export function formatDay(day, now = new Date()) {
	const isThisYear = day.startsWith(`${now.getFullYear()}-`)
	return new Intl.DateTimeFormat(getCanonicalLocale(), {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
		year: isThisYear ? undefined : 'numeric',
		timeZone: 'UTC',
	}).format(new Date(`${day}T00:00:00Z`))
}

/**
 * @param {object} list - The list
 * @param {object} task - The task to replace, or to add at the top if the ID does not exist. The newest task is the one to see, also in a long list.
 * @return {object} The changed list
 */
export function putTask(list, task) {
	const exists = list.tasks.some(({ id }) => id === task.id)
	return {
		...list,
		tasks: exists
			? list.tasks.map((other) => other.id === task.id ? task : other)
			: [task, ...list.tasks],
	}
}

/** How long a task can be put off, as in the Apple clients */
export const DELAYS = ['day', 'threeDays', 'week', 'month']

/**
 * @param {string} day - A day such as `2026-12-17`
 * @return {Date} Noon of that day on the clock of the user
 */
export function noonOf(day) {
	const [year, month, date] = day.split('-').map(Number)
	return new Date(year, month - 1, date, 12)
}

/**
 * The day to which a task of a list named after `day` goes. An older list counts as the one for
 * yesterday, because nobody puts off a task to a day that is over.
 *
 * @param {string} day - The day of the list, such as `2026-12-17`
 * @param {string} delay - One of `DELAYS`
 * @param {Date} now - The current time
 * @return {string} The new day
 */
export function dayAfter(day, delay, now = new Date()) {
	const yesterday = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1, 12)
	const start = noonOf(day) > yesterday ? noonOf(day) : yesterday
	const [year, month, date] = [start.getFullYear(), start.getMonth(), start.getDate()]
	if (delay === 'month') {
		// January 31 goes to the last day of February, not to March.
		const last = new Date(year, month + 2, 0, 12).getDate()
		return localDay(new Date(year, month + 1, Math.min(date, last), 12))
	}
	return localDay(new Date(year, month, date + { day: 1, threeDays: 3, week: 7 }[delay], 12))
}

/**
 * Moves open tasks to the top of another list. What was due on the day of the old list is due on
 * the new one. A later date is a real one, and stays.
 *
 * @param {object} source - The list of the tasks
 * @param {object} target - The list where they go
 * @param {string[]} ids - IDs of the tasks
 * @param {{from: string, to: string}} days - The days of both lists
 * @return {{source: object, target: object}} Both lists, changed
 */
export function postponeTasks(source, target, ids, { from, to }) {
	const tasks = source.tasks
		.filter(({ id, completedAt }) => ids.includes(id) && completedAt === null)
		.map((task) => task.due !== null && task.due <= from ? { ...task, due: to } : task)
	const moved = tasks.map(({ id }) => id)
	return {
		source: removeTasks(source, moved),
		target: tasks.toReversed().reduce(putFirst, target),
	}
}

/**
 * @param {object} list - The list
 * @param {object} task - The task to put at the top, also if the list has it already
 * @return {object} The changed list
 */
export function putFirst(list, task) {
	return { ...list, tasks: [task, ...list.tasks.filter(({ id }) => id !== task.id)] }
}

/**
 * @param {object} list - The list
 * @param {string[]} ids - IDs of the tasks to remove
 * @return {object} The changed list
 */
export function removeTasks(list, ids) {
	return { ...list, tasks: list.tasks.filter(({ id }) => !ids.includes(id)) }
}

/**
 * Moves a task next to another one. Other devices may have changed the list in the meantime, so the
 * place is not a number. The rules are in docs/api.md.
 *
 * @param {object} list - The list
 * @param {string} id - ID of the task to move
 * @param {{after: ?string, before: ?string}} place - IDs of the tasks that the user sees above and below the new place, or null if there is none
 * @return {object} The changed list
 */
export function moveTask(list, id, { after, before }) {
	const task = list.tasks.find((other) => other.id === id)
	const tasks = list.tasks.filter((other) => other !== task)
	const position = (wanted) => tasks.findIndex((other) => other.id === wanted)
	let index = after === null ? 0 : position(after) + 1
	if (after !== null && index === 0) {
		index = position(before)
	}
	return task && index >= 0 ? { ...list, tasks: tasks.toSpliced(index, 0, task) } : list
}

/**
 * Brings tasks back to where they were.
 *
 * @param {object} list - The list
 * @param {object} old - The list before the tasks were removed
 * @param {string[]} ids - IDs of the tasks
 * @return {object} The changed list
 */
export function restoreTasks(list, old, ids) {
	return old.tasks.reduce((result, task, index) => ids.includes(task.id)
		? moveTask(putTask(result, task), task.id, {
				after: old.tasks[index - 1]?.id ?? null,
				before: old.tasks[index + 1]?.id ?? null,
			})
		: result, list)
}

/**
 * Marks a task as done or not. If another device did the same already, its time stays.
 *
 * @param {object} list - The list
 * @param {string} id - ID of the task
 * @param {?string} completedAt - When it was done, or null if it is not
 * @return {object} The changed list
 */
export function completeTask(list, id, completedAt) {
	return {
		...list,
		tasks: list.tasks.map((task) => task.id === id
			? { ...task, completedAt: completedAt && (task.completedAt ?? completedAt) }
			: task),
	}
}

/**
 * @param {object} list - A list
 * @param {string} taskId - ID of one of its tasks
 * @return {{after: ?string, before: ?string}} Where the task is
 */
export function placeOf(list, taskId) {
	const index = list.tasks.findIndex(({ id }) => id === taskId)
	return { after: list.tasks[index - 1]?.id ?? null, before: list.tasks[index + 1]?.id ?? null }
}

/**
 * @param {object} list - The list
 * @param {{id: string, place: {after: ?string, before: ?string}}[]} moves - Moves of tasks, in this order
 * @return {object} The changed list
 */
export function applyMoves(list, moves) {
	return moves.reduce((result, { id, place }) => moveTask(result, id, place), list)
}

/**
 * @param {object} list - The list before the moves
 * @param {{id: string, place: object}[]} moves - Moves of tasks, in this order
 * @return {{id: string, place: object}[]} The moves that undo them, in the opposite order
 */
export function movesBack(list, moves) {
	const back = []
	moves.reduce((result, { id, place }) => {
		back.unshift({ id, place: placeOf(result, id) })
		return moveTask(result, id, place)
	}, list)
	return back
}
