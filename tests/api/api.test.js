// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

// Runs against a real server: start one with scripts/dev-server.sh.
// Uses the account in NEXTCLOUD_USER and deletes everything in its Timetable folder.

import process from 'node:process'
import { afterAll, beforeEach, describe, expect, it } from 'vitest'
import { createActivity, createSession, createTimetable } from '../../src/utils/document.js'

const SERVER = process.env.NEXTCLOUD_URL ?? 'http://localhost:8080'
const USER = process.env.NEXTCLOUD_USER ?? 'admin'
const PASSWORD = process.env.NEXTCLOUD_PASSWORD ?? 'admin'

const authorization = `Basic ${btoa(`${USER}:${PASSWORD}`)}`

async function request(method, path, { body, headers } = {}) {
	const response = await fetch(`${SERVER}/ocs/v2.php/apps/timetable/api/v1/${path}`, {
		method,
		headers: { 'OCS-APIRequest': 'true', Accept: 'application/json', 'Content-Type': 'application/json', authorization, ...headers },
		body: body && JSON.stringify(body),
	})
	const text = await response.text()
	return { status: response.status, etag: response.headers.get('etag'), data: text ? JSON.parse(text).ocs?.data : null }
}
const create = (timetable) => request('PUT', `timetables/${timetable.id}`, { body: { timetable }, headers: { 'If-None-Match': '*' } })
const update = (timetable, etag) => request('PUT', `timetables/${timetable.id}`, { body: { timetable }, headers: { 'If-Match': `"${etag}"` } })

function dav(method, path, headers, body) {
	return fetch(
		`${SERVER}/remote.php/dav/files/${USER}/${path}`,
		{ method, headers: { authorization, ...headers }, body },
	)
}
const reset = () => Promise.all([dav('DELETE', '.Timetable'), dav('DELETE', 'Timetable')])
const fileNames = async () => (await request('GET', 'timetables')).data.timetables.map(({ fileName }) => fileName.replace('Timetables/', ''))

function example(values) {
	return createTimetable({
		name: 'Term 1',
		activities: [createActivity({ name: 'Cálculo 微積分', sessions: [createSession()] })],
		...values,
	})
}

beforeEach(reset)
afterAll(reset)

