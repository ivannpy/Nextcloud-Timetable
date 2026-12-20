<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { translate as t } from '@nextcloud/l10n'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { useDrag } from '../useDrag.js'
import { textColor } from '../utils/color.js'
import { dragStart, layoutWeek, suggestTimes } from '../utils/layout.js'
import { shownColor } from '../utils/theme.js'
import { dayName, formatTime, fromMinutes, isoDay, MINUTES_PER_DAY, sortDays } from '../utils/time.js'

const props = defineProps({
	timetable: {
		type: Object,
		required: true,
	},
})

const emit = defineEmits(['add', 'edit', 'move'])

const week = computed(() => layoutWeek(props.timetable))
const days = computed(() => sortDays(week.value.days, props.timetable.firstDay))
const hours = Array.from({ length: 24 }, (_, hour) => hour * 60)
/** How many hours fill the view. This stays the same while a timetable is open, so that the grid does not change its size. */
const visibleHours = ref(1)
const scroller = useTemplateRef('scroller')
const body = useTemplateRef('body')

/**
 * Shows the hours that the timetable needs. The others are a scroll away.
 */
async function showNeededHours() {
	const { from, to } = week.value
	visibleHours.value = (to - from) / 60
	await nextTick()
	if (scroller.value) {
		scroller.value.scrollTop = from / MINUTES_PER_DAY * body.value.clientHeight
	}
}
watch(() => props.timetable.id, showNeededHours)
onMounted(showNeededHours)
const withoutSessions = computed(() => props.timetable.activities.filter(({ sessions }) => sessions.length === 0))

const now = ref(new Date())
const today = computed(() => isoDay(now.value))
const nowMinutes = computed(() => now.value.getHours() * 60 + now.value.getMinutes())

const columns = ref([])
const { drag, isClick, listeners, onPointerdown } = useDrag({
	locate(block, from, to) {
		const boxes = columns.value.map((element) => ({
			day: Number(element.dataset.day),
			box: element.getBoundingClientRect(),
		}))
		const { box: { top, height } } = boxes[0]
		// The page may have scrolled since the drag began, so both points are relative to the grid.
		block.grab ??= from.y - top
		const distance = (to.y - top - block.grab) / height * MINUTES_PER_DAY
		const start = dragStart(block, distance)
		const gap = ({ box }) => Math.max(box.left - to.x, to.x - box.right, 0)
		const { day } = boxes.reduce((best, other) => gap(other) < gap(best) ? other : best)
		return { ...block, day, start, end: start + block.end - block.start, lane: 0, lanes: 1 }
	},
	drop(block, { day, start }) {
		if (day !== block.session.day || start !== block.start) {
			emit('move', block, { day, start: fromMinutes(start) })
		}
	},
})

let timer
onMounted(() => {
	timer = setInterval(() => {
		now.value = new Date()
	}, 30_000)
})
onBeforeUnmount(() => clearInterval(timer))

/**
 * @param {number} minutes - Minutes since midnight
 * @return {string} Distance from the top of the grid
 */
const offset = (minutes) => `calc(${minutes / 60} * var(--hour-height))`

/**
 * @param {object} item - An activity
 * @return {object} Its colors in the theme
 */
function colors(item) {
	const backgroundColor = shownColor(item.color)
	return { backgroundColor, color: textColor(backgroundColor) }
}

/**
 * @param {object} block - A block of the layout
 * @return {object} Its place and colors
 */
function blockStyle(block) {
	const { item, start, end, lane, lanes } = block
	return {
		top: offset(start),
		height: `calc(${(end - start) / 60} * var(--hour-height) - 2px)`,
		insetInlineStart: `${lane / lanes * 100}%`,
		width: `calc(${100 / lanes}% - 2px)`,
		...colors(item),
	}
}

/**
 * @param {object} block - A block of the layout
 * @return {string} When it starts and ends
 */
function times(block) {
	return `${formatTime(fromMinutes(block.start))} – ${formatTime(fromMinutes(block.end))}`
}

