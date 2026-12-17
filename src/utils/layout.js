// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { ALL_DAYS, fromMinutes, MINUTES_PER_DAY, toMinutes } from './time.js'

const DEFAULT_FROM = 8 * 60
/** Less than this makes a nearly empty week look like a wall of color. */
const MIN_SPAN = 8 * 60

/**
 * Places the sessions of a timetable on the grid.
 *
 * Sessions that overlap share the width of the day: each gets a lane.
 *
 * @param {object} timetable - The timetable
 * @return {{days: number[], from: number, to: number, blocks: Map<number, object[]>}}
 * Days with something to show, full hours that fit all sessions, in minutes, and the blocks by day
 */
export function layoutWeek(timetable) {
	const blocks = new Map(ALL_DAYS.map((day) => [day, []]))
	for (const item of timetable.activities) {
		for (const session of item.sessions) {
			blocks.get(session.day).push({
				item,
				session,
				start: toMinutes(session.start),
				end: toMinutes(session.end),
			})
		}
	}

	const all = [...blocks.values()].flat()
	const earliest = all.length ? Math.min(...all.map(({ start }) => start)) : DEFAULT_FROM
	const latest = Math.max(earliest, ...all.map(({ end }) => end))
	let from = Math.floor(earliest / 60) * 60
	let to = Math.min(Math.ceil(latest / 60) * 60, MINUTES_PER_DAY)
	if (to - from < MIN_SPAN) {
		from = Math.max(0, Math.min(from, Math.max(DEFAULT_FROM, to - MIN_SPAN)))
		to = Math.max(to, Math.min(from + MIN_SPAN, MINUTES_PER_DAY))
	}

	return {
		// An activity on a hidden day must not get lost.
		days: ALL_DAYS.filter((day) => timetable.days.includes(day) || blocks.get(day).length > 0),
		from,
		to,
		blocks: new Map([...blocks].map(([day, list]) => [day, assignLanes(list)])),
	}
}

/**
 * @param {object[]} blocks - Blocks of one day
 * @return {object[]} The blocks, sorted by time, with `lane` and `lanes`
 */
export function assignLanes(blocks) {
	const sorted = blocks
		.map((block) => ({ ...block }))
		.sort((a, b) => a.start - b.start || b.end - a.end)

	let group = []
	let laneEnds = []
	const closeGroup = () => {
		for (const block of group) {
			block.lanes = laneEnds.length
		}
		group = []
		laneEnds = []
	}

	for (const block of sorted) {
		if (laneEnds.every((end) => end <= block.start)) {
			closeGroup()
		}
		const free = laneEnds.findIndex((end) => end <= block.start)
		block.lane = free === -1 ? laneEnds.length : free
		laneEnds[block.lane] = block.end
		group.push(block)
	}
	closeGroup()
	return sorted
}

/**
 * Suggests a session for a click on the empty grid.
 *
 * @param {object[]} blocks - Blocks of that day
 * @param {number} minutes - Where the click was, in minutes since midnight
 * @param {number} duration - Preferred length in minutes
 * @return {{start: string, end: string}} Times that end before the next block
 */
export function suggestTimes(blocks, minutes, duration = 60) {
	const step = 30
	const previousEnd = Math.max(0, ...blocks.filter(({ end }) => end <= minutes).map(({ end }) => end))
	const start = Math.max(Math.floor(minutes / step) * step, previousEnd)
	const nextStart = Math.min(MINUTES_PER_DAY - 1, ...blocks.filter((block) => block.start > start).map((block) => block.start))
	return {
		start: fromMinutes(start),
		end: fromMinutes(Math.min(start + duration, nextStart)),
	}
}

/**
 * Finds the start of a block that is dragged. It snaps to quarter hours, but a
 * block that only moves to another day keeps its exact time.
 *
 * @param {{start: number, end: number}} block - The block before it was dragged
 * @param {number} distance - How far it was dragged down, in minutes
 * @return {number} The new start, in minutes since midnight
 */
export function dragStart({ start, end }, distance) {
	const step = 15
	const target = Math.abs(distance) < step / 2 ? start : Math.round((start + distance) / step) * step
	return Math.min(Math.max(target, 0), MINUTES_PER_DAY - 1 - (end - start))
}