describe('API', () => {
	it('starts empty without creating the folder', async () => {
		expect((await request('GET', 'timetables')).data).toEqual({ activeId: null, fileCount: 0, folderId: null, timetables: [], problems: [] })
		expect((await request('GET', 'active')).status).toBe(404)
		expect((await dav('PROPFIND', '.Timetable')).status).toBe(404)
	})

	it('says if the folder is another one than before', async () => {
		const folderId = async (path) => (await request('GET', path)).data.folderId
		await create(example())
		const first = await folderId('timetables')
		expect(first).toMatch(/^[0-9a-f]{16}$/)
		expect(await folderId('tasklists')).toBe(first)
		await dav('DELETE', '.Timetable')
		expect(await folderId('timetables')).toBe(null)
		await create(example())
		expect(await folderId('timetables')).not.toBe(first)
		expect(await folderId('timetables')).toMatch(/^[0-9a-f]{16}$/)
	})

	it('saves and returns the same timetable', async () => {
		const timetable = example()
		const created = await create(timetable)
		expect(created.status).toBe(201)
		expect(created.data.timetable).toEqual(timetable)

		const { status, data, etag } = await request('GET', `timetables/${timetable.id.toUpperCase()}`)
		expect(status).toBe(200)
		expect(data).toEqual(created.data)
		expect(etag).toBe(`"${data.etag}"`)
		expect(await (await dav('GET', '.Timetable/Timetables/Term%201.json')).json()).toEqual(timetable)
	})

	it('answers 304 if nothing changed', async () => {
		const { data } = await create(example())
		expect((await request('GET', 'active', { headers: { 'If-None-Match': `"${data.etag}"` } })).status).toBe(304)
	})

	it('detects conflicts', async () => {
		const timetable = example()
		const { data: first } = await create(timetable)
		const { status, data: second } = await update({ ...timetable, activities: [] }, first.etag)
		expect(status).toBe(200)
		expect(second.etag).not.toBe(first.etag)

		const late = await update(timetable, first.etag)
		expect(late.status).toBe(412)
		expect(late.data).toMatchObject({ error: 'conflict', etag: second.etag })
		expect((await create(timetable)).status).toBe(412)
		expect((await request('DELETE', `timetables/${timetable.id}`, { headers: { 'If-Match': first.etag } })).status).toBe(412)
		expect((await request('PUT', `timetables/${timetable.id}`, { body: { timetable } })).status).toBe(428)
		expect((await request('DELETE', `timetables/${timetable.id}`)).status).toBe(428)
	})

	it('lets only one of several simultaneous changes win', async () => {
		const timetable = example()
		const { data } = await create(timetable)
		const results = await Promise.all(Array.from({ length: 5 }, (_, index) => update({ ...timetable, startDate: `2026-01-0${index + 1}` }, data.etag)))

		expect(results.filter(({ status }) => status === 200)).toHaveLength(1)
		expect(results.filter(({ status }) => [412, 423].includes(status))).toHaveLength(4)
	})

	it('names files after timetables', async () => {
		const [first, second] = [example({ name: 'Term' }), example({ name: 'Term' })]
		const { data } = await create(first)
		await create(second)
		expect((await fileNames()).sort()).toEqual(['Term (2).json', 'Term.json'])

		const renamed = await update({ ...first, name: '../Otoño: 1/2' }, data.etag)
		expect(renamed.status).toBe(200)
		const [name] = (await fileNames()).filter((name) => name !== 'Term (2).json')
		expect(name).not.toMatch(/[/\\]/)
		expect((await update({ ...first, name: 'x' }, renamed.data.etag)).status).toBe(200)
		expect(await fileNames()).toContain('x.json')
	})

	it('accepts long names', async () => {
		expect((await create(example({ name: '課'.repeat(100) }))).status).toBe(201)
	})

	it('keeps the name that the user gave to a file', async () => {
		const timetable = example()
		await create(timetable)
		await dav('MOVE', '.Timetable/Timetables/Term%201.json', { Destination: `${SERVER}/remote.php/dav/files/${USER}/.Timetable/Timetables/Mine.json` })
		const { data } = await request('GET', `timetables/${timetable.id}`)
		expect((await update({ ...timetable, activities: [] }, data.etag)).status).toBe(200)
		expect(await fileNames()).toEqual(['Mine.json'])
	})

	it('reports files that it can not use, and leaves them alone', async () => {
		await create(example())
		await dav('COPY', '.Timetable/Timetables/Term%201.json', { Destination: `${SERVER}/remote.php/dav/files/${USER}/.Timetable/Timetables/copy.json` })
		await dav('PUT', '.Timetable/Timetables/broken.json', {}, '{')
		const { data } = await request('GET', 'timetables')
		expect(data.timetables.map(({ fileName }) => fileName)).toEqual(['Timetables/Term 1.json'])
		expect(data.problems.sort((a, b) => a.fileName.localeCompare(b.fileName))).toEqual([
			{ fileName: 'Timetables/broken.json', reason: 'invalid' },
			{ fileName: 'Timetables/copy.json', reason: 'duplicate_id' },
		])
		expect(await (await dav('GET', '.Timetable/Timetables/broken.json')).text()).toBe('{')
	})

	it('does not report a damaged timetable as deleted', async () => {
		const timetable = example()
		const { data: created } = await create(timetable)
		for (const [reason, content] of [
			['invalid', JSON.stringify(timetable).slice(0, -5)],
			['unsupported_version', JSON.stringify({ ...timetable, schemaVersion: 2 })],
			['too_large', JSON.stringify({ ...timetable, more: 'x'.repeat(300_000) })],
		]) {
			await dav('PUT', '.Timetable/Timetables/Term%201.json', {}, content)
			expect((await request('GET', 'timetables')).data).toMatchObject({
				activeId: null,
				problems: [{ fileName: 'Timetables/Term 1.json', reason, id: timetable.id }],
			})
			expect((await request('GET', `timetables/${timetable.id}`)).status).toBe(503)
			expect((await request('GET', 'active')).status).toBe(503)
			expect((await create(timetable)).status).toBe(503)
			expect((await update(timetable, created.etag)).status).toBe(503)
		}
		expect((await create(example({ name: 'Other' }))).status).toBe(201)
	}, 60_000)

	it('ignores hidden files and reads files of Windows editors', async () => {
		await create(example())
		await dav('PUT', '.Timetable/Timetables/._Term%201.json', {}, 'x')
		await dav('PUT', '.Timetable/Timetables/windows.json', {}, `\uFEFF${JSON.stringify(example({ name: 'Windows' }))}`)
		const { data } = await request('GET', 'timetables')
		expect(data.problems).toEqual([])
		expect(data.timetables.map(({ name }) => name)).toEqual(['Term 1', 'Windows'])
	})

	it('saves several new timetables at the same time', async () => {
		const results = await Promise.all(Array.from({ length: 4 }, () => create(example())))
		expect(results.map(({ status }) => status)).toEqual([201, 201, 201, 201])
		expect(await fileNames()).toHaveLength(4)
	})

	it('refuses a timetable over the limit', async () => {
		await create(example())
		for (let index = 1; index < 100; index++) {
			await dav('PUT', `.Timetable/Timetables/${index}.json`, {}, JSON.stringify(example({ name: `Term ${index}` })))
		}
		expect((await create(example()))).toMatchObject({ status: 507, data: { error: 'limit_reached' } })
		expect((await request('GET', 'timetables')).data.timetables).toHaveLength(100)
	}, 60_000)

	it('chooses the active timetable', async () => {
		const [first, second] = [example({ name: 'B' }), example({ name: 'A' })]
		await create(first)
		const { data } = await create(second)
		expect((await request('GET', 'active')).data.timetable.id).toBe(first.id)

		expect((await request('PUT', 'active', { body: { id: second.id } })).status).toBe(200)
		expect((await request('GET', 'active')).data.timetable.id).toBe(second.id)
		expect((await request('PUT', 'active', { body: { id: 'nope' } })).status).toBe(404)

		await request('DELETE', `timetables/${second.id}`, { headers: { 'If-Match': `W/"${data.etag}-gzip"` } })
		expect((await request('GET', 'timetables')).data).toMatchObject({ activeId: first.id })
	})

	it('explains what is wrong with a timetable', async () => {
		const timetable = example({ days: [9] })
		const { status, data } = await create(timetable)
		expect(status).toBe(400)
		expect(data).toMatchObject({ error: 'invalid_timetable', field: 'days[0]' })
		expect((await request('PUT', `timetables/${example().id}`, { body: { timetable: example() }, headers: { 'If-None-Match': '*' } })).data.field).toBe('id')
	})

	it('copes with a file in place of the folder', async () => {
		await dav('PUT', '.Timetable', {}, 'x')
		expect((await request('GET', 'timetables')).status).toBe(409)
		expect((await create(example())).status).toBe(409)
	})

	it('hides the folder of older versions', async () => {
		const timetable = example()
		await dav('MKCOL', 'Timetable')
		await dav('MKCOL', 'Timetable/Timetables')
		await dav('PUT', 'Timetable/Timetables/Term%201.json', {}, JSON.stringify(timetable))
		const fileId = async (path) => (await (await dav('PROPFIND', path, { Depth: '0' }, '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>')).text()).match(/fileid>(\d+)</)?.[1]
		const before = await fileId('Timetable')

		const { status, data } = await request('GET', 'timetables')
		expect(status).toBe(200)
		expect(data.timetables.map(({ id }) => id)).toEqual([timetable.id])
		expect((await dav('PROPFIND', 'Timetable')).status).toBe(404)
		// The folder keeps its ID, so clients do not think that the server lost its data.
		expect(await fileId('.Timetable')).toBe(before)
	})

	it('leaves alone a folder of the user with the old name', async () => {
		await dav('MKCOL', 'Timetable')
		await dav('PUT', 'Timetable/notes.txt', {}, 'mine')
		await create(example())
		expect((await dav('GET', 'Timetable/notes.txt')).status).toBe(200)
		expect((await dav('PROPFIND', '.Timetable')).status).toBe(207)
	})

	it('ignores a file with the old name of the folder', async () => {
		await dav('PUT', 'Timetable', {}, 'x')
		expect((await create(example())).status).toBe(201)
	})

	it('keeps archived timetables, and says so in the list', async () => {
		const capabilities = await (await fetch(`${SERVER}/ocs/v2.php/cloud/capabilities`, { headers: { 'OCS-APIRequest': 'true', Accept: 'application/json', authorization } })).json()
		expect(capabilities.ocs.data.capabilities.timetable).toMatchObject({ archive: true, folder: '.Timetable' })
		const { data } = await create(example({ archived: true }))
		expect(data.timetable.archived).toBe(true)
		expect((await request('GET', 'timetables')).data.timetables[0].archived).toBe(true)
		const { data: unarchived } = await update(example({ id: data.timetable.id, archived: false }), data.etag)
		expect(unarchived.timetable).not.toHaveProperty('archived')
		expect((await request('GET', 'timetables')).data.timetables[0].archived).toBe(false)
		expect((await update(example({ id: data.timetable.id, archived: 'yes' }), unarchived.etag)).data).toMatchObject({ field: 'archived' })
	})

	it('saves a file that an editor keeps locked', async () => {
		const { data } = await create(example())
		const propfind = await dav('PROPFIND', '.Timetable/Timetables/Term%201.json', { Depth: '0' }, '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>')
		const fileId = (await propfind.text()).match(/fileid>(\d+)</)[1]
		const lock = await fetch(`${SERVER}/ocs/v2.php/apps/files_lock/lock/${fileId}`, {
			method: 'PUT',
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json', 'Content-Type': 'application/json', authorization },
			body: JSON.stringify({ lockType: 1 }),
		})
		if (lock.status === 404) {
			return // The server has no files_lock.
		}
		expect(lock.status).toBe(200)
		// Other WebDAV clients still have to wait for the editor.
		expect((await dav('PUT', '.Timetable/Timetables/Term%201.json', {}, '{}')).status).toBe(423)
		const changed = await update(example({ id: data.timetable.id, name: 'Changed' }), data.etag)
		expect(changed.status).toBe(200)
		expect((await request('DELETE', `timetables/${data.timetable.id}`, { headers: { 'If-Match': `"${changed.data.etag}"` } })).status).toBe(200)
		expect((await request('GET', 'timetables')).data.timetables).toEqual([])
	})

	it('moves timetables of the first version to their folder', async () => {
		const [first, second] = [example({ name: 'Same' }), example({ name: 'Other' })]
		await create(first)
		const { data: before } = await create(second)
		await dav('MOVE', '.Timetable/Timetables/Other.json', { Destination: `${SERVER}/remote.php/dav/files/${USER}/.Timetable/Same.json` })
		await dav('PUT', '.Timetable/broken.json', {}, '{')

		// Widgets only ask for this, and it changes nothing.
		await request('PUT', 'active', { body: { id: second.id } })
		expect((await request('GET', 'active')).data.etag).toBe(before.etag)
		expect((await dav('GET', '.Timetable/Same.json')).status).toBe(200)

		const { data } = await request('GET', 'timetables')
		expect(data.timetables.map(({ fileName }) => fileName).sort()).toEqual(['Timetables/Same (2).json', 'Timetables/Same.json'])
		expect(data.timetables.find(({ id }) => id === second.id).etag).toBe(before.etag)
		expect(data.problems).toEqual([{ fileName: 'broken.json', reason: 'invalid' }])
		expect((await dav('GET', '.Timetable/Same.json')).status).toBe(404)
		expect((await dav('GET', '.Timetable/broken.json')).status).toBe(200)
	})

	it('requires a login and the CSRF header', async () => {
		expect((await request('GET', 'timetables', { headers: { authorization: '' } })).status).toBe(401)
		expect((await request('GET', 'timetables', { headers: { 'OCS-APIRequest': '' } })).status).toBe(412)
	})
})

