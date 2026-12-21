<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { mdiArrowCollapseDown, mdiArrowCollapseUp, mdiArrowDown, mdiArrowUp, mdiCalendarArrowRight, mdiCheck, mdiCheckAll, mdiChevronDown, mdiChevronRight, mdiDelete, mdiDeleteSweep, mdiPencil, mdiPlus, mdiUndoVariant } from '@mdi/js'
import { translate as t } from '@nextcloud/l10n'
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { useDrag } from '../useDrag.js'
import { dayAfter, DELAYS, formatDay, localDay, MAX_TITLE_LENGTH } from '../utils/tasks.js'

const props = defineProps({
	list: {
		type: Object,
		required: true,
	},

	/** The day that the list is named after, such as `2026-12-17`, or null. Only such a list can put off tasks. */
	day: {
		type: String,
		default: null,
	},
})

const emit = defineEmits(['add', 'complete', 'edit', 'delete', 'clear', 'move', 'postpone'])

const delayNames = {
	day: t('timetable', '1 day'),
	threeDays: t('timetable', '3 days'),
	week: t('timetable', '1 week'),
	month: t('timetable', '1 month'),
}
/** Where the tasks can go, with the days that the menu shows */
const delays = computed(() => props.day === null
	? []
	: DELAYS.map((delay) => ({ delay, name: delayNames[delay], day: formatDay(dayAfter(props.day, delay)) })))

const title = ref('')
const showsDone = ref(false)
const doneId = useId()

const openTasks = computed(() => props.list.tasks.filter(({ completedAt }) => completedAt === null))
/** The last one that was done goes first. */
const doneTasks = computed(() => props.list.tasks
	.filter(({ completedAt }) => completedAt !== null)
	.sort((a, b) => b.completedAt.localeCompare(a.completedAt)))

const isLate = ({ due, completedAt }) => due !== null && completedAt === null && due < localDay()

const listElement = useTemplateRef('list')
/** The places for a task are the gaps between the open tasks: 0 is above the first one. */
const { drag, isClick, listeners, onPointerdown } = useDrag({
	locate(id, start, point) {
		const rows = [...listElement.value.querySelectorAll('[data-open]')].map((row) => row.getBoundingClientRect())
		return rows.filter(({ top, height }) => point.y > top + height / 2).length
	},
	drop: dropAt,
})

/*
 * Selection, as on macOS: a click selects a task, Ctrl or Cmd adds one, and Shift adds the ones in
 * between. The menu, a drag and Alt+arrows act on all of them. A double click or Enter opens a task.
 * A finger opens the task at once, as on iOS, because a selection would only be in the way there.
 */

/** IDs of the selected tasks */
const selected = ref([])
/** Where Shift starts */
let anchor = null
/** ID of the task whose menu is open */
const openMenu = ref(null)

/** What the user sees, in that order */
const visibleTasks = computed(() => [...openTasks.value, ...(showsDone.value ? doneTasks.value : [])])
/** Tasks that another device deleted, or that were moved away, are no longer selected. */
const selection = computed(() => visibleTasks.value.filter(({ id }) => selected.value.includes(id)))

/**
 * @param {object} task - A task
 * @return {object[]} What its menu acts on: the selection if the task is in it, otherwise the task
 */
function targetsOf(task) {
	return selection.value.length > 1 && selection.value.includes(task) ? selection.value : [task]
}

/**
 * @param {MouseEvent} event - The click
 * @param {object} task - The task that was clicked
 */
function onRowClick(event, task) {
	if (!isClick()) {
		return
	}
	if (event.pointerType === 'touch') {
		emit('edit', task)
		return
	}
	const ids = visibleTasks.value.map(({ id }) => id)
	if (event.shiftKey && ids.includes(anchor)) {
		const [from, to] = [ids.indexOf(anchor), ids.indexOf(task.id)].sort((a, b) => a - b)
		const range = ids.slice(from, to + 1)
		selected.value = event.metaKey || event.ctrlKey ? [...new Set([...selected.value, ...range])] : range
		return
	}
	if (event.metaKey || event.ctrlKey) {
		selected.value = selected.value.includes(task.id)
			? selected.value.filter((id) => id !== task.id)
			: [...selected.value, task.id]
	} else {
		selected.value = [task.id]
	}
	anchor = task.id
}

/**
 * @param {object} task - A task
 * @return {{targets: object[], isOpen: boolean, isDone: boolean}} What its menu acts on, and whether all of them are open or done
 */
