// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { getCanonicalLocale } from '@nextcloud/l10n'
import { localDay } from './tasks.js'

const MONTHS = Array.from({ length: 12 }, (_, month) => month)
const escape = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/** One pattern per language, because building them takes a while */
const patterns = new Map()

/**
 * @param {string} locale - Locale of the user
 * @return {{pattern: RegExp, months: string[]}} Finds a date at the start of a name, as `dateName()` writes it
 */
function datePattern(locale) {
	if (!patterns.has(locale)) {
		const format = new Intl.DateTimeFormat(locale, { dateStyle: 'long' })
		const monthOf = (month) => format.formatToParts(new Date(2026, month, 15)).find(({ type }) => type === 'month').value
		const months = MONTHS.map((month) => monthOf(month).toLowerCase())
		const groups = {
			day: '(?<day>\\d{1,2})',
			month: `(?<month>${months.map(escape).join('|')})`,
			year: '(?<year>\\d{4})',
		}
		const parts = format.formatToParts(new Date(2026, 0, 15)).map(({ type, value }) => groups[type] ?? escape(value.toLowerCase()))
		if (parts.at(-1) === groups.year) {
			// People leave out the year when they type a date.
			const year = parts.splice(-2).join('')
			parts.push(`(?:${year})?`)
		}
		patterns.set(locale, { months, pattern: new RegExp(`^${parts.join('')}(?![\\p{L}\\p{N}])`, 'u') })
	}
	return patterns.get(locale)
}

/**
 * The day that the name of a list stands for.
 *
 * @param {object} list - Summary of a list
 * @param {string} list.name - Its name
 * @param {string} list.createdAt - When it was made
 * @return {?string} The day, such as `2026-12-17`, or null if the name does not start with a date
 */
export function namedDay(list) {
	return dayInName(list)?.day ?? null
}

/**
 * @param {object} list - Summary of a list
 * @param {string} list.name - Its name
 * @param {string} list.createdAt - When it was made
 * @return {?{day: string, isWholeName: boolean}} The day, and whether the name is only the date
 */
function dayInName({ name, createdAt }) {
	const { pattern, months } = datePattern(getCanonicalLocale())
	const text = name.trim().toLowerCase()
	const match = pattern.exec(text)
	const found = match?.groups
	if (!found) {
		return null
	}
	const [month, day] = [months.indexOf(found.month), Number(found.day)]
	const created = new Date(createdAt)
	const year = created.getFullYear()
	const [best] = (found.year ? [Number(found.year)] : [year - 1, year, year + 1])
		.map((candidate) => new Date(candidate, month, day))
		// There is no February 30.
		.filter((date) => date.getMonth() === month)
		.sort((a, b) => Math.abs(a - created) - Math.abs(b - created))
	return best ? { day: localDay(best), isWholeName: match[0].length === text.length } : null
}

/**
 * The list for a day, the same one that widgets would show on that day: the one whose name is only
 * the date goes first, and then the oldest one.
 *
 * @param {object[]} lists - Summaries of the lists
 * @param {string} day - The day, such as `2026-12-17`
 * @return {?object} The summary of the list, or null if there is none
 */
export function listForDay(lists, day) {
	const candidates = lists
		.map((list) => ({ list, found: dayInName(list) }))
		.filter(({ found }) => found?.day === day)
	candidates.sort((a, b) => Number(b.found.isWholeName) - Number(a.found.isWholeName)
		|| a.list.createdAt.localeCompare(b.list.createdAt)
		|| a.list.id.localeCompare(b.list.id))
	return candidates[0]?.list ?? null
}

// Each of these tells which one of two summaries goes first.

// The server sorts by other rules than the browser, and equal names need an order too.
const byName = (a, b) => a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' }) || a.id.localeCompare(b.id)

const byChange = (a, b) => b.modifiedAt - a.modifiedAt || byName(a, b)

/**
 * A list for yesterday belongs below the one for today, even if it was made later.
 *
 * @param {object} a - Summary of a list
 * @param {object} b - Another one
 * @return {number} Which one goes first
 */
function byDay(a, b) {
	const day = (list) => namedDay(list) ?? localDay(new Date(list.createdAt))
	return day(b).localeCompare(day(a)) || b.createdAt.localeCompare(a.createdAt) || byName(a, b)
}

// Dates are not words: the alphabet would put April before January. The newest one goes first, and then the other names.
const byNameOrDay = (a, b) => (namedDay(b) ?? '').localeCompare(namedDay(a) ?? '') || byName(a, b)

/** The orders that the user can choose. The first one is the default. */
export const TIMETABLE_ORDERS = { name: byName, modified: byChange }
export const LIST_ORDERS = { date: byDay, name: byNameOrDay, modified: byChange }
