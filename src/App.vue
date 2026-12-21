<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { mdiArchiveArrowDown, mdiArchiveArrowUp, mdiArchiveOutline, mdiCalendarClock, mdiCalendarPlus, mdiCheckboxMarkedOutline, mdiCheckCircle, mdiCog, mdiContentCopy, mdiDelete, mdiFormatListChecks, mdiPencil, mdiPin, mdiPinOff, mdiPlus, mdiRedo, mdiSort, mdiUndo } from '@mdi/js'
import { getCapabilities } from '@nextcloud/capabilities'
import { showError, showInfo, showUndo } from '@nextcloud/dialogs/toast'
import { translate as t } from '@nextcloud/l10n'
import { useIsDarkTheme } from '@nextcloud/vue/composables/useIsDarkTheme'
import { useIsMobile } from '@nextcloud/vue/composables/useIsMobile'
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ActivityDialog from './components/ActivityDialog.vue'
import SettingsDialog from './components/SettingsDialog.vue'
import TaskDialog from './components/TaskDialog.vue'
import TaskList from './components/TaskList.vue'
import TimetableDialog from './components/TimetableDialog.vue'
import WeekGrid from './components/WeekGrid.vue'
import logger from './logger.js'
import { errorCode, timetables as timetableRequests } from './services/api.js'
import { useStores } from './store.js'
import { nextColor } from './utils/color.js'
import { applyEdit, copyTimetable, createActivity, createSession, createTimetable, freeName, MAX_ACTIVITIES, MAX_FILES, moveSession, putActivity, removeActivity, sortSessions } from './utils/document.js'
import { mergeTaskList, mergeTimetable } from './utils/merge.js'
import { LIST_ORDERS, listForDay, namedDay, TIMETABLE_ORDERS } from './utils/order.js'
import { readSetting, writeSetting } from './utils/settings.js'
import { applyMoves, completeTask, createTask, createTaskList, dateName, dayAfter, formatDay, MAX_TASKS, movesBack, noonOf, postponeTasks, putTask, removeTasks, timestamp } from './utils/tasks.js'
import { themeVariables } from './utils/theme.js'
import { dayName, defaultFirstDay, formatTime, isoDay } from './utils/time.js'

const { timetables: store, taskLists: listStore } = useStores()
const { state, document: timetable } = store
const { state: listState, document: taskList } = listStore

/** Whether everything was loaded at least once */
const ready = computed(() => state.ready && listState.ready)
const failed = computed(() => !ready.value && (state.failed || listState.failed))
const problems = computed(() => [...state.problems, ...listState.problems])

/** What the user looked at last: `timetable` or `list` */
const wanted = ref('timetable')
/** What is on the page. If there is none of the wanted kind, the other one is better than nothing. */
const shown = computed(() => {
	const has = { timetable: timetable.value !== null, list: taskList.value !== null }
	if (has[wanted.value]) {
		return wanted.value
	}
	return ['timetable', 'list'].find((kind) => has[kind]) ?? null
})
const shownDocument = computed(() => ({ timetable: timetable.value, list: taskList.value })[shown.value] ?? null)

/*
 * The slots of NcAppNavigationItem keep the variables of v-for from when they were
 * first shown, so what can change has to be looked up there.
 */
const openCount = (id) => listState.items.find((list) => list.id === id)?.openCount ?? 0
const nameOf = ({ items }, id) => items.find((document) => document.id === id)?.name

/** What the groups of the navigation show. Archived ones have their own group, with both kinds. */
const timetableItems = computed(() => state.items.filter(({ archived }) => !archived))
const listItems = computed(() => listState.items.filter(({ archived }) => !archived))
const archivedItems = computed(() => [
	...state.items.filter(({ archived }) => archived).map((item) => ({ ...item, isList: false })),
	...listState.items.filter(({ archived }) => archived).map((item) => ({ ...item, isList: true })),
])

/** The groups of the navigation that the user closed */
const closedGroups = ref(readSetting('closed-groups', []))

/** What the user can sort the groups by */
const orderNames = {
	date: t('timetable', 'By date'),
	name: t('timetable', 'By name'),
	modified: t('timetable', 'Last changed first'),
}

/** For texts that are not used as HTML: they would show `&lt;` otherwise. */
const PLAIN = { escape: false, sanitize: false }

const isMobile = useIsMobile()

const isDark = useIsDarkTheme()
/* On the body, because dialogs and menus are not inside of the app. */
watch(() => themeVariables(isDark.value), (variables) => {
	for (const [name, value] of Object.entries(variables)) {
		if (value === null) {
			document.body.style.removeProperty(name)
		} else {
			document.body.style.setProperty(name, value)
		}
	}
}, { immediate: true })

/** Administrators can turn the trash bin off. */
const hasTrashBin = getCapabilities().files?.undelete === true

const saving = ref(false)
/** Why the timetables could not be loaded */
const loadError = ref('')
/** The open dialog: null or {type, …} */
const dialog = ref(null)

/** Changes to lists that are not saved yet. They are shown at once. */
const listChanges = shallowRef([])
const shownList = computed(() => listChanges.value
	.filter(({ listId }) => listId === taskList.value.id)
	.reduce((result, { change }) => change(result), taskList.value))

/** Moves that are not saved yet. They are shown at once, so that the block does not jump back. */
const moves = shallowRef([])
const shownTimetable = computed(() => moves.value
	.filter(({ timetableId }) => timetableId === timetable.value.id)
	.reduce((result, { sessionId, to }) => moveSession(result, sessionId, to), timetable.value))