function menuOf(task) {
	const targets = targetsOf(task)
	return {
		targets,
		isOpen: targets.every(({ completedAt }) => completedAt === null),
		isDone: targets.every(({ completedAt }) => completedAt !== null),
	}
}

/**
 * Selects the task of a right click and opens its menu.
 *
 * @param {object} task - The task
 */
function onContextMenu(task) {
	if (!selected.value.includes(task.id)) {
		selected.value = [task.id]
		anchor = task.id
	}
	openMenu.value = task.id
}

/**
 * @param {string} id - ID of the task that is dragged
 * @return {string[]} IDs of the open tasks that move with it
 */
function draggedWith(id) {
	const ids = selected.value.includes(id) ? selection.value.map((task) => task.id) : [id]
	return openTasks.value.filter((task) => ids.includes(task.id)).map((task) => task.id)
}

/**
 * @param {string[]} ids - IDs of the tasks that move
 * @param {number} gap - A gap between the open tasks, see `locate`
 * @return {number} Where they go among the other open tasks
 */
const positionOf = (ids, gap) => gap - openTasks.value.slice(0, gap).filter(({ id }) => ids.includes(id)).length

/** The gap where the line is, or null if the tasks would stay where they are */
const dropGap = computed(() => {
	if (!drag.value) {
		return null
	}
	const ids = draggedWith(drag.value.subject)
	return movesTo(ids, positionOf(ids, drag.value.target)).length ? drag.value.target : null
})

/**
 * @param {string} id - ID of the task that was dragged
 * @param {number} gap - Where it was dropped
 * @return {boolean} Whether that is another place
 */
function dropAt(id, gap) {
	const ids = draggedWith(id)
	return moveTo(ids, positionOf(ids, gap))
}

/**
 * Moves tasks next to each other, like the Apple clients. Other devices may have changed the list in
 * the meantime, so the places are the tasks that the user sees around them.
 *
 * @param {string[]} ids - IDs of the open tasks that move
 * @param {number} position - Where they go among the other open tasks: 0 is at the top
 * @return {{id: string, place: {after: ?string, before: ?string}}[]} The moves, or none if the tasks would stay where they are
 */
function movesTo(ids, position) {
	const moving = openTasks.value.filter(({ id }) => ids.includes(id))
	const others = openTasks.value.filter(({ id }) => !ids.includes(id))
	if (moving.length === 0 || position < 0 || position > others.length) {
		return []
	}
	const order = others.toSpliced(position, 0, ...moving).map(({ id }) => id)
	if (order.every((id, index) => id === openTasks.value[index].id)) {
		return []
	}
	const before = others[position]?.id ?? null
	let after = others[position - 1]?.id ?? null
	return moving.map(({ id }) => {
		const move = { id, place: { after, before } }
		after = id
		return move
	})
}

/**
 * @param {string[]} ids - IDs of the open tasks that move
 * @param {number} position - Where they go among the other open tasks
 * @return {boolean} Whether they moved
 */
function moveTo(ids, position) {
	const moves = movesTo(ids, position)
	if (moves.length) {
		emit('move', moves)
	}
	return moves.length > 0
}

/**
 * @param {object[]} tasks - The open tasks of a menu
 * @return {{name: string, icon: string, ids: string[], position: number}[]} Where the menu can move them
 */
function places(tasks) {
	const ids = tasks.map(({ id }) => id)
	const open = openTasks.value.map(({ id }) => id)
	const first = open.findIndex((id) => ids.includes(id))
	const others = open.length - ids.length
	return [
		{ name: t('timetable', 'Move up'), icon: mdiArrowUp, ids, position: Math.max(first - 1, 0) },
		{ name: t('timetable', 'Move down'), icon: mdiArrowDown, ids, position: Math.min(first + 1, others) },
		{ name: t('timetable', 'Move to the top'), icon: mdiArrowCollapseUp, ids, position: 0 },
		{ name: t('timetable', 'Move to the bottom'), icon: mdiArrowCollapseDown, ids, position: others },
	]
}

/**
 * Alt+Up and Alt+Down move the task, or the selection if the task is in it.
 *
 * @param {KeyboardEvent} event - A key on the task
 * @param {object} task - The task
 * @param {number} step - -1 for up, 1 for down
 */
