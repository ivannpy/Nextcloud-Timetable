// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { afterEach, describe, expect, it } from 'vitest'
import themes from '../../src/themes.json'
import { palette } from '../../src/utils/color.js'
import { allThemes, setTheme, shownColor, storedColor, themeVariables } from '../../src/utils/theme.js'

describe('theme', () => {
	afterEach(() => setTheme('classic'))

	it('has a different color for each one of the palette', () => {
		expect(themes.classic.colors).toEqual(palette().map(({ color }) => color))
		for (const { name, colors } of allThemes()) {
			expect(name).toBeTruthy()
			expect(new Set(colors).size).toBe(palette().length)
		}
	})

	it('stores the color of the palette, whatever the theme shows', () => {
		for (const { id, colors } of allThemes()) {
			setTheme(id)
			for (const { color } of palette()) {
				expect(colors).toContain(shownColor(color))
				expect(storedColor(shownColor(color))).toBe(color)
			}
			expect(shownColor('#123456')).toBe('#123456')
			expect(storedColor('#123456')).toBe('#123456')
		}
	})

	it('leaves the classic theme to Nextcloud', () => {
		expect(Object.values(themeVariables(false)).every((value) => value === null)).toBe(true)
		setTheme('ocean')
		expect(themeVariables(true)['--color-main-background']).toBe(themes.ocean.background.dark)
	})
})