const LIST = '3f2a9c1e-0b1d-4c5e-8f00-0000000000aa'
const TASK = '3f2a9c1e-0b1d-4c5e-8f00-0000000000bb'
const task = (values) => ({ id: TASK, title: 'Comprar leche', notes: '', due: '2026-12-18', completedAt: null, caldav: null, caldavOrder: 1_048_576, ...values })
const list = (values) => ({ schemaVersion: 1, id: LIST, name: '2026-12-17', createdAt: '2026-12-17T19:30:00Z', tasks: [task()], ...values })
function saveList(taskList, etag) {
	return request('PUT', `tasklists/${taskList.id}`, {
		body: { taskList },
		headers: etag ? { 'If-Match': `"${etag}"` } : { 'If-None-Match': '*' },
	})
}
const getList = async () => (await request('GET', `tasklists/${LIST}`)).data

const calendars = `calendars/${USER}`
const calendar = `${calendars}/app-generated--timetable--${LIST}`
function caldav(method, path, headers, body) {
	return fetch(`${SERVER}/remote.php/dav/${path}`, { method, headers: { authorization, ...headers }, body })
}
const ics = (...lines) => ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//EN', 'BEGIN:VTODO', ...lines, 'END:VTODO', 'END:VCALENDAR', ''].join('\r\n')
const ICS = { 'Content-Type': 'text/calendar; charset=utf-8' }
const PROPFIND = `<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:cs="http://calendarserver.org/ns/">
	<d:prop><d:displayname/><d:resourcetype/><d:current-user-privilege-set/><cs:getctag/><c:supported-calendar-component-set/></d:prop></d:propfind>`