async function moveWithKey(event, task, step) {
	const { currentTarget } = event
	const ids = targetsOf(task).filter(({ completedAt }) => completedAt === null).map(({ id }) => id)
	const open = openTasks.value.map(({ id }) => id)
	const first = open.findIndex((id) => ids.includes(id))
	if (first === -1) {
		return
	}
	const position = Math.max(0, Math.min(open.length - ids.length, first + step))
	if (moveTo(ids, position)) {
		// The browser forgets the focus when the element moves.
		await nextTick()
		currentTarget.focus()
	}
}

/**
 * Adds the task and keeps the field open for the next one.
 */
function add() {
	if (title.value.trim() !== '') {
		emit('add', title.value.trim())
		title.value = ''
	}
}
</script>

<template>
	<div ref="list" class="task-list" @keydown.esc="selected = []">
		<form class="task-list__new" @submit.prevent="add">
			<NcTextField
				v-model="title"
				:label="t('timetable', 'Add a task')"
				:maxlength="MAX_TITLE_LENGTH" />
			<NcButton type="submit" :aria-label="t('timetable', 'Add')" :disabled="title.trim() === ''">
				<template #icon>
					<NcIconSvgWrapper :path="mdiPlus" />
				</template>
			</NcButton>
		</form>

		<NcEmptyContent
			v-if="openTasks.length === 0"
			class="task-list__empty"
			:name="doneTasks.length ? t('timetable', 'Everything is done') : t('timetable', 'No tasks yet')">
			<template #icon>
				<NcIconSvgWrapper :path="mdiCheckAll" />
			</template>
		</NcEmptyContent>

		<template v-for="{ key, tasks } in [{ key: 'open', tasks: openTasks }, { key: 'done', tasks: doneTasks }]" :key="key">
			<div v-if="key === 'done' && tasks.length" class="task-list__done">
				<NcButton
					variant="tertiary"
					:aria-expanded="String(showsDone)"
					:aria-controls="doneId"
					@click="showsDone = !showsDone">
					<template #icon>
						<NcIconSvgWrapper :path="showsDone ? mdiChevronDown : mdiChevronRight" />
					</template>
					{{ t('timetable', 'Completed ({count})', { count: tasks.length }) }}
				</NcButton>
				<NcButton v-if="showsDone" variant="tertiary" @click="emit('clear', tasks)">
					<template #icon>
						<NcIconSvgWrapper :path="mdiDeleteSweep" />
					</template>
					{{ t('timetable', 'Delete completed') }}
				</NcButton>
			</div>
			<ul v-show="key === 'open' || showsDone" :id="key === 'done' ? doneId : undefined">
				<li
					v-for="(task, index) in tasks"
					:key="task.id"
					class="task"
					:class="{
						'task--selected': selected.includes(task.id),
						'task--moving': drag && draggedWith(drag.subject).includes(task.id),
						'task--line-above': key === 'open' && dropGap === index,
						'task--line-below': key === 'open' && dropGap === tasks.length && index === tasks.length - 1,
					}"
					:data-open="key === 'open' ? '' : undefined"
					@pointerdown="key === 'open' && onPointerdown($event, task.id)"
					@contextmenu.prevent="onContextMenu(task)"
					v-on="listeners">
					<NcCheckboxRadioSwitch
						:modelValue="task.completedAt !== null"
						:aria-label="task.title"
						@update:modelValue="emit('complete', [task], $event)" />
					<button
						type="button"
						class="task__text"
						:aria-pressed="String(selected.includes(task.id))"
						:aria-keyshortcuts="key === 'open' ? 'Enter Alt+ArrowUp Alt+ArrowDown' : 'Enter'"
						@keydown.enter.prevent="emit('edit', task)"
						@keydown.alt.up.prevent="key === 'open' && moveWithKey($event, task, -1)"
						@keydown.alt.down.prevent="key === 'open' && moveWithKey($event, task, 1)"
						@click="onRowClick($event, task)"
						@dblclick="emit('edit', task)">
						<span class="task__title" :class="{ 'task__title--done': task.completedAt !== null }">{{ task.title }}</span>
						<span v-if="task.notes" class="task__notes">{{ task.notes }}</span>
					</button>
					<span v-if="task.due" class="task__due" :class="{ 'task__due--late': isLate(task) }">
						{{ formatDay(task.due) }}
					</span>
					<NcActions
						forceMenu
						:open="openMenu === task.id"
						:aria-label="t('timetable', 'Actions')"
						@update:open="openMenu = $event ? task.id : null"
						@pointerdown.stop>
						<template v-for="{ targets, isOpen, isDone } in [menuOf(task)]" :key="targets.length">
							<NcActionCaption v-if="targets.length > 1" :name="t('timetable', '{count} tasks selected', { count: targets.length })" />
							<NcActionButton v-if="targets.length === 1" closeAfterClick @click="emit('edit', task)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiPencil" />
								</template>
								{{ t('timetable', 'Edit') }}
							</NcActionButton>
							<NcActionButton v-if="targets.length > 1 && (isOpen || isDone)" closeAfterClick @click="emit('complete', targets, isOpen)">
								<template #icon>
									<NcIconSvgWrapper :path="isOpen ? mdiCheck : mdiUndoVariant" />
								</template>
								{{ isOpen ? t('timetable', 'Complete tasks') : t('timetable', 'Reopen tasks') }}
							</NcActionButton>
							<template v-if="isOpen && delays.length">
								<NcActionSeparator />
								<NcActionCaption :name="t('timetable', 'Postpone')" />
								<NcActionButton
									v-for="{ delay, name, day: newDay } in delays"
									:key="delay"
									closeAfterClick
									:description="newDay"
									@click="emit('postpone', targets, delay)">
									<template #icon>
										<NcIconSvgWrapper :path="mdiCalendarArrowRight" />
									</template>
									{{ name }}
								</NcActionButton>
							</template>
							<template v-if="isOpen && openTasks.length > targets.length">
								<NcActionSeparator />
								<NcActionButton
									v-for="{ name, icon, ids, position } in places(targets)"
									:key="name"
									closeAfterClick
									:disabled="movesTo(ids, position).length === 0"
									@click="moveTo(ids, position)">
									<template #icon>
										<NcIconSvgWrapper :path="icon" />
									</template>
									{{ name }}
								</NcActionButton>
							</template>
							<NcActionSeparator />
							<NcActionButton closeAfterClick @click="emit('delete', targets)">
								<template #icon>
									<NcIconSvgWrapper :path="mdiDelete" />
								</template>
								{{ t('timetable', 'Delete') }}
							</NcActionButton>
						</template>
					</NcActions>
				</li>
			</ul>
		</template>
	</div>