const hasActivities = computed(() => timetable.value?.activities.length > 0)

/**
 * @param {Error} error - The error of an operation
 * @return {string} What the user should know about it
 */
function describe(error) {
	const messages = {
		conflict: t('timetable', 'It was changed on another device. Please try again.'),
		folder_blocked: t('timetable', 'A file named ".Timetable" is in the way of the folder that the app needs. Please rename it.'),
		folder_encrypted: t('timetable', 'The ".Timetable" folder is end-to-end encrypted, which this app does not support. Please rename it to use a new one.'),
		folder_shared: t('timetable', 'The ".Timetable" folder belongs to someone who shared it with you. Please rename it to use your own.'),
		invalid_timetable: t('timetable', 'The timetable has too many activities, or a value is not valid.'),
		invalid_task_list: t('timetable', 'The list has too many tasks, or a value is not valid.'),
		limit_reached: t('timetable', 'It is too large, or there are too many timetables and lists.'),
		locked: t('timetable', 'Another device is saving right now. Please try again.'),
		not_found: t('timetable', 'It no longer exists.'),
		not_permitted: t('timetable', 'The ".Timetable" folder can not be accessed or changed.'),
		not_saved: t('timetable', 'It could not be saved. Your storage may be full.'),
		unavailable: t('timetable', 'Some files can not be read right now. Please try again later.'),
	}
	const tooMany = error?.response?.status === 429
		? t('timetable', 'Too many changes in a short time. Please wait a minute.')
		: undefined
	return messages[errorCode(error)] ?? tooMany ?? t('timetable', 'Could not reach the server. Please try again.')
}

/**
 * @param {Error} error - The error to explain to the user
 */
function explain(error) {
	logger.error('An operation failed', { error })
	showError(describe(error))
}

/**
 * Runs an operation and tells the user if it fails.
 *
 * @param {() => Promise<void>} operation - What to do
 * @return {Promise<boolean>} Whether it worked
 */
async function attempt(operation) {
	saving.value = true
	try {
		await operation()
		return true
	} catch (error) {
		explain(error)
		if (['conflict', 'not_found'].includes(errorCode(error))) {
			refresh().catch(() => {})
		}
		return false
	} finally {
		saving.value = false
	}
}

/**
 * Runs an operation and closes the dialog if it works. Otherwise the dialog
 * stays open, so that the user does not lose what they typed.
 *
 * @param {() => Promise<void>} operation - What to do
 * @return {Promise<boolean>} Whether it worked
 */
async function attemptAndClose(operation) {
	const opened = dialog.value
	const worked = await attempt(operation)
	if (worked && dialog.value === opened) {
		dialog.value = null
	}
	return worked
}

/*
 * Undo, as in the Apple clients: every change to the content of a timetable or a list can be taken
 * back, and then done again. Creating, deleting and archiving whole timetables and lists can not.
 * An entry has a name and steps. A step is undone by `run`, which returns the step that redoes it.
 * Undo takes back only that change, not what happened after it, also on other devices.
 */

/** What can be undone, the newest one last */
const undoStack = shallowRef([])
/** What was undone and can be done again, the newest one last */
const redoStack = shallowRef([])
const MAX_UNDO = 50
/** Whether an undo or a redo is running, so that a second key press does not start another one */
const undoing = ref(false)

const isSame = (a, b) => JSON.stringify(a) === JSON.stringify(b)

/**
 * Saves a change to a timetable, or to a list that is not the open one.
 *
 * @param {boolean} isList - Whether it is a list
 * @param {string} id - Its ID
 * @param {(document: object) => object} change - Returns the changed document
 * @return {Promise<?{before: object, after: object}>} The versions before and after, or null if it failed
 */
async function saveChange(isList, id, change) {
	if (isList) {
		return changeList(id, change)
	}
	let result = null
	const worked = await attempt(async () => {
		result = await store.update(id, change)
	})
	return worked ? result : null
}

/**
 * @param {boolean} isList - Whether it is a list
 * @param {string} id - Its ID
 * @param {{before: object, after: object}} change - The change to take back
 * @return {object} The step that takes it back
 */
function revertStep(isList, id, { before, after }) {
	const merge = isList ? mergeTaskList : mergeTimetable
	return {
		async run() {
			const result = await saveChange(isList, id, (current) => merge(before, current, after))
			return result && revertStep(isList, id, result)
		},
	}
}

/**
 * The move back is a move too, so that it also works after a change of another device.
 *
 * @param {string} listId - ID of the list
 * @param {{id: string, place: object}[]} moves - Moves of tasks, in this order
 * @return {object} The step that makes them
 */
function moveStep(listId, moves) {
	return {
		async run() {
			const result = await changeList(listId, (list) => applyMoves(list, moves))
			return result && moveStep(listId, movesBack(result.before, moves))
		},
	}
}

/**
 * Remembers a change that the user made, so that they can undo it.
 *
 * @param {string} name - What the user did, such as "Add task"
 * @param {Array<?object>} steps - Steps that undo it, in the order in which it was done
 * @return {?object} The entry, or null if nothing changed
 */
function record(name, steps) {
	const done = steps.filter(Boolean)
	if (done.length === 0) {
		return null
	}
	const entry = { name, steps: done }
	undoStack.value = [...undoStack.value, entry].slice(-MAX_UNDO)
	redoStack.value = []
	return entry
}

/**
 * @param {boolean} isList - Whether it is a list
 * @param {string} id - Its ID
 * @param {?{before: object, after: object}} change - A change that was saved, or null
 * @return {?object} The step that takes it back, or null if there is nothing to take back
 */
