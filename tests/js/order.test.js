// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { afterEach, describe, expect, it, vi } from 'vitest'
import { LIST_ORDERS, listForDay, namedDay } from '../../src/utils/order.js'
import { dateName } from '../../src/utils/tasks.js'

const l10n = vi.hoisted(() => ({ locale: 'es-MX' }))
vi.mock('@nextcloud/l10n', async (original) => ({ ...await original(), getCanonicalLocale: () => l10n.locale }))

const list = (name, createdAt = '2026-12-17T18:00:00Z', modifiedAt = 0) => ({ id: name, name, createdAt, modifiedAt })
const names = (lists, order) => lists.toSorted(LIST_ORDERS[order]).map(({ name }) => name)

describe('order', () => {
	afterEach(() => {
		l10n.locale = 'es-MX'
	})

	it.each(['es-MX', 'es', 'en-US', 'en-GB', 'de', 'fr', 'ja'])('reads the dates that it writes in %s', (locale) => {
		l10n.locale = locale
		for (let month = 0; month < 12; month++) {
			const name = dateName(new Date(2026, month, 3), [])
			expect(namedDay(list(name))).toBe(`2026-${String(month + 1).padStart(2, '0')}-03`)
			expect(namedDay(list(`${name} (2)`))).toBe(namedDay(list(name)))
		}
	})

	it('finds the list for a day like the widgets', () => {
		const lists = [
			list('21 de diciembre, compras', '2026-12-17T10:00:00Z'),
			list('21 de diciembre de 2026 (2)', '2026-12-18T10:00:00Z'),
			list('21 de diciembre de 2026', '2026-12-19T10:00:00Z'),
			list('Ideas'),
		]
		expect(listForDay(lists, '2026-12-21').name).toBe('21 de diciembre de 2026')
		expect(listForDay(lists.slice(0, 1), '2026-12-21').name).toBe('21 de diciembre, compras')
		expect(listForDay(lists, '2026-12-22')).toBeNull()
	})

	it('reads dates that people type', () => {
		expect(namedDay(list('16 de Diciembre'))).toBe('2026-12-16')
		expect(namedDay(list('16 de diciembre, compras'))).toBe('2026-12-16')
		// The closest one to the day when the list was made.
		expect(namedDay(list('2 de enero'))).toBe('2027-01-02')
		expect(namedDay(list('30 de febrero de 2026'))).toBeNull()
		expect(namedDay(list('Compras del 16 de diciembre'))).toBeNull()
	})

	it('puts a list for yesterday below the one for today', () => {
		const lists = [
			list('16 de diciembre de 2026', '2026-12-17T19:00:00Z'),
			list('17 de diciembre de 2026'),
			list('Compras', '2026-12-10T18:00:00Z'),
			list('3 de enero de 2027'),
			list('20 de abril de 2026'),
			list('Banco', '2026-12-16T12:00:00Z'),
		]
		expect(names(lists, 'date')).toEqual(['3 de enero de 2027', '17 de diciembre de 2026', '16 de diciembre de 2026', 'Banco', 'Compras', '20 de abril de 2026'])
		expect(names(lists, 'name')).toEqual(['3 de enero de 2027', '17 de diciembre de 2026', '16 de diciembre de 2026', '20 de abril de 2026', 'Banco', 'Compras'])
	})

	it('puts the last change first', () => {
		expect(names([list('A', undefined, 1), list('B', undefined, 2)], 'modified')).toEqual(['B', 'A'])
	})
})