</template>

<style scoped>
.task-list {
	box-sizing: border-box;
	width: 100%;
	max-width: 800px;
	padding-inline-start: calc(var(--default-clickable-area) + 4px);
}

.task-list__new {
	display: flex;
	align-items: flex-end;
	gap: 8px;
	margin-block-end: 12px;
}

.task-list__empty {
	margin-block: 32px;
}

.task-list__done {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	margin-block-start: 12px;
}

.task {
	display: flex;
	align-items: center;
	gap: 4px;
	position: relative;
	border-radius: var(--border-radius-element, var(--border-radius-large));
	/* A long press starts a drag, so it must not select text or open a menu. */
	user-select: none;
	-webkit-touch-callout: none;
}

.task--moving {
	opacity: 0.5;
}

.task--line-above::before,
.task--line-below::after {
	position: absolute;
	inset-inline: 0;
	height: 2px;
	background-color: var(--color-primary-element);
	content: '';
}

.task--line-above::before {
	inset-block-start: -1px;
}

.task--line-below::after {
	inset-block-end: -1px;
}

.task:hover,
.task:focus-within {
	background-color: var(--color-background-hover);
}

.task--selected,
.task--selected:hover,
.task--selected:focus-within {
	background-color: var(--color-primary-element-light);
}

.task__text {
	display: flex;
	flex: 1;
	flex-direction: column;
	align-items: flex-start;
	min-width: 0;
	margin: 0;
	padding: 8px 4px;
	border: none;
	background: none;
	color: inherit;
	font-weight: normal;
	text-align: start;
}

.task__title {
	max-width: 100%;
	overflow-wrap: anywhere;
	white-space: normal;
}

.task__title--done {
	color: var(--color-text-maxcontrast);
	text-decoration: line-through;
}

.task__notes {
	max-width: 100%;
	overflow: hidden;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	text-overflow: ellipsis;
	white-space: nowrap;
}

.task__due {
	flex-shrink: 0;
	padding-inline: 8px;
	color: var(--color-text-maxcontrast);
}

.task__due--late {
	color: var(--color-text-error, var(--color-error-text));
}
</style>