const changeStep = (isList, id, change) => change && !isSame(change.before, change.after) ? revertStep(isList, id, change) : null

/**
 * Runs the steps of an entry backwards and returns the entry that does it again.
 *
 * @param {object} entry - The entry
 * @return {Promise<?object>} The opposite entry, or null if nothing could be done
 */
async function runEntry(entry) {
	const opposite = []
	for (const step of entry.steps.toReversed()) {
		const back = await step.run()
		if (back === null) {
			break
		}
		opposite.unshift(back)
	}
	return opposite.length ? { name: entry.name, steps: opposite } : null
}

/**
 * Takes back a change, also one that is not the last one, such as from the notice of a deletion.
 *
 * @param {object} entry - The change, from the stack of undo
 */
async function undoEntry(entry) {
	if (undoing.value || !undoStack.value.includes(entry)) {
		return
	}
	undoing.value = true
	undoStack.value = undoStack.value.filter((other) => other !== entry)
	try {
		const opposite = await runEntry(entry)
		if (opposite) {
			redoStack.value = [...redoStack.value, opposite]
		}
		await updateShownList()
	} finally {
		undoing.value = false
	}
}

/** The buttons next to the title */
const undoButtons = computed(() => [
	{ key: 'undo', icon: mdiUndo, label: t('timetable', 'Undo'), action: undo, entry: undoStack.value.at(-1) },
	{ key: 'redo', icon: mdiRedo, label: t('timetable', 'Redo'), action: redo, entry: redoStack.value.at(-1) },
])

/**
 * Takes back the last change.
 */
function undo() {
	const entry = undoStack.value.at(-1)
	if (entry) {
		undoEntry(entry)
	}
}

/**
 * Does again what was undone last.
 */
async function redo() {
	const entry = redoStack.value.at(-1)
	if (!entry || undoing.value) {
		return
	}
	undoing.value = true
	redoStack.value = redoStack.value.slice(0, -1)
	try {
		const opposite = await runEntry(entry)
		if (opposite) {
			undoStack.value = [...undoStack.value, opposite].slice(-MAX_UNDO)
		}
		await updateShownList()
	} finally {
		undoing.value = false
	}
}

/**
 * Ctrl+Z and Ctrl+Shift+Z (Cmd on a Mac), or Ctrl+Y. Text fields keep their own undo.
 *
 * @param {KeyboardEvent} event - The key
 */
function onUndoKey(event) {
	const key = event.key.toLowerCase()
	if (!(event.ctrlKey || event.metaKey) || event.altKey || !['z', 'y'].includes(key) || dialog.value !== null) {
		return
	}
	const target = event.target
	if (target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) {
		return
	}
	event.preventDefault()
	if (key === 'z' && !event.shiftKey) {
		undo()
	} else {
		redo()
	}
}

/**
 * @param {object} session - Where the new activity starts
 */
function addActivity(session = {}) {
	const { activities, days } = timetable.value
	if (activities.length >= MAX_ACTIVITIES) {
		showError(t('timetable', 'A timetable can have up to {count} activities.', { count: MAX_ACTIVITIES }))
		return
	}
	const today = isoDay(new Date())
	const day = days.includes(today) ? today : days[0]
	dialog.value = {
		type: 'activity',
		isNew: true,
		timetableId: timetable.value.id,
		item: createActivity({
			color: nextColor(activities),
			sessions: [createSession({ day, ...session })],
		}),
	}
}

/**
 * @param {object} item - The activity to edit
 */
function editActivity(item) {
	// Dragging changes the days but not the order of the sessions.
	dialog.value = {
		type: 'activity',
		isNew: false,
		timetableId: timetable.value.id,
		item: sortSessions(item, timetable.value.firstDay),
	}
}

/**
 * @param {object} item - The activity to save
 */
function saveActivity(item) {
	const { timetableId, item: before, isNew } = dialog.value
	let change = null
	attemptAndClose(async () => {
		change = await store.update(timetableId, (current) => {
			const newest = current.activities.find(({ id }) => id === item.id)
			return putActivity(current, newest ? applyEdit(newest, before, item) : item)
		})
		record(isNew ? t('timetable', 'Add activity') : t('timetable', 'Edit activity'), [changeStep(false, timetableId, change)])
	})
}

/**
 * Deletes the activity of the dialog and offers to bring it back.
 */
async function deleteActivity() {
	const { timetableId, item } = dialog.value
	let entry = null
	const worked = await attemptAndClose(async () => {
		const change = await store.update(timetableId, (current) => removeActivity(current, item.id))
		entry = record(t('timetable', 'Delete activity'), [changeStep(false, timetableId, change)])
	})
	if (worked && entry) {
		showUndo(t('timetable', '"{name}" was deleted', { name: item.name }, PLAIN), () => undoEntry(entry))
	}
}

/**
 * @param {string} timetableId - ID of the timetable
 * @param {string} sessionId - ID of the session
 * @param {{day: number, start: string}} to - Where the session goes
 * @return {Promise<?{before: object, after: object}>} The versions before and after, or null if it failed
 */
async function move(timetableId, sessionId, to) {
	const pending = { timetableId, sessionId, to }
	moves.value = [...moves.value, pending]
	const change = await saveChange(false, timetableId, (current) => moveSession(current, sessionId, to))
	moves.value = moves.value.filter((other) => other !== pending)
	return change
}

