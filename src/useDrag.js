// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { onBeforeUnmount, ref } from 'vue'

/** How far a mouse moves before a click becomes a drag, in pixels */
const MOUSE_TOLERANCE = 5
/** How far a finger may slip during a long press, in pixels */
const TOUCH_TOLERANCE = 10
const LONG_PRESS = 400
/** Size of the zones at the top and bottom that scroll the page, in pixels */
const SCROLL_ZONE = 48
const SCROLL_SPEED = 8

/**
 * @param {Element} element - Where to start looking
 * @return {Element|null} The closest parent that scrolls up and down
 */
function findScroller(element) {
	for (let parent = element.parentElement; parent; parent = parent.parentElement) {
		if (parent.scrollHeight > parent.clientHeight && /auto|scroll/.test(getComputedStyle(parent).overflowY)) {
			return parent
		}
	}
	return null
}

/**
 * Drags things with a mouse, a pen or a finger.
 *
 * A finger has to rest on the thing for a moment first, because it also
 * scrolls the page. Escape cancels the drag.
 *
 * @param {object} options - What to do
 * @param {(subject: object, start: object, point: object) => object} options.locate -
 * Returns the target for a pointer that went down at `start` and is now at `point`
 * @param {(subject: object, target: object) => void} options.drop - Called at the end
 * @return {object} The current drag and the listeners of the things to drag
 */
export function useDrag({ locate, drop }) {
	/** The drag that the user sees: null or {subject, target} */
	const drag = ref(null)

	/** The pointer that is down, also while it is not a drag yet */
	let press = null
	let suppressClick = false

	/**
	 * Shows where the thing would land.
	 */
	function update() {
		drag.value = { subject: press.subject, target: locate(press.subject, press.start, press.point) }
	}

	/**
	 * Scrolls while the pointer is at the edge, once for each frame.
	 */
	function scroll() {
		const { scroller, point } = press
		if (scroller) {
			const { top, bottom } = scroller.getBoundingClientRect()
			const before = scroller.scrollTop
			if (point.y < top + SCROLL_ZONE) {
				scroller.scrollTop -= SCROLL_SPEED
			} else if (point.y > bottom - SCROLL_ZONE) {
				scroller.scrollTop += SCROLL_SPEED
			}
			if (scroller.scrollTop !== before) {
				update()
			}
		}
		press.frame = requestAnimationFrame(scroll)
	}

	/**
	 * Turns the press into a drag.
	 */
	function begin() {
		clearTimeout(press.timer)
		press.element.setPointerCapture(press.pointerId)
		press.scroller = findScroller(press.element)
		update()
		press.frame = requestAnimationFrame(scroll)
	}

	/**
	 * Listens on the window, because a fast pointer can leave the thing before
	 * it is captured.
	 *
	 * @param {'addEventListener'|'removeEventListener'} method - Start or stop
	 */
	function listen(method) {
		window[method]('pointermove', onPointermove)
		window[method]('pointerup', onPointerup)
		window[method]('pointercancel', end)
		window[method]('keydown', onKeydown, true)
	}

	/**
	 * Forgets the press and the drag.
	 */
	function end() {
		if (press) {
			clearTimeout(press.timer)
			cancelAnimationFrame(press.frame)
			listen('removeEventListener')
		}
		press = null
		drag.value = null
	}

	/**
	 * @param {KeyboardEvent} event - Any key during a drag
	 */
	function onKeydown(event) {
		if (event.key === 'Escape' && drag.value) {
			event.preventDefault()
			event.stopPropagation()
			cancelAnimationFrame(press.frame)
			drag.value = null
			// The button is still down: ignore the pointer until it goes up.
			press.cancelled = true
		}
	}

	/**
	 * @param {PointerEvent} event - The pointer went down
	 * @param {object} subject - What is under it
	 */
	function onPointerdown(event, subject) {
		if (!event.isPrimary || event.button !== 0) {
			return
		}
		end()
		const point = { x: event.clientX, y: event.clientY }
		press = {
			subject,
			element: event.currentTarget,
			pointerId: event.pointerId,
			touch: event.pointerType === 'touch',
			start: point,
			point,
		}
		listen('addEventListener')
		if (press.touch) {
			press.timer = setTimeout(begin, LONG_PRESS)
		}
	}

	/**
	 * @param {PointerEvent} event - The pointer moved
	 */
	function onPointermove(event) {
		if (event.pointerId !== press?.pointerId || press.cancelled) {
			return
		}
		if (!press.touch && event.buttons === 0) {
			// The button went up where the page could not see it, such as in a menu.
			end()
			return
		}
		press.point = { x: event.clientX, y: event.clientY }
		if (drag.value) {
			update()
			return
		}
		const distance = Math.hypot(press.point.x - press.start.x, press.point.y - press.start.y)
		if (press.touch && distance > TOUCH_TOLERANCE) {
			// The user is scrolling.
			end()
		} else if (!press.touch && distance > MOUSE_TOLERANCE) {
			begin()
		}
	}

	/**
	 * @param {PointerEvent} event - The pointer went up
	 */
	function onPointerup(event) {
		if (event.pointerId !== press?.pointerId) {
			return
		}
		const finished = drag.value
		if (finished || press.cancelled) {
			// Browsers send a click right after this, to the thing or to what is around it.
			suppressClick = true
			setTimeout(() => {
				suppressClick = false
			}, 50)
		}
		end()
		if (finished) {
			drop(finished.subject, finished.target)
		}
	}

	/**
	 * @param {Event} event - A touch that would scroll, or a long press that would open a menu
	 */
	function preventWhileDragging(event) {
		if (drag.value || (event.type === 'contextmenu' && press?.touch)) {
			event.preventDefault()
		}
	}

	/**
	 * @return {boolean} Whether a click is meant as one, and not the end of a drag
	 */
	function isClick() {
		return !suppressClick
	}

	onBeforeUnmount(end)

	return {
		drag,
		isClick,
		onPointerdown,
		listeners: {
			touchmove: preventWhileDragging,
			contextmenu: preventWhileDragging,
		},
	}
}