describe('Task lists', () => {
	// These stay when the files are gone.
	beforeEach(() => Promise.all([
		request('PUT', 'tasklists/active', { body: { id: null } }),
		request('PUT', 'tasklists/settings', { body: { followsToday: true, caldav: false } }),
	]))

	it('does not report a damaged list as deleted, and never touches its file', async () => {
		await request('PUT', 'tasklists/settings', { body: { caldav: true } })
		const { data: saved } = await saveList(list())
		const file = '.Timetable/Tasks/2026-12-17.json'
		const entry = { Destination: `${SERVER}/remote.php/dav/files/${USER}/.Timetable/Tasks/copy.json` }
		for (const [reason, content] of [
			['invalid', JSON.stringify(list()).slice(0, -5)],
			['invalid', JSON.stringify(list({ tasks: [task({ title: '' })] }))],
			['unsupported_version', JSON.stringify(list({ schemaVersion: 2 }))],
			['too_large', JSON.stringify({ ...list(), more: 'x'.repeat(300_000) })],
		]) {
			await dav('PUT', file, {}, content)
			expect((await request('GET', 'tasklists')).data).toMatchObject({
				activeId: null,
				taskLists: [],
				problems: [{ fileName: 'Tasks/2026-12-17.json', reason, id: LIST }],
			})
			expect((await request('GET', `tasklists/${LIST}`)).status).toBe(503)
			expect((await saveList(list())).status).toBe(503)
			expect((await saveList(list(), saved.etag)).status).toBe(503)
			expect((await request('DELETE', `tasklists/${LIST}`, { headers: { 'If-Match': `"${saved.etag}"` } })).status).toBe(503)
			// Task apps would delete their copy after a 404.
			expect((await caldav('PROPFIND', calendar, { Depth: '1' })).status).toBe(503)
			expect((await caldav('PUT', `${calendar}/new.ics`, ICS, ics('UID:new', 'SUMMARY:New'))).status).toBe(503)
			expect((await caldav('DELETE', calendar)).status).toBe(503)
			// The other calendars still work.
			expect((await caldav('PROPFIND', calendars, { Depth: '1' })).status).toBe(207)
			expect(await (await dav('GET', file)).text()).toBe(content)
		}

		// Once the file is repaired, or restored from its versions, everything is back.
		await dav('PUT', file, {}, JSON.stringify(list()))
		expect((await getList()).taskList).toEqual(list())
		expect((await caldav('PROPFIND', calendar, { Depth: '1' })).status).toBe(207)
		await dav('COPY', file, entry)
		expect((await request('GET', 'tasklists')).data).toMatchObject({
			taskLists: [{ id: LIST }],
			problems: [{ fileName: 'Tasks/copy.json', reason: 'duplicate_id' }],
		})
	}, 120_000)

	it('does not mistake the ID of a task for the one of its list', async () => {
		await saveList(list())
		for (const content of ['', '\0'.repeat(300), JSON.stringify({ ...list(), id: undefined }), JSON.stringify({ ...list(), id: undefined }).slice(0, -5)]) {
			await dav('PUT', '.Timetable/Tasks/2026-12-17.json', {}, content)
			expect((await request('GET', 'tasklists')).data.problems).toEqual([{ fileName: 'Tasks/2026-12-17.json', reason: 'invalid' }])
		}
	})

	it('saves, lists, changes and deletes a list', async () => {
		const { status, data } = await saveList(list())
		expect(status).toBe(201)
		expect(data.taskList).toEqual(list())
		expect((await dav('GET', '.Timetable/Tasks/2026-12-17.json')).status).toBe(200)
		expect((await request('GET', 'tasklists')).data).toMatchObject({
			activeId: LIST,
			chosenId: null,
			fileCount: 1,
			problems: [],
			taskLists: [{ id: LIST, taskCount: 1, openCount: 1 }],
		})
		// Older clients must not see lists.
		expect((await request('GET', 'timetables')).data).toMatchObject({ activeId: null, fileCount: 1, timetables: [], problems: [] })

		const changed = await saveList(list({ tasks: [task({ completedAt: '2026-12-18T10:00:00Z' })] }), data.etag)
		expect(changed.status).toBe(200)
		expect((await saveList(list(), data.etag)).status).toBe(412)
		expect((await request('DELETE', `tasklists/${LIST}`, { headers: { 'If-Match': `"${changed.data.etag}"` } })).status).toBe(200)
		expect((await request('GET', `tasklists/${LIST}`)).status).toBe(404)
	})

	it('shows the list for today in widgets, unless the user pins one with another name', async () => {
		const [today, other] = ['3f2a9c1e-0b1d-4c5e-8f00-0000000000ab', '3f2a9c1e-0b1d-4c5e-8f00-0000000000ac']
		const shown = async (day) => (await request('GET', `tasklists/active?today=${day}`)).data.taskList.id
		const pin = async (id) => expect((await request('PUT', 'tasklists/active', { body: { id } })).status).toBe(200)
		const follow = async (followsToday) => expect(await request('PUT', 'tasklists/settings', { body: { followsToday } }))
			.toMatchObject({ status: 200, data: { followsToday } })
		await saveList(list({ name: '16 de diciembre de 2026' }))
		await saveList(list({ id: other, name: 'Compras', createdAt: '2026-12-18T08:00:00Z' }))
		expect(await shown('2026-12-17')).toBe(other)
		await pin(LIST)
		expect(await shown('2026-12-17')).toBe(LIST)

		const { data: { etag } } = await saveList(list({ id: today, name: 'Otra' }))
		expect(await shown('2026-12-17')).toBe(LIST)
		await saveList(list({ id: today, name: '17 de diciembre de 2026 (2)' }), etag)
		expect(await shown('2026-12-17')).toBe(today)
		expect(await shown('2026-12-16')).toBe(LIST)
		expect((await request('GET', 'tasklists?today=2026-12-17')).data)
			.toMatchObject({ activeId: today, chosenId: LIST, followsToday: true })

		await pin(other)
		expect(await shown('2026-12-17')).toBe(other)
		try {
			await follow(false)
			await pin(LIST)
			expect(await shown('2026-12-17')).toBe(LIST)
			expect((await request('GET', 'tasklists')).data).toMatchObject({ activeId: LIST, followsToday: false })
		} finally {
			await follow(true)
		}
		await pin(null)
		expect((await request('GET', 'tasklists')).data.chosenId).toBe(null)
	}, 30000)

	it('explains what is wrong', async () => {
		expect((await saveList(list({ tasks: [task({ title: '' })] }))).data).toMatchObject({ error: 'invalid_task_list', field: 'tasks[0].title' })
	})
})

