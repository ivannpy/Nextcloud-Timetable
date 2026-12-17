// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { describe, expect, it } from 'vitest'
import { nextColor, palette, textColor } from '../../src/utils/color.js'
import { applyEdit, copyTimetable, createActivity, createSession, createTimetable, freeName, moveSession, putActivity, removeActivity, sortSessions, uuid } from '../../src/utils/document.js'
import { assignLanes, dragStart, layoutWeek, suggestTimes } from '../../src/utils/layout.js'
import { fromMinutes, isoDay, sortDays, toMinutes } from '../../src/utils/time.js'

describe('time', () => {
	it('converts times', () => {
		expect(toMinutes('09:30')).toBe(570)
		expect(fromMinutes(570)).toBe('09:30')
		expect(fromMinutes(24 * 60)).toBe('23:59')
	})

	it('numbers days from Monday to Sunday', () => {
		expect(isoDay(new Date(2026, 7, 10))).toBe(1)
		expect(isoDay(new Date(2026, 7, 16))).toBe(7)
	})

	it('starts the week on the day that the user expects', () => {
		expect(sortDays([1, 2, 6, 7], 1)).toEqual([1, 2, 6, 7])
		expect(sortDays([1, 2, 6, 7], 7)).toEqual([7, 1, 2, 6])
	})
})

describe('layout', () => {
	const block = (start, end) => ({ start, end })
	const lanes = (...blocks) => assignLanes(blocks).map(({ lane, lanes }) => `${lane}/${lanes}`)

	it('gives blocks one after the other the full width', () => {
		expect(lanes(block(0, 60), block(60, 120))).toEqual(['0/1', '0/1'])
	})

	it('puts overlapping blocks side by side and reuses lanes', () => {
		expect(lanes(block(0, 120), block(30, 60), block(60, 90))).toEqual(['0/2', '1/2', '1/2'])
		expect(lanes(block(0, 60), block(30, 90), block(80, 100), block(100, 110))).toEqual(['0/2', '1/2', '0/2', '0/1'])
	})

	const week = (values, ...sessions) => layoutWeek(createTimetable({
		...values,
		activities: [createActivity({ sessions: sessions.map(createSession) })],
	}))

	it('never hides an activity', () => {
		const { days, from, to } = week({ days: [1, 2] }, { day: 6, start: '06:15', end: '23:59' })
		expect(days).toEqual([1, 2, 6])
		expect([from, to]).toEqual([6 * 60, 24 * 60])
	})

	it('shows enough of the day when there are few activities', () => {
		expect(week({}, { start: '10:00', end: '11:00' })).toMatchObject({ from: 8 * 60, to: 16 * 60 })
		expect(week({}, { start: '20:00', end: '22:30' })).toMatchObject({ from: 15 * 60, to: 23 * 60 })
		expect(week({}, { start: '00:00', end: '01:00' })).toMatchObject({ from: 0, to: 8 * 60 })
		expect(layoutWeek(createTimetable())).toMatchObject({ from: 8 * 60, to: 16 * 60 })
	})

	it('suggests a time that fits between other blocks', () => {
		const blocks = [block(540, 615), block(660, 720)]
		expect(suggestTimes(blocks, 640)).toEqual({ start: '10:30', end: '11:00' })
		expect(suggestTimes(blocks, 620)).toEqual({ start: '10:15', end: '11:00' })
		expect(suggestTimes(blocks, 800)).toEqual({ start: '13:00', end: '14:00' })
		expect(suggestTimes([], 23 * 60 + 45)).toEqual({ start: '23:30', end: '23:59' })
	})

	it('snaps a dragged block to quarter hours', () => {
		expect(dragStart(block(540, 600), 50)).toBe(585)
		expect(dragStart(block(545, 600), 20)).toBe(570)
	})

	it('keeps the exact time of a block that only moves to another day', () => {
		expect(dragStart(block(545, 600), 5)).toBe(545)
	})

	it('keeps a dragged block within the day', () => {
		expect(dragStart(block(60, 120), -500)).toBe(0)
		expect(dragStart(block(1200, 1290), 500)).toBe(1349)
	})
})

