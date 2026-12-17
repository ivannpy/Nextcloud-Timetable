// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { describe, expect, it } from 'vitest'
import cases from '../../docs/move-tasks.json'
import { completeTask, createTask, createTaskList, dateName, localDay, moveTask, putTask, removeTasks, restoreTasks, timestamp } from '../../src/utils/tasks.js'

describe('tasks', () => {
	it('names a list after the day', () => {
		const day = new Date(2026, 11, 17)
		const name = dateName(day, [])
		expect(name).toContain('2026')
		expect(dateName(day, [name.toUpperCase()])).toBe(`${name} (2)`)
		expect(dateName(day, [name, `${name} (2)`])).toBe(`${name} (3)`)
	})

	it('writes times like the server', () => {
		expect(timestamp(new Date('2026-12-17T19:30:00.123Z'))).toBe('2026-12-17T19:30:00Z')
		expect(localDay(new Date(2026, 0, 5, 23, 59))).toBe('2026-01-05')
	})

	it('keeps the first time at which a task was done', () => {
		const task = createTask({ title: 'A' })
		const list = completeTask(createTaskList({ tasks: [task] }), task.id, '2026-12-17T10:00:00Z')
		expect(completeTask(list, task.id, '2026-12-17T11:00:00Z').tasks[0].completedAt).toBe('2026-12-17T10:00:00Z')
		expect(completeTask(list, task.id, null).tasks[0].completedAt).toBeNull()
	})

	const listOf = (ids) => createTaskList({ tasks: ids.map((id) => createTask({ id })) })
	const idsOf = ({ tasks }) => tasks.map(({ id }) => id)

	it.each(cases.moves)('moves a task: $why', ({ move, after, before, result }) => {
		expect(idsOf(moveTask(listOf(cases.list), move, { after, before }))).toEqual(result)
	})

	it('brings tasks back to where they were', () => {
		const old = listOf(['a', 'b', 'c', 'd'])
		const list = removeTasks(old, ['a', 'b', 'd'])
		expect(idsOf(restoreTasks(list, old, ['a', 'b', 'd']))).toEqual(['a', 'b', 'c', 'd'])
		expect(idsOf(restoreTasks(listOf(['c', 'new']), old, ['b']))).toEqual(['b', 'c', 'new'])
	})

	it('adds, replaces and removes tasks', () => {
		const [first, second] = [createTask({ title: 'A' }), createTask({ title: 'B' })]
		const list = [first, second].reduce(putTask, createTaskList())
		expect(putTask(list, { ...first, title: 'C' }).tasks.map(({ title }) => title)).toEqual(['C', 'B'])
		expect(removeTasks(list, [first.id]).tasks).toEqual([second])
		expect(list.tasks).toHaveLength(2)
	})
})