let undoToast
/**
 * Moves a block that was dragged and offers to bring it back.
 *
 * @param {{item: object, session: object}} block - The block
 * @param {{day: number, start: string}} to - Where it was dropped
 */
async function moveBlock({ item, session }, to) {
	const { id } = timetable.value
	undoToast?.hideToast()
	const entry = record(t('timetable', 'Move activity'), [changeStep(false, id, await move(id, session.id, to))])
	if (entry) {
		undoToast?.hideToast()
		undoToast = showUndo(
			t('timetable', '"{name}" was moved to {day}, {time}', { name: item.name, day: dayName(to.day), time: formatTime(to.start) }, PLAIN),
			() => undoEntry(entry),
		)
	}
}

/**
 * @param {string} group - The group to open or close
 * @param {boolean} isOpen - Whether it is open now
 */
function toggleGroup(group, isOpen) {
	const others = closedGroups.value.filter((other) => other !== group)
	closedGroups.value = isOpen ? others : [...others, group]
	writeSetting('closed-groups', closedGroups.value)
}

/**
 * Archives a timetable or a list, or brings it back. It is only hidden in the navigation, on all devices.
 *
 * @param {boolean} isList - Whether it is a list
 * @param {string} id - Its ID
 * @param {boolean} archived - Whether it is archived now
 */
function setArchived(isList, id, archived) {
	attempt(() => (isList ? listStore : store).update(id, (document) => {
		const changed = { ...document, archived: true }
		if (!archived) {
			delete changed.archived
		}
		return changed
	}))
}

/**
 * Creates a list that is named after today. The user can rename it later.
 */
function addTaskList() {
	if (!hasRoom()) {
		return
	}
	const list = createTaskList({ name: dateName(new Date(), listState.items.map(({ name }) => name)) })
	attempt(async () => {
		await listStore.create(list)
		wanted.value = 'list'
		toggleGroup('lists', true)
		await updateShownList()
	})
}

/**
 * @param {string} id - ID of the list
 * @param {string} name - Its new name
 */
function renameTaskList(id, name) {
	if (name.trim() !== '') {
		attempt(async () => {
			const change = await listStore.update(id, (current) => ({ ...current, name: name.trim() }))
			record(t('timetable', 'Rename task list'), [changeStep(true, id, change)])
			await updateShownList()
		})
	}
}

/**
 * Asks the server which list widgets show, because that depends on the names of the lists.
 * What the user did is saved already, whether or not this works.
 */
async function updateShownList() {
	await listStore.refresh().catch((error) => logger.warn('Could not look for changes', { error }))
}

/**
 * @param {?string} id - ID of the list that widgets keep showing, or null for none
 */
function pinList(id) {
	attempt(async () => {
		await listStore.setActive(id)
		await updateShownList()
		if (id !== null && listState.activeId !== id) {
			showInfo(t('timetable', 'Widgets show the list for today. You can change this in the settings.'))
		}
	})
}

/**
 * @param {boolean} caldav - Whether the lists are also calendars over CalDAV
 */
function saveCalDav(caldav) {
	attempt(() => listStore.setCalDav(caldav))
}

/**
 * @param {boolean} followsToday - Whether widgets switch to the list of the day
 */
function saveFollowsToday(followsToday) {
	attempt(async () => {
		await listStore.setFollowsToday(followsToday)
		await updateShownList()
	})
}

/** The changes to lists are saved one after another, so that they do not conflict with each other. */
let listQueue = Promise.resolve()
/**
 * Shows a change to a list at once and saves it.
 *
 * @param {string} listId - ID of the list
 * @param {(list: object) => object} change - Returns the changed list
 * @return {Promise<?{before: object, after: object}>} The versions before and after, or null if it was not saved
 */
function changeList(listId, change) {
	const pending = { listId, change }
	listChanges.value = [...listChanges.value, pending]
	const saved = listQueue.then(async () => {
		let result = null
		const worked = await attempt(async () => {
			result = await listStore.update(listId, change)
		})
		listChanges.value = listChanges.value.filter((other) => other !== pending)
		return worked ? result : null
	})
	listQueue = saved
	return saved
}

/**
 * @param {string} title - Title of the new task
 */
function addTask(title) {
	if (shownList.value.tasks.length >= MAX_TASKS) {
		showError(t('timetable', 'A list can have up to {count} tasks.', { count: MAX_TASKS }))
		return
	}
	const task = createTask({ title })
	const listId = taskList.value.id
	changeList(listId, (list) => putTask(list, task))
		.then((change) => record(t('timetable', 'Add task'), [changeStep(true, listId, change)]))
}

/**
 * @param {object[]} tasks - The tasks
 * @param {boolean} isDone - Whether they are done now
 */
function setDone(tasks, isDone) {
	const completedAt = isDone ? timestamp() : null
	const listId = taskList.value.id
	const names = tasks.length === 1
		? [t('timetable', 'Complete task'), t('timetable', 'Reopen task')]
		: [t('timetable', 'Complete tasks'), t('timetable', 'Reopen tasks')]
	changeList(listId, (list) => tasks.reduce((result, { id }) => completeTask(result, id, completedAt), list))
		.then((change) => record(names[isDone ? 0 : 1], [changeStep(true, listId, change)]))
}

/**
 * Moves tasks in a way that the user can undo.
 *
 * @param {{id: string, place: {after: ?string, before: ?string}}[]} moves - Moves of tasks, in this order
 */