describe('CalDAV', () => {
	beforeEach(() => request('PUT', 'tasklists/settings', { body: { caldav: true } }))
	afterAll(() => request('PUT', 'tasklists/settings', { body: { caldav: false } }))

	it('is off unless the user turns it on', async () => {
		await saveList(list())
		expect((await request('PUT', 'tasklists/settings', { body: { caldav: false } })).data)
			.toEqual({ followsToday: true, caldav: false })
		expect((await request('GET', 'tasklists')).data.caldav).toBe(false)
		const response = await caldav('PROPFIND', calendars, { Depth: '1' }, PROPFIND)
		expect(await response.text()).not.toContain(LIST)
		expect((await caldav('GET', `${calendar}/${TASK}.ics`)).status).toBe(404)

		expect((await request('PUT', 'tasklists/settings', { body: { caldav: true } })).data)
			.toEqual({ followsToday: true, caldav: true })
		expect(await (await caldav('PROPFIND', calendars, { Depth: '1' }, PROPFIND)).text()).toContain(LIST)
	})

	it('shows lists next to the other calendars', async () => {
		await saveList(list())
		const response = await caldav('PROPFIND', calendars, { Depth: '1' }, PROPFIND)
		expect(response.status).toBe(207)
		const entry = (await response.text()).split('<d:response>').find((text) => text.includes(LIST))
		expect(entry).toContain('<d:displayname>2026-12-17</d:displayname>')
		expect(entry).toContain('<cal:comp name="VTODO"/>')
		expect(entry).toContain('<d:write/>')
		expect(entry).toContain((await getList()).etag)
	})

	it('reads tasks', async () => {
		await saveList(list({ tasks: [task({ completedAt: '2026-12-18T10:00:00Z', notes: 'a\nb' })] }))
		const response = await caldav('GET', `${calendar}/${TASK}.ics`)
		const text = await response.text()
		for (const line of [`UID:${TASK}`, 'SUMMARY:Comprar leche', 'DESCRIPTION:a\\nb', 'DUE;VALUE=DATE:20261218', 'STATUS:COMPLETED', 'COMPLETED:20261218T100000Z']) {
			expect(text).toContain(`${line}\r\n`)
		}
		expect((await caldav('GET', `${calendar}/${TASK}.ics`)).headers.get('etag')).toBe(response.headers.get('etag'))
	})

	it('finds open tasks', async () => {
		const other = '3f2a9c1e-0b1d-4c5e-8f00-0000000000bc'
		await saveList(list({ tasks: [task(), task({ id: other, completedAt: '2026-12-18T10:00:00Z' })] }))
		const response = await caldav('REPORT', calendar, { Depth: '1', 'Content-Type': 'application/xml' }, `<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
			<d:prop><d:getetag/><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VTODO">
			<c:prop-filter name="COMPLETED"><c:is-not-defined/></c:prop-filter></c:comp-filter></c:comp-filter></c:filter></c:calendar-query>`)
		const text = await response.text()
		expect(text).toContain(TASK)
		expect(text).not.toContain(other)
	})

	it('keeps what the app does not know', async () => {
		await saveList(list({ tasks: [] }))
		const path = `${calendar}/ABC-1.ics`
		const data = ics('UID:not-a-uuid', 'DTSTAMP:20261217T100000Z', 'SUMMARY:Llamar', 'PRIORITY:1', 'DUE:20261219T180000Z', 'X-APPLE-SORT-ORDER:5')
		const created = await caldav('PUT', path, { ...ICS, 'If-None-Match': '*' }, data)
		expect(created.status).toBe(201)

		const { etag, taskList } = await getList()
		expect(taskList.tasks).toMatchObject([{ title: 'Llamar', due: '2026-12-19', completedAt: null, caldav: { name: 'ABC-1.ics' } }])
		const before = await caldav('GET', path)
		expect(await before.text()).toBe(data)

		taskList.tasks[0].completedAt = '2026-12-18T10:00:00Z'
		expect((await saveList(taskList, etag)).status).toBe(200)
		const after = await caldav('GET', path)
		const text = await after.text()
		expect(after.headers.get('etag')).not.toBe(before.headers.get('etag'))
		for (const line of ['UID:not-a-uuid', 'PRIORITY:1', 'DUE:20261219T180000Z', 'X-APPLE-SORT-ORDER:5', 'STATUS:COMPLETED']) {
			expect(text).toContain(line)
		}
	})

	it('keeps the order in step with other apps', async () => {
		const ids = ['1', '2', '3', '4'].map((digit) => `3f2a9c1e-0b1d-4c5e-8f00-00000000001${digit}`)
		const path = (id) => `${calendar}/${id}.ics`
		const read = async (id) => {
			const response = await caldav('GET', path(id))
			return { etag: response.headers.get('etag'), text: await response.text() }
		}
		const order = ({ text }) => Number(/X-APPLE-SORT-ORDER:(\d+)/.exec(text)[1])
		const shown = async () => (await getList()).taskList.tasks.map(({ id }) => ids.indexOf(id) + 1).join('')
		const { data } = await saveList(list({ tasks: ids.map((id) => ({ ...task({ id }), caldavOrder: undefined })) }))
		const before = await Promise.all(ids.map(read))

		// A client that does not know the numbers moves the last task to the second place.
		const [a, b, c, d] = data.taskList.tasks.map((item) => ({ ...item, caldavOrder: undefined }))
		expect((await saveList({ ...data.taskList, tasks: [a, d, b, c] }, data.etag)).status).toBe(200)
		const after = await Promise.all(ids.map(read))
		expect(after.map(({ etag }, index) => etag === before[index].etag)).toEqual([true, true, true, false])
		expect(order(after[3])).toBeGreaterThan(order(after[0]))
		expect(order(after[3])).toBeLessThan(order(after[1]))

		// Nextcloud Tasks moves the third one above the first one.
		const put = (id, { etag, text }, number) => caldav('PUT', path(id), { ...ICS, 'If-Match': etag }, text.replace(/(X-APPLE-SORT-ORDER:)\d+/, `$1${number}`))
		expect((await put(ids[2], after[2], order(after[0]) - 1)).status).toBe(204)
		expect(await shown()).toBe('3142')
		// Where there is no room, it also moves the next one. Its version must not have changed by then.
		expect((await put(ids[1], after[1], order(after[0]))).status).toBe(204)
		expect((await put(ids[0], after[0], order(after[0]) + 1)).status).toBe(204)
		expect(await shown()).toBe('3214')
		// Another change does not move a task.
		const { etag, text } = await read(ids[1])
		expect((await caldav('PUT', path(ids[1]), { ...ICS, 'If-Match': etag }, text.replace('Comprar leche', 'Pan'))).status).toBe(204)
		expect(await shown()).toBe('3214')
	}, 30000)

	it('changes and deletes tasks, but not a newer version', async () => {
		await saveList(list())
		const path = `${calendar}/${TASK}.ics`
		const old = (await caldav('GET', path)).headers.get('etag')
		const done = ics(`UID:${TASK}`, 'DTSTAMP:20261217T100000Z', 'SUMMARY:Leche', 'STATUS:COMPLETED', 'COMPLETED:20261218T100000Z')
		expect((await caldav('PUT', path, { ...ICS, 'If-Match': old }, done)).status).toBe(204)
		expect((await getList()).taskList.tasks).toMatchObject([{ id: TASK, title: 'Leche', due: null, completedAt: '2026-12-18T10:00:00Z' }])
		expect((await caldav('PUT', path, { ...ICS, 'If-Match': old }, done)).status).toBe(412)
		expect((await caldav('DELETE', path)).status).toBe(204)
		expect((await getList()).taskList.tasks).toEqual([])
		expect((await caldav('GET', path)).status).toBe(404)
	})

	it('renames and deletes lists, and refuses events', async () => {
		await saveList(list())
		await caldav('PROPPATCH', calendar, {}, '<d:propertyupdate xmlns:d="DAV:"><d:set><d:prop><d:displayname>Casa</d:displayname></d:prop></d:set></d:propertyupdate>')
		expect((await getList()).taskList.name).toBe('Casa')
		const event = ics('UID:x').replaceAll('VTODO', 'VEVENT')
		expect((await caldav('PUT', `${calendar}/x.ics`, ICS, event)).status).toBeGreaterThanOrEqual(400)
		expect((await caldav('DELETE', calendar)).status).toBe(204)
		expect((await request('GET', `tasklists/${LIST}`)).status).toBe(404)
	})

	it('saves changes to different tasks at the same time', async () => {
		await saveList(list({ tasks: [] }))
		const results = await Promise.all(Array.from({ length: 4 }, (_, index) => caldav('PUT', `${calendar}/t${index}.ics`, ICS, ics(`UID:t${index}`, 'DTSTAMP:20261217T100000Z', `SUMMARY:T${index}`))))
		expect(results.map(({ status }) => status)).toEqual([201, 201, 201, 201])
		expect((await getList()).taskList.tasks).toHaveLength(4)
	})
})