/**
 * @param {number} day - Day of the column
 * @param {object} block - A block of the layout
 * @return {string} Everything in one line, for tooltips and screen readers
 */
function label(day, block) {
	return [block.item.name, dayName(day), times(block)].join(', ')
}

/**
 * @param {number} day - Day of the column
 * @param {MouseEvent} event - A click on the empty part of the column
 */
function addAt(day, event) {
	const { top, height } = event.currentTarget.getBoundingClientRect()
	const minutes = (event.clientY - top) / height * MINUTES_PER_DAY
	emit('add', { day, ...suggestTimes(week.value.blocks.get(day), minutes) })
}
</script>

<template>
	<div class="week" :style="{ '--days': days.length, '--visible-hours': visibleHours }">
		<div ref="scroller" class="week__scroller">
			<div class="week__head" aria-hidden="true">
				<div
					v-for="day in days"
					:key="day"
					class="week__day-name"
					:class="{ 'week__day-name--today': day === today }">
					<span class="week__day-long">{{ dayName(day) }}</span>
					<span class="week__day-short">{{ dayName(day, 'short') }}</span>
				</div>
			</div>

			<div ref="body" class="week__body">
				<div class="week__hours" aria-hidden="true">
					<span
						v-for="hour in hours"
						:key="hour"
						class="week__hour"
						:style="{ top: offset(hour) }">
						{{ formatTime(fromMinutes(hour)) }}
					</span>
				</div>
				<!-- The "Add activity" button does the same as a click for keyboard users. -->
				<!-- eslint-disable-next-line vuejs-accessibility/click-events-have-key-events, vuejs-accessibility/no-static-element-interactions -->
				<section
					v-for="day in days"
					:key="day"
					ref="columns"
					class="week__day"
					:data-day="day"
					:class="{ 'week__day--today': day === today }"
					:aria-label="dayName(day)"
					@click.self="isClick() && addAt(day, $event)">
					<button
						v-for="block in week.blocks.get(day)"
						:key="block.session.id"
						type="button"
						class="week__block"
						:class="{
							'week__block--short': block.end - block.start < 45,
							'week__block--moving': drag?.subject.session.id === block.session.id,
						}"
						:style="blockStyle(block)"
						:title="label(day, block)"
						:aria-label="label(day, block)"
						@pointerdown="onPointerdown($event, { ...block })"
						@click="isClick() && emit('edit', block.item)"
						v-on="listeners">
						<span class="week__block-name">{{ block.item.name }}</span>
						<span class="week__block-detail">{{ times(block) }}</span>
					</button>
					<div
						v-if="drag?.target.day === day"
						class="week__block week__block--target"
						:class="{ 'week__block--short': drag.target.end - drag.target.start < 45 }"
						:style="blockStyle(drag.target)"
						aria-hidden="true">
						<span class="week__block-name">{{ drag.target.item.name }}</span>
						<span class="week__block-detail">{{ times(drag.target) }}</span>
					</div>
					<div v-if="day === today" class="week__now" :style="{ top: offset(nowMinutes) }" />
				</section>
			</div>
		</div>

		<div v-if="withoutSessions.length" class="week__rest">
			<h3>{{ t('timetable', 'Without a time') }}</h3>
			<button
				v-for="item in withoutSessions"
				:key="item.id"
				type="button"
				class="week__rest-item"
				:style="colors(item)"
				@click="emit('edit', item)">
				{{ item.name }}
			</button>
		</div>
	</div>
</template>

<style scoped>
.week {
	--hour-height: max(48px, calc((100dvh - 190px) / var(--visible-hours)));
	--hours-width: 64px;
	container-type: inline-size;
	display: flex;
	flex: 1;
	flex-direction: column;
	/* If there is less space, the page scrolls too. */
	min-height: 300px;
}

/* The grid scrolls in itself, so that the title of the page and its button stay. */
.week__scroller {
	overflow-y: auto;
	flex: 1;
	min-height: 0;
	overscroll-behavior: contain;
}

