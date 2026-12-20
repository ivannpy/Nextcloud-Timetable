<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { mdiArrowCollapseDown, mdiArrowCollapseUp, mdiArrowDown, mdiArrowUp, mdiCheckAll, mdiChevronDown, mdiChevronRight, mdiDelete, mdiDeleteSweep, mdiPlus } from '@mdi/js'
import { translate as t } from '@nextcloud/l10n'
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { useDrag } from '../useDrag.js'
import { formatDay, localDay, MAX_TITLE_LENGTH } from '../utils/tasks.js'

const props = defineProps({
	list: {
		type: Object,
		required: true,
	},
})

const emit = defineEmits(['add', 'complete', 'edit', 'delete', 'clear', 'move'])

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
	drop: move,
})
/** The gap where the line is, or null if the task would stay where it is */
const dropGap = computed(() => {
	const index = openTasks.value.findIndex(({ id }) => id === drag.value?.subject)
	return index === -1 || [index, index + 1].includes(drag.value.target) ? null : drag.value.target
})

/**
 * @param {string} id - ID of the task to move
 * @param {number} gap - Where it goes, see `locate`
 * @return {boolean} Whether that is another place
 */
function move(id, gap) {
	const tasks = openTasks.value
	const index = tasks.findIndex((task) => task.id === id)
	if (index === -1 || gap < 0 || gap > tasks.length || gap === index || gap === index + 1) {
		return false
	}
	emit('move', id, { after: tasks[gap - 1]?.id ?? null, before: tasks[gap]?.id ?? null })
	return true
}

/**
 * @param {number} index - Which open task it is
 * @return {{name: string, icon: string, gap: number}[]} Where the menu can move it
 */
function places(index) {
	return [
		{ name: t('timetable', 'Move up'), icon: mdiArrowUp, gap: index - 1 },
		{ name: t('timetable', 'Move down'), icon: mdiArrowDown, gap: index + 2 },
		{ name: t('timetable', 'Move to the top'), icon: mdiArrowCollapseUp, gap: 0 },
		{ name: t('timetable', 'Move to the bottom'), icon: mdiArrowCollapseDown, gap: openTasks.value.length },
	]
}

/**
 * @param {KeyboardEvent} event - A key on the task
 * @param {string} id - ID of the task
 * @param {number} gap - Where it goes
 */
async function moveWithKey(event, id, gap) {
	const { currentTarget } = event
	if (move(id, gap)) {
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
	<div ref="list" class="task-list">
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
						'task--moving': drag?.subject === task.id,
						'task--line-above': key === 'open' && dropGap === index,
						'task--line-below': key === 'open' && dropGap === tasks.length && index === tasks.length - 1,
					}"
					:data-open="key === 'open' ? '' : undefined"
					@pointerdown="key === 'open' && onPointerdown($event, task.id)"
					v-on="listeners">
					<NcCheckboxRadioSwitch
						:modelValue="task.completedAt !== null"
						:aria-label="task.title"
						@update:modelValue="emit('complete', task, $event)" />
					<button
						type="button"
						class="task__text"
						:title="t('timetable', 'Edit')"
						:aria-keyshortcuts="key === 'open' ? 'Alt+ArrowUp Alt+ArrowDown' : undefined"
						@keydown.alt.up.prevent="key === 'open' && moveWithKey($event, task.id, index - 1)"
						@keydown.alt.down.prevent="key === 'open' && moveWithKey($event, task.id, index + 2)"
						@click="isClick() && emit('edit', task)">
						<span class="task__title" :class="{ 'task__title--done': task.completedAt !== null }">{{ task.title }}</span>
						<span v-if="task.notes" class="task__notes">{{ task.notes }}</span>
					</button>
					<span v-if="task.due" class="task__due" :class="{ 'task__due--late': isLate(task) }">
						{{ formatDay(task.due) }}
					</span>
					<NcActions :aria-label="t('timetable', 'Actions')" @pointerdown.stop>
						<NcActionButton
							v-for="{ name, icon, gap } in key === 'open' && tasks.length > 1 ? places(index) : []"
							:key="name"
							closeAfterClick
							:disabled="gap === index || gap === index + 1 || gap < 0 || gap > tasks.length"
							@click="move(task.id, gap)">
							<template #icon>
								<NcIconSvgWrapper :path="icon" />
							</template>
							{{ name }}
						</NcActionButton>
						<NcActionButton closeAfterClick @click="emit('delete', task)">
							<template #icon>
								<NcIconSvgWrapper :path="mdiDelete" />
							</template>
							{{ t('timetable', 'Delete') }}
						</NcActionButton>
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
