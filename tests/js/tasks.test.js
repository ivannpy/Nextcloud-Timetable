// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { describe, expect, it } from 'vitest'
import cases from '../../docs/move-tasks.json'
import { createActivity, createSession, createTimetable } from '../../src/utils/document.js'
import { mergeTaskList, mergeTimetable } from '../../src/utils/merge.js'
import { applyMoves, completeTask, createTask, createTaskList, dateName, dayAfter, localDay, movesBack, moveTask, postponeTasks, putTask, removeTasks, restoreTasks, timestamp } from '../../src/utils/tasks.js'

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
		// A new task goes to the top, like in the Apple clients.
		expect(list.tasks.map(({ title }) => title)).toEqual(['B', 'A'])
		expect(putTask(list, { ...first, title: 'C' }).tasks.map(({ title }) => title)).toEqual(['B', 'C'])
		expect(removeTasks(list, [first.id]).tasks).toEqual([second])
		expect(list.tasks).toHaveLength(2)
	})

	it('puts off a task to a later day', () => {
		const now = new Date(2026, 11, 20, 9)
		expect(dayAfter('2026-12-20', 'day', now)).toBe('2026-12-21')
		expect(dayAfter('2026-12-20', 'threeDays', now)).toBe('2026-12-23')
		expect(dayAfter('2026-12-28', 'week', now)).toBe('2027-01-04')
		expect(dayAfter('2027-01-31', 'month', now)).toBe('2027-02-28')
		// A list that is older than yesterday counts as the one for yesterday.
		expect(dayAfter('2026-12-01', 'day', now)).toBe('2026-12-20')
		expect(dayAfter('2026-12-19', 'day', now)).toBe('2026-12-20')
	})

	it('moves several tasks together and back', () => {
		const list = createTaskList({ tasks: ['a', 'b', 'c', 'd', 'e'].map((id) => createTask({ id, title: id })) })
		const ids = (result) => result.tasks.map(({ id }) => id)
		// b and d go below e, as the menu of a selection does it.
		const moves = [{ id: 'b', place: { after: 'e', before: null } }, { id: 'd', place: { after: 'b', before: null } }]
		const moved = applyMoves(list, moves)
		expect(ids(moved)).toEqual(['a', 'c', 'e', 'b', 'd'])
		expect(ids(applyMoves(moved, movesBack(list, moves)))).toEqual(['a', 'b', 'c', 'd', 'e'])
	})

	it('moves open tasks to the top of the other list', () => {
		const [a, b, done] = [
			createTask({ title: 'A', due: '2026-12-20' }),
			createTask({ title: 'B', due: '2027-03-01' }),
			createTask({ title: 'Done', completedAt: '2026-12-20T10:00:00Z' }),
		]
		const old = createTask({ title: 'Old' })
		const source = createTaskList({ tasks: [a, b, done] })
		const target = createTaskList({ tasks: [old] })
		const result = postponeTasks(source, target, [a.id, b.id, done.id], { from: '2026-12-20', to: '2026-12-21' })
		expect(result.source.tasks).toEqual([done])
		expect(result.target.tasks.map(({ title, due }) => [title, due])).toEqual([['A', '2026-12-21'], ['B', '2027-03-01'], ['Old', null]])
	})
})

describe('merge', () => {
	const titles = (list) => list.tasks.map(({ title }) => title)

	it('takes back a deletion and keeps what happened after it', () => {
		const [a, b, c] = ['A', 'B', 'C'].map((title) => createTask({ title }))
		const before = createTaskList({ tasks: [a, b, c] })
		const after = removeTasks(before, [b.id])
		const current = completeTask(putTask(after, createTask({ title: 'New' })), c.id, '2026-12-20T10:00:00Z')
		const undone = mergeTaskList(before, current, after)
		expect(titles(undone)).toEqual(['New', 'A', 'B', 'C'])
		expect(undone.tasks[3].completedAt).toBe('2026-12-20T10:00:00Z')
	})

	it('takes back a new task and a completion', () => {
		const a = createTask({ title: 'A' })
		const before = createTaskList({ tasks: [a] })
		const after = completeTask(putTask(before, createTask({ title: 'New' })), a.id, '2026-12-20T10:00:00Z')
		const undone = mergeTaskList(before, after, after)
		expect(undone).toEqual(before)
	})

	it('keeps the archive of a list unless the change was the archive', () => {
		const before = createTaskList({ name: 'A' })
		const after = { ...before, name: 'B' }
		const current = { ...after, archived: true }
		expect(mergeTaskList(before, current, after)).toEqual({ ...before, archived: true })
	})

	it('takes back the move of a session', () => {
		const session = createSession({ day: 1, start: '09:00', end: '10:00' })
		const before = createTimetable({ activities: [createActivity({ name: 'X', sessions: [session] })] })
		const after = { ...before, activities: [{ ...before.activities[0], sessions: [{ ...session, day: 2, start: '11:00', end: '12:00' }] }] }
		const current = { ...after, name: 'Renamed' }
		expect(mergeTimetable(before, current, after)).toEqual({ ...before, name: 'Renamed' })
	})
})