async function moveListTasks(moves) {
	const listId = taskList.value.id
	const change = await changeList(listId, (list) => applyMoves(list, moves))
	if (change && !isSame(change.before, change.after)) {
		record(moves.length === 1 ? t('timetable', 'Move task') : t('timetable', 'Move tasks'), [moveStep(listId, movesBack(change.before, moves))])
	}
}

/**
 * @param {object} task - The task to save
 */
function saveTask(task) {
	const { listId, task: before } = dialog.value
	attemptAndClose(async () => {
		const change = await listStore.update(listId, (list) => {
			const newest = list.tasks.find(({ id }) => id === task.id)
			return putTask(list, newest ? applyEdit(newest, before, task) : task)
		})
		record(t('timetable', 'Edit task'), [changeStep(true, listId, change)])
	})
}

/**
 * Moves open tasks to the top of the list for a later day, which is made if there is none. Only a
 * list that is named after a day can do this. Undo takes them back, also from a list that it made.
 *
 * @param {object[]} tasks - The tasks
 * @param {string} delay - One of `DELAYS`
 */
function postpone(tasks, delay) {
	const source = taskList.value
	const from = namedDay(source)
	const ids = tasks.filter(({ completedAt }) => completedAt === null).map(({ id }) => id)
	if (from === null || ids.length === 0) {
		return
	}
	const to = dayAfter(from, delay)
	const days = { from, to }
	const target = listForDay(listState.items.filter(({ id }) => id !== source.id), to)
	if (target && target.taskCount + ids.length > MAX_TASKS) {
		showError(t('timetable', 'A list can have up to {count} tasks.', { count: MAX_TASKS }))
		return
	}
	if (!target && !hasRoom()) {
		return
	}
	attempt(async () => {
		let targetId = target?.id
		if (!targetId) {
			const list = createTaskList({ name: dateName(noonOf(to), listState.items.map(({ name }) => name)) })
			await listStore.create(list, { open: false })
			targetId = list.id
		} else if (target.archived) {
			await listStore.update(targetId, (list) => {
				const changed = { ...list }
				delete changed.archived
				return changed
			})
		}
		// First the new place: if something fails in between, a task is there twice and not gone.
		const moved = shownList.value
		const added = await listStore.update(targetId, (list) => postponeTasks(moved, list, ids, days).target)
		const removed = await changeList(source.id, (list) => postponeTasks(list, list, ids, days).source)
		const entry = record(
			ids.length === 1 ? t('timetable', 'Postpone task') : t('timetable', 'Postpone tasks'),
			[changeStep(true, targetId, added), changeStep(true, source.id, removed)],
		)
		await updateShownList()
		if (entry) {
			showUndo(
				ids.length === 1
					? t('timetable', '"{name}" was postponed to {day}', { name: tasks[0].title, day: formatDay(to) }, PLAIN)
					: t('timetable', '{count} tasks were postponed to {day}', { count: ids.length, day: formatDay(to) }, PLAIN),
				() => undoEntry(entry),
			)
		}
	})
}

/**
 * Deletes tasks and offers to bring them back.
 *
 * @param {string} listId - ID of the list
 * @param {object[]} tasks - The tasks
 * @param {string} [name] - What the user did, for undo
 */
async function deleteTasks(listId, tasks, name) {
	dialog.value = null
	const ids = tasks.map(({ id }) => id)
	const change = await changeList(listId, (list) => removeTasks(list, ids))
	const entry = record(name ?? (tasks.length === 1 ? t('timetable', 'Delete task') : t('timetable', 'Delete tasks')), [changeStep(true, listId, change)])
	if (entry) {
		showUndo(
			tasks.length === 1
				? t('timetable', '"{name}" was deleted', { name: tasks[0].title }, PLAIN)
				: t('timetable', '{count} tasks were deleted', { count: tasks.length }),
			() => undoEntry(entry),
		)
	}
}

/**
 * Tells the user before they fill in a form that can not be saved.
 *
 * @return {boolean} Whether there is room for another timetable or list
 */
function hasRoom() {
	// The server also counts the files that it can not use.
	if (state.items.length + listState.items.length + problems.value.length < MAX_FILES) {
		return true
	}
	showError(t('timetable', 'You can have up to {count} timetables and lists. Delete one to make room.', { count: MAX_FILES }))
	return false
}

/**
 * Asks for the values of a new timetable.
 */
function addTimetable() {
	if (!hasRoom()) {
		return
	}
	dialog.value = { type: 'timetable', mode: 'new', timetable: createTimetable({ firstDay: defaultFirstDay() }) }
}

/**
 * @param {string} id - ID of the timetable to load into a dialog
 * @param {'edit'|'copy'} mode - What to do with it
 */
function loadDialog(id, mode) {
	if (mode === 'copy' && !hasRoom()) {
		return
	}
	attempt(async () => {
		const { document: timetable } = await timetableRequests.fetch(id)
		dialog.value = {
			type: 'timetable',
			mode,
			timetable: mode === 'copy'
				? copyTimetable(timetable, freeName(timetable.name, t('timetable', '(copy)'), state.items.map(({ name }) => name)))
				: timetable,
		}
	})
}

/**
 * @param {{name: string, startDate: ?string, endDate: ?string, days: number[]}} values - The values of the form
 */
function saveTimetable(values) {
	const { mode, timetable } = dialog.value
	attemptAndClose(async () => {
		if (mode === 'edit') {
			const change = await store.update(timetable.id, (current) => applyEdit(current, timetable, values))
			record(t('timetable', 'Edit timetable'), [changeStep(false, timetable.id, change)])
		} else {
			await store.create({ ...timetable, ...values })
			wanted.value = 'timetable'
			toggleGroup('timetables', true)
		}
	})
}

