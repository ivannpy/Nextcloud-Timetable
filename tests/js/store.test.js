// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createActivity, createTimetable, putActivity } from '../../src/utils/document.js'
import { createTask, createTaskList } from '../../src/utils/tasks.js'

/** A server with one user, which checks versions like the real one. */
const server = { files: new Map(), activeId: null, version: 0 }

const failure = (error) => Object.assign(new Error(error), { response: { data: { ocs: { data: { error } } } } })
const copy = (value) => JSON.parse(JSON.stringify(value))
function save(timetable) {
	const stored = { etag: `v${++server.version}`, modifiedAt: 0, document: copy(timetable) }
	server.files.set(timetable.id, stored)
	return copy(stored)
}
function check(id, etag) {
	if (!server.files.has(id)) {
		throw failure('not_found')
	}
	if (server.files.get(id).etag !== etag) {
		throw failure('conflict')
	}
}

vi.mock('../../src/services/api.js', () => {
	const requests = {
		list: vi.fn(async () => ({
			activeId: server.activeId,
			problems: [],
			items: [...server.files.values()].map(({ etag, document }) => ({ id: document.id, name: document.name, createdAt: document.createdAt, etag })),
		})),
		fetch: vi.fn(async (id) => copy(server.files.get(id))),
		create: vi.fn(async (document) => save(document)),
		update: vi.fn(async (document, etag) => {
			check(document.id, etag)
			return save(document)
		}),
		remove: vi.fn(async (id, etag) => {
			check(id, etag)
			server.files.delete(id)
		}),
		setActive: vi.fn(async (id) => {
			server.activeId = id
		}),
	}
	return {
		errorCode: (error) => error?.response?.data?.ocs?.data?.error,
		timetables: requests,
		taskLists: requests,
	}
})

describe('store', () => {
	let api
	let store
	let stores

	beforeEach(async () => {
		server.files.clear()
		server.activeId = null
		vi.resetModules()
		vi.clearAllMocks()
		api = (await import('../../src/services/api.js')).timetables
		stores = (await import('../../src/store.js')).useStores()
		store = stores.timetables
	})

	it('opens the preferred timetable, or else the active one', async () => {
		const [first, second] = [createTimetable({ name: 'A' }), createTimetable({ name: 'B' })]
		save(first)
		save(second)
		server.activeId = second.id

		await store.refresh('unknown')
		expect(store.document.value.name).toBe('B')
		await store.open(first.id)
		await store.refresh(second.id)
		expect(store.document.value.name).toBe('A')
	})

	it('keeps the changes of both devices after a conflict', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		server.activeId = timetable.id
		await store.refresh()
		// Another device adds an activity.
		save(putActivity(timetable, createActivity({ name: 'Theirs' })))

		await store.update(timetable.id, (current) => putActivity(current, createActivity({ name: 'Mine' })))

		expect(server.files.get(timetable.id).document.activities.map(({ name }) => name)).toEqual(['Theirs', 'Mine'])
		expect(store.document.value.activities).toHaveLength(2)
	})

	it('creates a timetable again if the first answer got lost', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		api.create.mockRejectedValueOnce(failure('conflict'))

		await store.create({ ...timetable, name: 'B' })
		expect(store.document.value.name).toBe('B')
		expect(store.state.items).toHaveLength(1)
	})

	it('gives up if the conflicts do not end', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		await store.refresh(timetable.id)
		for (let attempt = 1; attempt <= 3; attempt++) {
			api.update.mockRejectedValueOnce(failure('conflict'))
		}

		await expect(store.update(timetable.id, (current) => current)).rejects.toThrow('conflict')
		expect(api.update).toHaveBeenCalledTimes(3)
	})

	it('tries again while another device is saving', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		await store.refresh(timetable.id)
		api.update.mockRejectedValueOnce(failure('locked'))

		await store.update(timetable.id, (current) => ({ ...current, name: 'B' }))
		expect(server.files.get(timetable.id).document.name).toBe('B')
	})

	it('can recover if the first timetable does not open', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		api.fetch.mockRejectedValueOnce(failure('unavailable'))

		await expect(store.refresh(timetable.id)).rejects.toThrow()
		expect(store.state).toMatchObject({ ready: false, failed: true })
		await store.refresh(timetable.id)
		expect(store.state).toMatchObject({ ready: true, failed: false })
	})

	it('does not delete a version that the user has not seen', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		await store.refresh(timetable.id)
		save({ ...timetable, name: 'Changed' })

		await expect(store.remove(timetable.id)).rejects.toThrow('conflict')
		expect(server.files.has(timetable.id)).toBe(true)
	})

	it('ignores a slow response when another timetable was opened since', async () => {
		const [slow, fast] = [createTimetable({ name: 'Slow' }), createTimetable({ name: 'Fast' })]
		save(slow)
		save(fast)
		let respond
		api.fetch.mockImplementationOnce(() => new Promise((resolve) => {
			respond = () => resolve(copy(server.files.get(slow.id)))
		}))

		const opening = store.open(slow.id)
		await store.open(fast.id)
		respond()
		await opening

		expect(store.document.value.name).toBe('Fast')
	})

	it('only loads the timetable again if it changed', async () => {
		const timetable = createTimetable({ name: 'A' })
		save(timetable)
		await store.refresh(timetable.id)
		await store.refresh()
		expect(api.fetch).toHaveBeenCalledTimes(1)

		save({ ...timetable, name: 'B' })
		await store.refresh()
		expect(store.document.value.name).toBe('B')
	})

	it('puts the newest list of tasks first', async () => {
		save(createTaskList({ name: 'A', createdAt: '2026-12-16T08:00:00Z' }))
		save(createTaskList({ name: 'B', createdAt: '2026-12-17T08:00:00Z' }))
		await stores.taskLists.refresh()
		await stores.taskLists.create(createTaskList({ name: 'C', createdAt: '2026-12-18T08:00:00Z', tasks: [createTask({ title: 'x' })] }))

		expect(stores.taskLists.state.items.map(({ name }) => name)).toEqual(['C', 'B', 'A'])
		expect(stores.taskLists.state.items[0]).toMatchObject({ taskCount: 1, openCount: 1 })
	})

	it('keeps showing another list if the choice is removed', async () => {
		const lists = stores.taskLists
		const list = createTaskList({ name: 'Compras' })
		await lists.create(list)
		await lists.setActive(list.id)
		expect(lists.state).toMatchObject({ activeId: list.id, chosenId: list.id })
		await lists.setActive(null)
		expect(lists.state).toMatchObject({ activeId: list.id, chosenId: null })
	})
})