describe('document', () => {
	it('makes valid UUIDs', () => {
		expect(uuid()).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
		expect(uuid()).not.toBe(uuid())
	})

	it('adds, replaces and removes activities without changing the original', () => {
		const item = createActivity({ name: 'Maths' })
		const empty = Object.freeze(createTimetable())
		const added = putActivity(empty, item)
		const replaced = putActivity(added, { ...item, name: 'Physics' })

		expect(empty.activities).toEqual([])
		expect(added.activities).toEqual([item])
		expect(replaced.activities.map(({ name }) => name)).toEqual(['Physics'])
		expect(removeActivity(replaced, item.id).activities).toEqual([])
	})

	it('only applies the fields that the user changed', () => {
		const before = createActivity({ name: 'Maths', notes: 'A' })
		const current = { ...before, notes: 'B' }

		expect(applyEdit(current, before, { ...before, name: 'Physics' })).toEqual({ ...before, name: 'Physics', notes: 'B' })
	})

	it('keeps what another device did to other sessions', () => {
		const [edited, moved, removed, deletedThere] = [1, 2, 3, 4].map((day) => createSession({ day }))
		const added = createSession({ day: 5 })
		const addedThere = createSession({ day: 6 })
		const before = createActivity({ sessions: [edited, moved, removed, deletedThere] })
		const current = { ...before, sessions: [edited, { ...moved, day: 7 }, removed, addedThere] }
		const after = { ...before, sessions: [{ ...edited, start: '08:00' }, moved, deletedThere, added] }

		expect(applyEdit(current, before, after).sessions)
			.toEqual([{ ...edited, start: '08:00' }, { ...moved, day: 7 }, addedThere, added])
	})

	it('moves one session and keeps its length', () => {
		const [first, second] = [createSession({ start: '10:05', end: '11:35' }), createSession()]
		const timetable = createTimetable({ activities: [createActivity({ sessions: [first, second] })] })
		const moved = moveSession(timetable, first.id, { day: 4, start: '22:29' })

		expect(moved.activities[0].sessions).toEqual([{ ...first, day: 4, start: '22:29', end: '23:59' }, second])
		expect(timetable.activities[0].sessions[0]).toEqual(first)
		expect(moveSession(timetable, uuid(), { day: 4, start: '22:29' })).toEqual(timetable)
	})

	it('sorts the sessions of an activity by the week', () => {
		const sessions = [[3, '09:00'], [7, '08:00'], [1, '12:00'], [1, '10:00']]
			.map(([day, start]) => createSession({ day, start, end: '13:00' }))
		const order = (firstDay) => sortSessions(createActivity({ sessions }), firstDay).sessions.map(({ day, start }) => `${day} ${start}`)

		expect(order(1)).toEqual(['1 10:00', '1 12:00', '3 09:00', '7 08:00'])
		expect(order(7)).toEqual(['7 08:00', '1 10:00', '1 12:00', '3 09:00'])
	})

	it('finds a free name for a copy', () => {
		expect(freeName('Work', '(copy)', ['Work'])).toBe('Work (copy)')
		expect(freeName('Work', '(copy)', ['Work', 'work (COPY)'])).toBe('Work (copy) 2')
		expect(freeName('Work (copy)', '(copy)', ['Work (copy)', 'Work (copy) 2'])).toBe('Work (copy) 3')
		expect([...freeName('😀'.repeat(100), '(copy)', [])]).toHaveLength(100)
	})

	it('copies a timetable with new IDs', () => {
		const original = createTimetable({ activities: [createActivity({ sessions: [createSession()] })] })
		const copy = copyTimetable(original, 'Copy')

		expect(copy.name).toBe('Copy')
		expect(copy.id).not.toBe(original.id)
		expect(copy.activities[0].id).not.toBe(original.activities[0].id)
		expect(copy.activities[0].sessions[0].id).not.toBe(original.activities[0].sessions[0].id)
	})
})

describe('color', () => {
	it('keeps text readable', () => {
		expect(textColor('#000000')).toBe('#ffffff')
		expect(textColor('#f9a825')).toBe('#000000')
		const white = palette().filter(({ color }) => textColor(color) === '#ffffff')
		expect(white).toHaveLength(palette().length - 1)
	})

	it('prefers colors that are not used yet', () => {
		const colors = palette().map(({ color }) => ({ color }))
		expect(nextColor([])).toBe(colors[0].color)
		expect(nextColor(colors.slice(0, 2))).toBe(colors[2].color)
		expect(nextColor(colors)).toBe(colors[0].color)
	})
})
