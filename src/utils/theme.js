// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { translate as t } from '@nextcloud/l10n'
import { ref } from 'vue'
import themes from '../themes.json'
import { readSetting, writeSetting } from './settings.js'

/** The colors that are stored in the files. Each theme shows its own in their place. */
const STORED = themes.classic.colors

const saved = readSetting('theme', 'classic')

/** Name of the theme of this browser */
export const theme = ref(Object.hasOwn(themes, saved) ? saved : 'classic')

/**
 * @return {{id: string, name: string, colors: string[], background: ?{light: string, dark: string}}[]} The themes to choose from
 */
export function allThemes() {
	const names = {
		classic: t('timetable', 'Classic'),
		pastel: t('timetable', 'Pastel'),
		vivid: t('timetable', 'Vivid'),
		ocean: t('timetable', 'Ocean'),
		forest: t('timetable', 'Forest'),
		sunset: t('timetable', 'Sunset'),
		berry: t('timetable', 'Berry'),
		graphite: t('timetable', 'Graphite'),
	}
	return Object.entries(themes).map(([id, { colors, background }]) => ({ id, name: names[id], colors, background }))
}

/**
 * @param {string} name - Name of the new theme
 */
export function setTheme(name) {
	theme.value = name
	writeSetting('theme', name)
}

/**
 * @param {string} color - Color of an activity, as it is stored
 * @return {string} What to show for it. Colors that are not in the palette stay as they are
 */
export function shownColor(color) {
	return themes[theme.value].colors[STORED.indexOf(color)] ?? color
}

/**
 * @param {string} color - A color that the user picked
 * @return {string} What to store for it, so that other themes can show their own
 */
export function storedColor(color) {
	return STORED[themes[theme.value].colors.indexOf(color.toLowerCase())] ?? color
}

/**
 * Nextcloud and its components take their colors from these variables.
 *
 * @param {boolean} isDark - Whether the page is dark
 * @return {{[name: string]: ?string}} Their values in this theme, or null to leave them to Nextcloud
 */
export function themeVariables(isDark) {
	const { accent, background } = themes[theme.value]
	const mode = isDark ? 'dark' : 'light'
	const text = accent && (isDark ? '#000000' : '#ffffff')
	return {
		'--color-primary-element': accent?.[mode] ?? null,
		'--color-primary-element-hover': accent ? `color-mix(in srgb, ${accent[mode]} 85%, ${text === '#ffffff' ? '#000000' : '#ffffff'})` : null,
		'--color-primary-element-text': text,
		'--color-primary-element-light': accent ? `color-mix(in srgb, ${accent[mode]} 18%, ${background[mode]})` : null,
		'--color-primary-element-light-hover': accent ? `color-mix(in srgb, ${accent[mode]} 28%, ${background[mode]})` : null,
		'--color-primary-element-light-text': accent ? 'var(--color-main-text)' : null,
		'--color-main-background': background?.[mode] ?? null,
		'--color-background-hover': background ? `color-mix(in srgb, var(--color-main-text) 6%, ${background[mode]})` : null,
		'--color-border': background ? `color-mix(in srgb, var(--color-main-text) 10%, ${background[mode]})` : null,
	}
}