/**
 * @param {?string} preferredId - What to open if nothing is open yet
 */
async function refresh(preferredId = null) {
	await Promise.all([store.refresh(preferredId), listStore.refresh(preferredId)])
}

/**
 * Loads changes of other devices when the user comes back to the page.
 */
function refreshWhenVisible() {
	if (document.visibilityState === 'visible' && !saving.value) {
		refresh().catch((error) => logger.warn('Could not look for changes', { error }))
	}
}

/**
 * Follows links such as `#<id>` while the page is open.
 */
function openFromHash() {
	const id = window.location.hash.slice(1)
	for (const [kind, { state: { items }, document, open }] of [['timetable', store], ['list', listStore]]) {
		if (items.some((other) => other.id === id)) {
			attempt(async () => {
				if (id !== document.value?.id) {
					await open(id)
				}
				wanted.value = kind
			})
		}
	}
}

watch(() => shownDocument.value?.id, (id) => {
	if (ready.value) {
		window.history.replaceState(window.history.state, '', id ? `#${id}` : window.location.pathname)
	}
})

/**
 * Loads the page for the first time, or again after an error.
 */
function load() {
	const id = window.location.hash.slice(1)
	refresh(id).then(() => {
		if (taskList.value?.id === id) {
			wanted.value = 'list'
		}
	}).catch((error) => {
		logger.error('The timetables could not be loaded', { error })
		loadError.value = describe(error)
	})
}

onMounted(() => {
	load()
	document.addEventListener('visibilitychange', refreshWhenVisible)
	document.addEventListener('keydown', onUndoKey)
	window.addEventListener('hashchange', openFromHash)
})
onBeforeUnmount(() => {
	document.removeEventListener('visibilitychange', refreshWhenVisible)
	document.removeEventListener('keydown', onUndoKey)
	window.removeEventListener('hashchange', openFromHash)
})

const problemTexts = {
	duplicate_id: t('timetable', 'is a copy of another file. Use "Duplicate" instead to copy a timetable.'),
	invalid: t('timetable', 'is damaged or does not belong there.'),
	locked: t('timetable', 'is locked by another app right now. It shows again once that app lets go of it.'),
	too_large: t('timetable', 'is too large.'),
	too_many_files: t('timetable', 'was skipped, because the folder has too many files.'),
	unreadable: t('timetable', 'could not be read.'),
	unsupported_version: t('timetable', 'was made with a newer version of the app.'),
}
</script>

