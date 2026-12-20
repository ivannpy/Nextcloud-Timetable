// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import { localDay } from '../utils/tasks.js'

const url = (path, parameters) => generateOcsUrl(`apps/timetable/api/v1/${path}`, parameters)

const data = (response) => response.data.ocs.data

/**
 * @param {Error} error - Error of a request
 * @return {string|undefined} The error code of the API, such as `conflict`
 */
export const errorCode = (error) => error?.response?.data?.ocs?.data?.error

/**
 * The requests for one kind of document. They all work in the same way.
 *
 * @param {string} path - Where the API has them, such as `timetables`
 * @param {string} listKey - Key of the list in the answer
 * @param {string} key - Key of a document in requests and answers
 * @param {string} activePath - Where the API has the one that widgets show
 */
function resource(path, listKey, key, activePath) {
	const stored = (response) => {
		const { etag, modifiedAt, [key]: document } = data(response)
		return { etag, modifiedAt, document }
	}
	const documentUrl = (id) => url(`${path}/{id}`, { id })

	return {
		/**
		 * @return {Promise<{activeId: ?string, chosenId: ?string, followsToday: ?boolean, items: object[], problems: object[]}>}
		 */
		async list() {
			// The day decides which list widgets show. The time zone of the user on the server can be another one.
			const { [listKey]: items, ...rest } = data(await axios.get(url(path), { params: { today: localDay(new Date()) } }))
			return { ...rest, items }
		},

		/**
		 * @param {string} id - ID of the document
		 * @return {Promise<{etag: string, modifiedAt: number, document: object}>}
		 */
		async fetch(id) {
			return stored(await axios.get(documentUrl(id)))
		},

		/**
		 * @param {object} document - The new document
		 * @return {Promise<{etag: string, modifiedAt: number, document: object}>}
		 */
		async create(document) {
			return stored(await axios.put(documentUrl(document.id), { [key]: document }, {
				headers: { 'If-None-Match': '*' },
			}))
		},

		/**
		 * @param {object} document - The changed document
		 * @param {string} etag - ETag of the version that the change is based on
		 * @return {Promise<{etag: string, modifiedAt: number, document: object}>}
		 */
		async update(document, etag) {
			return stored(await axios.put(documentUrl(document.id), { [key]: document }, {
				headers: { 'If-Match': `"${etag}"` },
			}))
		},

		/**
		 * @param {string} id - ID of the document
		 * @param {string} etag - ETag of the version to delete
		 */
		async remove(id, etag) {
			await axios.delete(documentUrl(id), {
				headers: { 'If-Match': `"${etag}"` },
			})
		},

		/**
		 * @param {?string} id - ID of the document that widgets show. Lists also accept null for none
		 */
		async setActive(id) {
			await axios.put(url(activePath), { id })
		},
	}
}

export const timetables = resource('timetables', 'timetables', 'timetable', 'active')
export const taskLists = resource('tasklists', 'taskLists', 'taskList', 'tasklists/active')

/**
 * @param {{followsToday?: boolean, caldav?: boolean}} settings - The settings of the lists to change
 */
export async function setListSettings(settings) {
	await axios.put(url('tasklists/settings'), settings)
}
