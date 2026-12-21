// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { computed, reactive, readonly } from 'vue'
import * as api from './services/api.js'
import { LIST_ORDERS, TIMETABLE_ORDERS } from './utils/order.js'
import { readSetting, writeSetting } from './utils/settings.js'

/**
 * The documents of one kind, with one of them open.
 *
 * @param {object} requests - The requests of the API for this kind
 * @param {(document: object) => object} summarize - What the list has to know about a document
 * @param {{[name: string]: (a: object, b: object) => number}} orders - The orders to choose from. The first one is the default
 * @param {string} orderKey - Under which name the browser remembers the order
 * @return {object} The state, which is read-only, and the functions that change it
 */
function createStore(requests, summarize, orders, orderKey) {
	const savedOrder = readSetting(orderKey, null)
	const state = reactive({
		/** Whether the list was loaded at least once */
		ready: false,
		/** Whether the list could not be loaded */
		failed: false,
		/** ID of the one that widgets show */
		activeId: null,
		/** Only for lists: ID of the one that the user chose for widgets, and whether the one for today replaces it */
		chosenId: null,
		followsToday: true,
		/** Only for lists: whether they are also calendars over CalDAV */
		caldav: false,
		/** Name of the order of the items */
		order: Object.hasOwn(orders, savedOrder ?? '') ? savedOrder : Object.keys(orders)[0],
		items: [],
		problems: [],
		/** The open document with its ETag, or null */
		current: null,
	})

	const sort = (items) => items.toSorted(orders[state.order])

	/** Counts the requests to open a document, so that a slow response can not win over a newer one. */
	let openRequest = 0

	/**
	 * @param {object} stored - A document as the API returns it
	 */
	function remember(stored) {
		const { etag, modifiedAt, document } = stored
		const { id } = document
		const summary = { ...summarize(document), etag, modifiedAt }
		const others = state.items.filter((other) => other.id !== id)
		state.items = sort([...others, summary])
		if (state.current?.document.id === id) {
			// A request that started earlier must not bring back the old version.
			openRequest++
			state.current = { etag, document }
		}
	}

	/**
	 * Opens a document.
	 *
	 * @param {?string} id - ID of the document, or null to open none
	 */
	async function open(id) {
		const request = ++openRequest
		if (id === null) {
			state.current = null
			return
		}
		const { etag, document } = await requests.fetch(id)
		if (request === openRequest) {
			state.current = { etag, document }
		}
	}

	/**
	 * Loads the list and, if it changed, the open document.
	 *
	 * @param {?string} preferredId - Document to open if none is open yet
	 */
	async function refresh(preferredId = null) {
		try {
			await load(preferredId)
			Object.assign(state, { ready: true, failed: false })
		} catch (error) {
			state.failed = !state.ready
			throw error
		}
	}

	/**
	 * @param {?string} preferredId - Document to open if none is open yet
	 */
	async function load(preferredId) {
		const { activeId, chosenId = null, followsToday = true, caldav = false, items, problems } = await requests.list()
		Object.assign(state, { activeId, chosenId, followsToday, caldav, items: sort(items), problems })

		const find = (id) => state.items.find((document) => document.id === id)
		const wanted = find(state.current?.document.id) ?? find(preferredId) ?? find(state.activeId) ?? state.items[0]
		if (wanted?.id !== state.current?.document.id || wanted?.etag !== state.current?.etag) {
			await open(wanted?.id ?? null)
		}
	}

	/**
	 * Adds a document and opens it.
	 *
	 * @param {object} document - The new document
	 * @param {{open: boolean}} options - Whether to open it
	 */
	async function create(document, { open: opens = true } = {}) {
		try {
			const stored = await requests.create(document)
			if (opens) {
				openRequest++
				state.current = { etag: stored.etag, document: stored.document }
			}
			remember(stored)
		} catch (error) {
			if (api.errorCode(error) !== 'conflict') {
				throw error
			}
			// The ID is new, so an earlier attempt worked and only its answer got lost.
			await update(document.id, () => document)
			if (opens) {
				await open(document.id)
			}
		}
		state.activeId ??= document.id
	}

	/**
	 * Changes a document.
	 *
	 * If another device changed it in the meantime, the change is applied to the
	 * new version. If another device is busy with it, this waits for a moment.
	 *
	 * @param {string} id - ID of the document
	 * @param {(document: object) => object} change - Returns the changed document
	 * @return {Promise<{before: object, after: object}>} The versions before and after, to undo the change
	 */
	async function update(id, change) {
		let base = state.current?.document.id === id ? state.current : await requests.fetch(id)
		for (let attempt = 1; ; attempt++) {
			try {
				const stored = await requests.update(change(base.document), base.etag)
				remember(stored)
				return { before: base.document, after: stored.document }
			} catch (error) {
				const code = api.errorCode(error)
				if (!['conflict', 'locked'].includes(code) || attempt === 3) {
					throw error
				}
				if (code === 'locked') {
					await new Promise((resolve) => setTimeout(resolve, attempt * 300))
				} else {
					base = await requests.fetch(id)
				}
			}
		}
	}

	/**
	 * Deletes the version of the document that the user sees.
	 *
	 * @param {string} id - ID of the document
	 */
	async function remove(id) {
		const summary = state.items.find((document) => document.id === id)
		if (summary) {
			await requests.remove(id, summary.etag)
		}
		state.items = state.items.filter((document) => document.id !== id)
		if (state.current?.document.id === id) {
			await open(null)
		}
		// The document is gone already, whether or not this works.
		await refresh().catch(() => {})
	}

	return {
		state: readonly(state),
		document: computed(() => state.current?.document ?? null),
		open,
		refresh,
		create,
		update,
		remove,

		/**
		 * @param {string} order - Name of the new order
		 */
		setOrder(order) {
			state.order = order
			state.items = sort(state.items)
			writeSetting(orderKey, order)
		},

		/**
		 * @param {?string} id - ID of the document for widgets, or null for none
		 */
		async setActive(id) {
			await requests.setActive(id)
			Object.assign(state, { activeId: id ?? state.activeId, chosenId: id })
		},

		/**
		 * @param {boolean} followsToday - Whether widgets switch to the list of the day
		 */
		async setFollowsToday(followsToday) {
			await api.setListSettings({ followsToday })
			state.followsToday = followsToday
		},

		/**
		 * @param {boolean} caldav - Whether the lists are also calendars over CalDAV
		 */
		async setCalDav(caldav) {
			await api.setListSettings({ caldav })
			state.caldav = caldav
		},
	}
}

const timetables = createStore(
	api.timetables,
	({ id, name, startDate, endDate, archived }) => ({ id, name, startDate, endDate, archived: archived === true }),
	TIMETABLE_ORDERS,
	'timetable-order',
)

const taskLists = createStore(
	api.taskLists,
	({ id, name, createdAt, tasks, archived }) => ({
		id,
		name,
		createdAt,
		archived: archived === true,
		taskCount: tasks.length,
		openCount: tasks.filter(({ completedAt }) => completedAt === null).length,
	}),
	LIST_ORDERS,
	'list-order',
)

/**
 * @return {{timetables: object, taskLists: object}} The stores
 */
export function useStores() {
	return { timetables, taskLists }
}