<template>
	<NcContent appName="timetable">
		<NcAppNavigation :aria-label="t('timetable', 'Timetables and task lists')">
			<div class="create">
				<NcActions
					wide
					forceMenu
					variant="primary"
					:menuName="t('timetable', 'Create')"
					:disabled="!ready">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					<NcActionButton closeAfterClick @click="addTimetable">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCalendarPlus" />
						</template>
						{{ t('timetable', 'Timetable') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="addTaskList">
						<template #icon>
							<NcIconSvgWrapper :path="mdiFormatListChecks" />
						</template>
						{{ t('timetable', 'Task list') }}
					</NcActionButton>
				</NcActions>
			</div>
			<template #list>
				<NcAppNavigationItem
					v-if="timetableItems.length"
					allowCollapse
					forceDisplayActions
					:name="t('timetable', 'Timetables')"
					:open="!closedGroups.includes('timetables')"
					@click="toggleGroup('timetables', closedGroups.includes('timetables'))"
					@update:open="toggleGroup('timetables', $event)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarClock" />
					</template>
					<template #menu-icon>
						<NcIconSvgWrapper :path="mdiSort" :name="t('timetable', 'Sort')" />
					</template>
					<template #actions>
						<NcActionButton
							v-for="order in Object.keys(TIMETABLE_ORDERS)"
							:key="order"
							closeAfterClick
							type="radio"
							:modelValue="state.order"
							:value="order"
							@update:modelValue="store.setOrder(order)">
							{{ orderNames[order] }}
						</NcActionButton>
					</template>
					<NcAppNavigationItem
						v-for="{ id, name } in timetableItems"
						:key="id"
						:name="name"
						:href="`#${id}`"
						:active="id === shownDocument?.id">
						<template #icon>
							<NcIconSvgWrapper
								:path="id === state.activeId ? mdiCheckCircle : mdiCalendarClock"
								:name="id === state.activeId ? t('timetable', 'Shown in widgets') : undefined" />
						</template>
						<template #actions>
							<NcActionButton v-if="id !== state.activeId" closeAfterClick @click="attempt(() => store.setActive(id))">
								<template #icon>
									<NcIconSvgWrapper :path="mdiCheckCircle" />
								</template>
								{{ t('timetable', 'Show in widgets') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="loadDialog(id, 'edit')">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencil" />
								</template>
								{{ t('timetable', 'Edit') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="loadDialog(id, 'copy')">
								<template #icon>
									<NcIconSvgWrapper :path="mdiContentCopy" />
								</template>
								{{ t('timetable', 'Duplicate') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="setArchived(false, id, true)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArchiveArrowDown" />
								</template>
								{{ t('timetable', 'Archive') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="dialog = { type: 'delete', id, name: nameOf(state, id) }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" />
								</template>
								{{ t('timetable', 'Delete') }}
							</NcActionButton>
						</template>
					</NcAppNavigationItem>
				</NcAppNavigationItem>
				<NcAppNavigationItem
					v-if="listItems.length"
					allowCollapse
					forceDisplayActions
					:name="t('timetable', 'Task lists')"
					:open="!closedGroups.includes('lists')"
					@click="toggleGroup('lists', closedGroups.includes('lists'))"
					@update:open="toggleGroup('lists', $event)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiFormatListChecks" />
					</template>
					<template #menu-icon>
						<NcIconSvgWrapper :path="mdiSort" :name="t('timetable', 'Sort')" />
					</template>
					<template #actions>
						<NcActionButton
							v-for="order in Object.keys(LIST_ORDERS)"
							:key="order"
							closeAfterClick
							type="radio"
							:modelValue="listState.order"
							:value="order"
							@update:modelValue="listStore.setOrder(order)">
							{{ orderNames[order] }}
						</NcActionButton>
					</template>
					<NcAppNavigationItem
						v-for="{ id, name } in listItems"
						:key="id"
						editable
						:editLabel="t('timetable', 'Rename')"
						:name="name"
						:href="`#${id}`"
						:active="id === shownDocument?.id"
						@update:name="renameTaskList(id, $event)">
						<template #icon>
							<NcIconSvgWrapper
								:path="id === listState.activeId ? mdiCheckCircle : mdiCheckboxMarkedOutline"
								:name="id === listState.activeId ? t('timetable', 'Shown in widgets') : undefined" />
						</template>
						<template #counter>
							<NcCounterBubble v-if="openCount(id)" :count="openCount(id)" />
						</template>
						<template #actions>
							<NcActionButton closeAfterClick @click="pinList(id === listState.chosenId ? null : id)">
								<template #icon>
									<NcIconSvgWrapper :path="id === listState.chosenId ? mdiPinOff : mdiPin" />
								</template>
								{{ id === listState.chosenId ? t('timetable', 'Unpin from widgets') : t('timetable', 'Pin to widgets') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="setArchived(true, id, true)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArchiveArrowDown" />
								</template>
								{{ t('timetable', 'Archive') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="dialog = { type: 'delete', isList: true, id, name: nameOf(listState, id) }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" />
								</template>
								{{ t('timetable', 'Delete') }}
							</NcActionButton>
						</template>
					</NcAppNavigationItem>
				</NcAppNavigationItem>
				<NcAppNavigationItem
					v-if="archivedItems.length"
					allowCollapse
					:name="t('timetable', 'Archived')"
					:open="!closedGroups.includes('archived')"
					@click="toggleGroup('archived', closedGroups.includes('archived'))"
					@update:open="toggleGroup('archived', $event)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiArchiveOutline" />
					</template>
					<NcAppNavigationItem
						v-for="{ id, name, isList } in archivedItems"
						:key="id"
						:name="name"
						:href="`#${id}`"
						:active="id === shownDocument?.id">
						<template #icon>
							<NcIconSvgWrapper :path="isList ? mdiCheckboxMarkedOutline : mdiCalendarClock" />
						</template>
						<template #actions>
							<NcActionButton closeAfterClick @click="setArchived(isList, id, false)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiArchiveArrowUp" />
								</template>
								{{ t('timetable', 'Unarchive') }}
							</NcActionButton>
							<NcActionButton closeAfterClick @click="dialog = { type: 'delete', isList, id, name: nameOf(isList ? listState : state, id) }">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" />
								</template>
								{{ t('timetable', 'Delete') }}
							</NcActionButton>
						</template>
					</NcAppNavigationItem>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="settings">
					<NcAppNavigationItem :name="t('timetable', 'Settings')" @click.prevent="dialog = { type: 'settings' }">
						<template #icon>
							<NcIconSvgWrapper :path="mdiCog" />
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent :pageHeading="shownDocument?.name ?? t('timetable', 'Timetable')">
			<NcEmptyContent
				v-if="failed"
				class="page__empty"
				:name="t('timetable', 'The timetables could not be loaded')"
				:description="loadError">
				<template #icon>
					<NcIconSvgWrapper :path="mdiCalendarClock" />
				</template>
				<template #action>
					<NcButton variant="primary" @click="load">
						{{ t('timetable', 'Try again') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<NcLoadingIcon v-else-if="!ready" class="page__empty" :size="44" />

			<div v-else class="page" :class="{ 'page--week': shown === 'timetable' }">
				<NcNoteCard v-if="problems.length" type="warning" class="page__problems">
					<p>{{ t('timetable', 'Some files in the ".Timetable" folder are not shown:') }}</p>
					<ul>
						<li v-for="{ fileName, reason } in problems" :key="fileName">
							<strong>{{ fileName }}</strong> {{ problemTexts[reason] }}
						</li>
					</ul>
				</NcNoteCard>

				<template v-if="shown === 'timetable'">
					<header class="page__header">
						<h2 class="page__title">
							{{ timetable.name }}
						</h2>
						<div class="page__actions">
							<NcButton
								v-for="{ key, icon, label, action, entry } in undoButtons"
								:key="key"
								variant="tertiary"
								:aria-label="label"
								:title="entry ? `${label}: ${entry.name}` : label"
								:aria-description="entry?.name"
								:disabled="!entry || undoing"
								@click="action">
								<template #icon>
									<NcIconSvgWrapper :path="icon" />
								</template>
							</NcButton>
							<NcButton variant="primary" :aria-label="t('timetable', 'Add activity')" @click="addActivity()">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPlus" />
								</template>
								{{ isMobile ? t('timetable', 'Add') : t('timetable', 'Add activity') }}
							</NcButton>
						</div>
					</header>
					<p v-if="!hasActivities" class="page__hint">
						{{ t('timetable', 'Select a time in the week to add your first activity.') }}
					</p>
					<WeekGrid
						:timetable="shownTimetable"
						@add="addActivity"
						@edit="editActivity"
						@move="moveBlock" />
				</template>

				<template v-else-if="shown === 'list'">
					<header class="page__header">
						<h2 class="page__title">
							{{ taskList.name }}
						</h2>
						<div class="page__actions">
							<NcButton
								v-for="{ key, icon, label, action, entry } in undoButtons"
								:key="key"
								variant="tertiary"
								:aria-label="label"
								:title="entry ? `${label}: ${entry.name}` : label"
								:aria-description="entry?.name"
								:disabled="!entry || undoing"
								@click="action">
								<template #icon>
									<NcIconSvgWrapper :path="icon" />
								</template>
							</NcButton>
						</div>
					</header>
					<TaskList
						:key="taskList.id"
						:list="shownList"
						:day="namedDay(taskList)"
						@add="addTask"
						@complete="setDone"
						@move="moveListTasks"
						@postpone="postpone"
						@edit="dialog = { type: 'task', listId: taskList.id, task: $event }"
						@delete="deleteTasks(taskList.id, $event)"
						@clear="deleteTasks(taskList.id, $event, t('timetable', 'Delete completed'))" />
				</template>

				<NcEmptyContent
					v-else
					class="page__empty"
					:name="t('timetable', 'Nothing here yet')"
					:description="t('timetable', 'Create a timetable for your week, or a list of tasks.')">
					<template #icon>
						<NcIconSvgWrapper :path="mdiCalendarClock" />
					</template>
					<template #action>
						<div class="page__create">
							<NcButton variant="primary" @click="addTimetable">
								<template #icon>
									<NcIconSvgWrapper :path="mdiCalendarPlus" />
								</template>
								{{ t('timetable', 'New timetable') }}
							</NcButton>
							<NcButton @click="addTaskList">
								<template #icon>
									<NcIconSvgWrapper :path="mdiFormatListChecks" />
								</template>
								{{ t('timetable', 'New task list') }}
							</NcButton>
						</div>
					</template>
				</NcEmptyContent>
			</div>
		</NcAppContent>

		<SettingsDialog
			v-if="dialog?.type === 'settings'"
			:followsToday="listState.followsToday"
			:caldav="listState.caldav"
			:saving="saving || !ready"
			@update:caldav="saveCalDav"
			@update:followsToday="saveFollowsToday"
			@close="dialog = null" />
		<ActivityDialog
			v-if="dialog?.type === 'activity'"
			:item="dialog.item"
			:firstDay="timetable?.firstDay ?? 1"
			:isNew="dialog.isNew"
			:saving="saving"
			@save="saveActivity"
			@delete="deleteActivity"
			@close="dialog = null" />
		<TaskDialog
			v-if="dialog?.type === 'task'"
			:task="dialog.task"
			:saving="saving"
			@save="saveTask"
			@delete="deleteTasks(dialog.listId, [dialog.task])"
			@close="dialog = null" />
		<TimetableDialog
			v-if="dialog?.type === 'timetable'"
			:timetable="dialog.timetable"
			:others="state.items.filter(({ id }) => id !== dialog.timetable.id)"
			:mode="dialog.mode"
			:saving="saving"
			@save="saveTimetable"
			@close="dialog = null" />
		<NcDialog
			v-if="dialog?.type === 'delete'"
			open
			size="small"
			:name="dialog.isList ? t('timetable', 'Delete task list') : t('timetable', 'Delete timetable')"
			:message="hasTrashBin
				? t('timetable', '&quot;{name}&quot; will be moved to the deleted files.', { name: dialog.name }, PLAIN)
				: t('timetable', '&quot;{name}&quot; will be deleted permanently.', { name: dialog.name }, PLAIN)"
			@update:open="dialog = null">
			<template #actions>
				<NcButton :disabled="saving" @click="dialog = null">
					{{ t('timetable', 'Cancel') }}
				</NcButton>
				<NcButton variant="error" :disabled="saving" @click="attemptAndClose(() => (dialog.isList ? listStore : store).remove(dialog.id))">
					{{ t('timetable', 'Delete') }}
				</NcButton>
			</template>
		</NcDialog>
	</NcContent>
</template>

<style scoped>
.create {
	padding: calc(var(--default-grid-baseline, 4px) * 2);
}

.settings {
	padding: calc(var(--default-grid-baseline, 4px) * 2);
}

.page__create {
	display: flex;
	flex-wrap: wrap;
	justify-content: center;
	gap: 8px;
}

.page {
	display: flex;
	flex-direction: column;
	box-sizing: border-box;
	min-height: 100%;
	padding: 8px 16px 16px;
}

.page--week {
	height: 100%;
}

.page__empty {
	height: 100%;
	margin-block: auto;
}

.page__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	min-height: var(--default-clickable-area);
	/* Leaves room for the button that opens the navigation. */
	padding-inline-start: calc(var(--default-clickable-area) + 4px);
	margin-bottom: 8px;
}

.page__actions {
	display: flex;
	flex-shrink: 0;
	align-items: center;
	gap: 4px;
}

.page__title {
	margin: 0;
	overflow: hidden;
	font-size: 20px;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.page__hint {
	margin-inline-start: calc(var(--default-clickable-area) + 4px);
	margin-bottom: 8px;
	color: var(--color-text-maxcontrast);
}

.page__problems {
	margin-inline-start: calc(var(--default-clickable-area) + 4px);
}
</style>
