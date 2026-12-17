// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { dayPosition, fromMinutes, toMinutes } from './time.js'

/**
 * Helpers for timetable documents. They never change their arguments, so a
 * change can be applied again to a newer version after a conflict.
 * The format is described in docs/format.md.
 */

const SCHEMA_VERSION = 1

/** Limits of the server */
/** Timetables and lists of tasks together */
export const MAX_FILES = 100
export const MAX_ACTIVITIES = 100
const MAX_NAME_LENGTH = 100

/**
 * `crypto.randomUUID` only exists on HTTPS pages, but Nextcloud can also run
 * without HTTPS in a home network.
 *
 * @return {string} A random UUID (version 4)
 */
export function uuid() {
	const bytes = crypto.getRandomValues(new Uint8Array(16))
	bytes[6] = (bytes[6] & 0x0f) | 0x40
	bytes[8] = (bytes[8] & 0x3f) | 0x80
	const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('')
	return hex.replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5')
}

/**
 * @param {object} values - Values that differ from the defaults
 * @return {object} A timetable without activities
 */
export function createTimetable(values = {}) {
	return {
		schemaVersion: SCHEMA_VERSION,
		id: uuid(),
		name: '',
		startDate: null,
		endDate: null,
		days: [1, 2, 3, 4, 5],
		firstDay: 1,
		activities: [],
		...values,
	}
}

/**
 * @param {object} values - Values that differ from the defaults
 * @return {object} An activity without sessions
 */
export function createActivity(values = {}) {
	return {
		id: uuid(),
		name: '',
		color: '#0072b1',
		notes: '',
		sessions: [],
		...values,
	}
}

/**
 * @param {object} values - Values that differ from the defaults
 * @return {object} A session
 */
export function createSession(values = {}) {
	return {
		id: uuid(),
		day: 1,
		start: '09:00',
		end: '10:00',
		...values,
	}
}

/**
 * @param {string} name - Name of a timetable
 * @return {string} What two names have in common if people would take them for the same one
 */
export const nameKey = (name) => name.normalize().trim().toLowerCase()

/**
 * @param {string} name - Name of the original
 * @param {string} suffix - What to add, such as `(copy)`
 * @param {string[]} others - Names that are in use
 * @return {string} A name such as `Work (copy)` or `Work (copy) 2` that is not in use
 */
export function freeName(name, suffix, others) {
	const keys = new Set(others.map(nameKey))
	const base = name.endsWith(` ${suffix}`) ? name.slice(0, -suffix.length - 1) : name
	for (let number = 1; ; number++) {
		const end = number === 1 ? ` ${suffix}` : ` ${suffix} ${number}`
		const result = [...base].slice(0, MAX_NAME_LENGTH - [...end].length).join('').trim() + end
		if (!keys.has(nameKey(result))) {
			return result
		}
	}
}

/**
 * @param {object} timetable - The timetable to copy
 * @param {string} name - Name of the copy
 * @return {object} The same timetable with IDs of its own
 */
export function copyTimetable(timetable, name) {
	return {
		...timetable,
		id: uuid(),
		name,
		activities: timetable.activities.map((item) => ({
			...item,
			id: uuid(),
			sessions: item.sessions.map((session) => ({ ...session, id: uuid() })),
		})),
	}
}

/**
 * @param {object} timetable - The timetable
 * @param {object} item - The activity to add, or to replace if the ID exists
 * @return {object} The changed timetable
 */
export function putActivity(timetable, item) {
	const exists = timetable.activities.some(({ id }) => id === item.id)
	return {
		...timetable,
		activities: exists
			? timetable.activities.map((other) => other.id === item.id ? item : other)
			: [...timetable.activities, item],
	}
}

/**
 * @param {object} timetable - The timetable
 * @param {string} id - ID of the activity to remove
 * @return {object} The changed timetable
 */
export function removeActivity(timetable, id) {
	return {
		...timetable,
		activities: timetable.activities.filter((item) => item.id !== id),
	}
}

/**
 * Moves a session. Its length does not change.
 *
 * @param {object} timetable - The timetable
 * @param {string} id - ID of the session
 * @param {{day: number, start: string}} to - Where the session goes
 * @return {object} The changed timetable
 */
export function moveSession(timetable, id, { day, start }) {
	const move = (session) => {
		const length = toMinutes(session.end) - toMinutes(session.start)
		return { ...session, day, start, end: fromMinutes(toMinutes(start) + length) }
	}
	return {
		...timetable,
		activities: timetable.activities.map((item) => item.sessions.some((session) => session.id === id)
			? { ...item, sessions: item.sessions.map((session) => session.id === id ? move(session) : session) }
			: item),
	}
}

/**
 * @param {object} item - The activity
 * @param {number} firstDay - Day that starts the week, from 1 to 7
 * @return {object} The activity with its sessions in the order of the week
 */
export function sortSessions(item, firstDay) {
	const position = ({ day }) => dayPosition(day, firstDay)
	return {
		...item,
		sessions: [...item.sessions].sort((a, b) => position(a) - position(b)
			|| toMinutes(a.start) - toMinutes(b.start)
			|| toMinutes(a.end) - toMinutes(b.end)),
	}
}

/**
 * @param {object} a - Any value
 * @param {object} b - Another one
 * @return {boolean} Whether both have the same content
 */
const isSame = (a, b) => JSON.stringify(a) === JSON.stringify(b)

/**
 * Applies the sessions that the user added, changed or removed, and keeps what
 * another device did to the other ones.
 *
 * @param {object[]} current - The newest sessions
 * @param {object[]} before - What the user started from
 * @param {object[]} after - What the user saved
 * @return {object[]} The merged sessions
 */
function mergeSessions(current, before, after) {
	const find = (sessions, id) => sessions.find((session) => session.id === id)
	const edited = after.filter((session) => !isSame(session, find(before, session.id)))
	const isRemoved = ({ id }) => find(before, id) && !find(after, id)
	return [
		...current.filter((session) => !isRemoved(session)).map((session) => find(edited, session.id) ?? session),
		...edited.filter(({ id }) => !find(current, id)),
	]
}

/**
 * Applies an edit to a version that may have changed since the edit began.
 *
 * @param {object} current - The newest version
 * @param {object} before - What the user started from
 * @param {object} after - What the user saved
 * @return {object} The newest version with only the fields that the user changed
 */
export function applyEdit(current, before, after) {
	const changed = Object.entries(after)
		.filter(([key, value]) => !isSame(value, before[key]))
		.map(([key, value]) => [key, key === 'sessions' ? mergeSessions(current[key], before[key], value) : value])
	return { ...current, ...Object.fromEntries(changed) }
}
