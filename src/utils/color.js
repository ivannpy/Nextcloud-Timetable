// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { translate as t } from '@nextcloud/l10n'

/**
 * @return {{color: string, name: string}[]} Colors that are easy to tell apart
 */
export function palette() {
	return [
		{ color: '#c62828', name: t('timetable', 'Red') },
		{ color: '#c43e00', name: t('timetable', 'Orange') },
		{ color: '#f9a825', name: t('timetable', 'Yellow') },
		{ color: '#2e7d32', name: t('timetable', 'Green') },
		{ color: '#007680', name: t('timetable', 'Teal') },
		{ color: '#0072b1', name: t('timetable', 'Blue') },
		{ color: '#283593', name: t('timetable', 'Indigo') },
		{ color: '#6a1b9a', name: t('timetable', 'Purple') },
		{ color: '#ad1457', name: t('timetable', 'Pink') },
		{ color: '#5d4037', name: t('timetable', 'Brown') },
		{ color: '#546e7a', name: t('timetable', 'Gray') },
	]
}

/**
 * @param {{color: string}[]} activities - Activities that have a color already
 * @return {string} The first color of the palette that is used the least
 */
export function nextColor(activities) {
	const uses = (color) => activities.filter((item) => item.color === color).length
	return palette()
		.map(({ color }) => color)
		.reduce((best, color) => uses(color) < uses(best) ? color : best)
}

/**
 * Picks black or white text by the contrast formula of WCAG 2.
 *
 * @param {string} background - Color such as `#1a2b3c`
 * @return {'#000000'|'#ffffff'} The color with more contrast
 */
export function textColor(background) {
	const [red, green, blue] = [1, 3, 5]
		.map((start) => parseInt(background.slice(start, start + 2), 16) / 255)
		.map((value) => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
	const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue
	return 1.05 / (luminance + 0.05) >= (luminance + 0.05) / 0.05 ? '#ffffff' : '#000000'
}
