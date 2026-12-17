<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\ResponseDefinitions;

/**
 * Keeps the numbers by which task apps sort (`X-APPLE-SORT-ORDER`) in step with the order of the tasks.
 *
 * The order of the array is the one that counts. The numbers are stored because other apps get a new
 * version of every task whose number changes: after a move, only the moved task should get another one.
 *
 * @psalm-import-type TimetableTask from ResponseDefinitions
 */
final class TaskOrder {
	/** Leaves room to move tasks to the top, and between two others. */
	private const FIRST = 1_048_576;
	private const STEP = 1024;
	/** Other apps may store the numbers with 32 bits. */
	public const MAX = 2_147_483_647;

	/**
	 * Gives a number to the tasks that have none or the wrong one.
	 *
	 * @param list<TimetableTask> $tasks
	 * @param list<TimetableTask> $old the tasks before the change, because clients need not send the numbers
	 * @return list<TimetableTask>
	 */
	public static function number(array $tasks, array $old = []): array {
		$known = array_column($old, 'caldavOrder', 'id');
		$numbers = self::repair(array_map(
			static fn (array $task): ?int => $task['caldavOrder'] ?? $known[$task['id']] ?? null,
			$tasks,
		));
		foreach ($numbers as $index => $number) {
			$tasks[$index]['caldavOrder'] = $number;
		}
		return array_values($tasks);
	}

	/**
	 * Puts a task where its number says. Another app with the same number is about to change the other task.
	 *
	 * @param list<TimetableTask> $tasks the other tasks, with numbers
	 * @param TimetableTask $task
	 * @return list<TimetableTask>
	 */
	public static function insert(array $tasks, array $task): array {
		$position = count($tasks);
		foreach ($tasks as $index => $other) {
			if ($other['caldavOrder'] >= $task['caldavOrder']) {
				$position = $index;
				break;
			}
		}
		array_splice($tasks, $position, 0, [$task]);
		return $tasks;
	}

	/**
	 * @param list<?int> $numbers
	 * @return list<int> numbers that never go down, with as few changes as possible
	 */
	private static function repair(array $numbers): array {
		$kept = self::longestOrdered($numbers);
		$result = [];
		$previous = null;
		foreach ([...$kept, null] as $index) {
			$end = $index ?? count($numbers);
			$missing = $end - count($result);
			$next = $index === null ? null : $numbers[$index];
			$step = $next === null ? self::STEP : intdiv($next - ($previous ?? -1), $missing + 1);
			if ($missing > 0 && $step < 1) {
				return self::fresh(count($numbers));
			}
			$start = $previous ?? ($next === null ? self::FIRST - self::STEP : -1);
			for ($i = 1; $i <= $missing; $i++) {
				$result[] = $start + $i * $step;
			}
			if ($next !== null) {
				$result[] = $previous = $next;
			}
		}
		return $result !== [] && max($result) > self::MAX ? self::fresh(count($numbers)) : $result;
	}

	/**
	 * @return list<int>
	 */
	private static function fresh(int $count): array {
		return $count === 0 ? [] : range(self::FIRST, self::FIRST + ($count - 1) * self::STEP, self::STEP);
	}

	/**
	 * The most tasks that can keep their number.
	 *
	 * @param list<?int> $numbers
	 * @return list<int> their positions
	 */
	private static function longestOrdered(array $numbers): array {
		$length = [];
		$before = [];
		$last = null;
		foreach ($numbers as $index => $number) {
			if ($number === null) {
				continue;
			}
			[$length[$index], $before[$index]] = [1, null];
			foreach ($length as $other => $otherLength) {
				if ($other !== $index && $numbers[$other] <= $number && $otherLength >= $length[$index]) {
					[$length[$index], $before[$index]] = [$otherLength + 1, $other];
				}
			}
			if ($last === null || $length[$index] > $length[$last]) {
				$last = $index;
			}
		}
		$result = [];
		for (; $last !== null; $last = $before[$last]) {
			$result[] = $last;
		}
		return array_reverse($result);
	}
}