.week__head,
.week__body {
	display: grid;
	grid-template-columns: var(--hours-width) repeat(var(--days), minmax(0, 1fr));
}

.week__head {
	position: sticky;
	z-index: 4;
	top: 0;
	padding-block: 8px;
	background-color: var(--color-main-background);
}

.week__day-name {
	overflow: hidden;
	color: var(--color-text-maxcontrast);
	text-align: center;
	text-overflow: ellipsis;
}

.week__day-name:first-child {
	grid-column-start: 2;
}

.week__day-name--today {
	color: var(--color-main-text);
	font-weight: bold;
}

.week__day-name::first-letter {
	text-transform: uppercase;
}

.week__day-short {
	display: none;
}

.week__body {
	position: relative;
	height: calc(24 * var(--hour-height));
	/* Half of the last label would be cut off otherwise. */
	margin-block: 8px;
}

.week__hours {
	position: relative;
}

.week__hour {
	position: absolute;
	inset-inline-end: 8px;
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	line-height: 1;
	transform: translateY(-50%);
	white-space: nowrap;
}

.week__day {
	position: relative;
	border-inline-start: 1px solid var(--color-border);
	border-block-end: 1px solid var(--color-border);
	background-image: linear-gradient(to bottom, var(--color-border) 1px, transparent 1px);
	background-size: 100% var(--hour-height);
	cursor: copy;
}

.week__day--today {
	background-color: var(--color-background-hover);
}

.week__block {
	position: absolute;
	display: flex;
	overflow: hidden;
	box-sizing: border-box;
	flex-direction: column;
	align-items: flex-start;
	justify-content: flex-start;
	min-height: 0;
	padding: 4px 8px;
	border: none;
	margin: 1px;
	border-radius: var(--border-radius-element, 8px);
	font-size: 12px;
	font-weight: normal;
	line-height: 1.3;
	text-align: start;
	/* A long press starts a drag, so it must not select text or open a menu. */
	-webkit-touch-callout: none;
	user-select: none;
}

.week__block--moving {
	cursor: grabbing;
	opacity: 0.4;
}

.week__block--target {
	z-index: 3;
	box-shadow: 0 4px 12px var(--color-box-shadow);
	pointer-events: none;
}

.week__block:hover {
	filter: brightness(1.1);
}

.week__block:focus-visible {
	z-index: 1;
	outline: 2px solid var(--color-main-text);
	outline-offset: 1px;
}

.week__block--short {
	padding-block: 1px;
}

.week__block-name {
	display: -webkit-box;
	overflow: hidden;
	flex-shrink: 0;
	max-width: 100%;
	-webkit-box-orient: vertical;
	font-size: 14px;
	font-weight: bold;
	-webkit-line-clamp: 2;
	overflow-wrap: anywhere;
}

.week__block--short .week__block-name {
	font-size: 12px;
	-webkit-line-clamp: 1;
}

.week__block-detail {
	max-width: 100%;
}

.week__now {
	position: absolute;
	z-index: 1;
	width: 100%;
	height: 2px;
	background-color: var(--color-element-error, var(--color-error));
	pointer-events: none;
}

.week__now::before {
	position: absolute;
	width: 8px;
	height: 8px;
	border-radius: 50%;
	background-color: inherit;
	content: '';
	inset-inline-start: -4px;
	inset-block-start: -3px;
}

.week__rest {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.week__rest h3 {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: inherit;
	font-weight: normal;
}

.week__rest-item {
	border: none;
	margin: 0;
}

@container (max-width: 700px) {
	.week__head,
	.week__body {
		--hours-width: 48px;
	}

	.week__day-long {
		display: none;
	}

	.week__day-short {
		display: inline;
	}

	.week__hour {
		inset-inline-end: 4px;
		font-size: 10px;
	}

	.week__block {
		padding: 2px 4px;
		font-size: 10px;
	}

	.week__block-name {
		font-size: 11px;
		-webkit-line-clamp: 3;
	}
}
</style>
