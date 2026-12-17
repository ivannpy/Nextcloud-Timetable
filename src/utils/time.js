// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { getCanonicalLocale, getFirstDay } from '@nextcloud/l10n'

export const MINUTES_PER_DAY = 24 * 60

/**
 * Days are numbered as in ISO 8601, from 1 (Monday) to 7 (Sunday).
 */
export const ALL_DAYS = [1, 2, 3, 4, 5, 6, 7]

/**
 * @param {string} time - Time such as `09:30`
 * @return {number} Minutes since midnight
 */
export function toMinutes(time) {
	const [hours, minutes] = time.split(':').map(Number)
	return hours * 60 + minutes
}

/**
 * @param {number} minutes - Minutes since midnight
 * @return {string} Time such as `09:30`, at most `23:59`
 */
export function fromMinutes(minutes) {
	const clamped = Math.min(Math.max(Math.round(minutes), 0), MINUTES_PER_DAY - 1)
	const pad = (number) => String(number).padStart(2, '0')
	return `${pad(Math.floor(clamped / 60))}:${pad(clamped % 60)}`
}

/**
 * @param {Date} date - A point in time
 * @return {number} The day of the week, from 1 (Monday) to 7 (Sunday)
 */
export function isoDay(date) {
	return date.getDay() || 7
}

/**
 * @return {1|7} The day that starts the week where the user lives, if it is Monday or Sunday
 */
export function defaultFirstDay() {
	return getFirstDay() === 0 ? 7 : 1
}

/**
 * @param {number} day - Day of the week, from 1 to 7
 * @param {number} firstDay - Day that starts the week, from 1 to 7
 * @return {number} Place of the day in the week, from 0 to 6
 */
export function dayPosition(day, firstDay) {
	return (day - firstDay + 7) % 7
}

/**
 * @param {number[]} days - Days to sort
 * @param {number} firstDay - Day that starts the week, from 1 to 7
 * @return {number[]} The days in the order of the week
 */
export function sortDays(days, firstDay) {
	return [...days].sort((a, b) => dayPosition(a, firstDay) - dayPosition(b, firstDay))
}

/**
 * @param {number} day - Day of the week, from 1 to 7
 * @param {'long'|'short'|'narrow'} length - How much to abbreviate
 * @return {string} Name of the day in the language of the user
 */
export function dayName(day, length = 'long') {
	// 1 January 2024 was a Monday.
	const date = new Date(Date.UTC(2024, 0, day))
	return new Intl.DateTimeFormat(getCanonicalLocale(), { weekday: length, timeZone: 'UTC' }).format(date)
}

/**
 * @param {string} time - Time such as `09:30`
 * @return {string} The time as the user expects to read it
 */
export function formatTime(time) {
	const date = new Date(Date.UTC(2024, 0, 1, 0, toMinutes(time)))
	return new Intl.DateTimeFormat(getCanonicalLocale(), {
		hour: 'numeric',
		minute: '2-digit',
		timeZone: 'UTC',
	}).format(date)
}
