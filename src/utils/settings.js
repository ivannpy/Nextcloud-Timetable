// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Reads how the user left the page on this browser.
 *
 * @param {string} key - What was stored
 * @param {unknown} fallback - The value if there is none
 * @return {unknown} The value
 */
export function readSetting(key, fallback) {
	try {
		return JSON.parse(window.localStorage.getItem(`timetable-${key}`)) ?? fallback
	} catch {
		return fallback
	}
}

/**
 * @param {string} key - What to store
 * @param {unknown} value - The value
 */
export function writeSetting(key, value) {
	try {
		window.localStorage.setItem(`timetable-${key}`, JSON.stringify(value))
	} catch {
		// Some browsers do not store anything. The page still works until it closes.
	}
}
