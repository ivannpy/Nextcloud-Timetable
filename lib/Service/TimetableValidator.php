<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\ResponseDefinitions;

/**
 * Checks timetables. See docs/format.md for the format.
 *
 * @psalm-import-type TimetableDocument from ResponseDefinitions
 * @psalm-import-type TimetableActivity from ResponseDefinitions
 * @psalm-import-type TimetableSession from ResponseDefinitions
 * @extends DocumentValidator<TimetableDocument>
 */
class TimetableValidator extends DocumentValidator {
	public const SCHEMA_VERSION = 1;

	public const MAX_ACTIVITIES = 100;
	public const MAX_SESSIONS = 50;

	private const DEFAULT_COLOR = '#0072b1';

	/**
	 * @param array<array-key, mixed> $input
	 * @return TimetableDocument
	 * @throws InvalidTimetableException
	 */
	#[\Override]
	public function validate(array $input): array {
		$this->checkVersion($input, self::SCHEMA_VERSION);

		$startDate = $this->date($input, 'startDate');
		$endDate = $this->date($input, 'endDate');
		if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
			throw new InvalidTimetableException('endDate', 'must not be before startDate');
		}

		// Without this check, a typo in the key would look like an empty timetable.
		if (!isset($input['activities'])) {
			throw new InvalidTimetableException('activities', 'is missing');
		}

		// Clients address activities and sessions by ID, so an ID is used only once.
		$seen = [];
		$activities = [];
		foreach ($this->list($input, 'activities', '', self::MAX_ACTIVITIES) as $index => $activity) {
			$activities[] = $this->validateActivity($activity, "activities[$index].", $seen);
		}

		return [
			'schemaVersion' => self::SCHEMA_VERSION,
			'id' => $this->id($input, ''),
			'name' => $this->text($input, 'name', '', self::MAX_NAME_LENGTH, required: true),
			'startDate' => $startDate,
			'endDate' => $endDate,
			'days' => $this->days($input),
			'firstDay' => $this->firstDay($input),
			'activities' => $activities,
		] + $this->archived($input);
	}

	/**
	 * @param array<string, true> $seen
	 * @return TimetableActivity
	 */
	private function validateActivity(mixed $activity, string $path, array &$seen): array {
		if (!is_array($activity)) {
			throw new InvalidTimetableException(rtrim($path, '.'), 'must be an object');
		}

		$id = $this->uniqueId($activity, $path, $seen);
		$sessions = [];
		foreach ($this->list($activity, 'sessions', $path, self::MAX_SESSIONS) as $index => $session) {
			$sessions[] = $this->validateSession($session, "{$path}sessions[$index].", $seen);
		}

		return [
			'id' => $id,
			'name' => $this->text($activity, 'name', $path, self::MAX_NAME_LENGTH, required: true),
			'color' => $this->color($activity, $path),
			'notes' => $this->text($activity, 'notes', $path, self::MAX_NOTES_LENGTH, multiline: true),
			'sessions' => $sessions,
		];
	}

	/**
	 * @param array<string, true> $seen
	 * @return TimetableSession
	 */
	private function validateSession(mixed $session, string $path, array &$seen): array {
		if (!is_array($session)) {
			throw new InvalidTimetableException(rtrim($path, '.'), 'must be an object');
		}

		$start = $this->time($session, 'start', $path);
		$end = $this->time($session, 'end', $path);
		if ($end <= $start) {
			throw new InvalidTimetableException($path . 'end', 'must be after start');
		}

		return [
			'id' => $this->uniqueId($session, $path, $seen),
			'day' => $this->day($session['day'] ?? null, $path . 'day'),
			'start' => $start,
			'end' => $end,
		];
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	private function color(array $input, string $path): string {
		$color = $input['color'] ?? self::DEFAULT_COLOR;
		if (!is_string($color) || preg_match('/\A#[0-9a-f]{6}\z/i', $color) !== 1) {
			throw new InvalidTimetableException($path . 'color', 'must look like #1a2b3c');
		}
		return strtolower($color);
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	private function time(array $input, string $key, string $path): string {
		$time = $input[$key] ?? null;
		if (!is_string($time) || preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $time) !== 1) {
			throw new InvalidTimetableException($path . $key, 'must be a time between 00:00 and 23:59');
		}
		return $time;
	}

	/**
	 * @return int<1, 7>
	 */
	private function day(mixed $day, string $path): int {
		if (!is_int($day) || $day < 1 || $day > 7) {
			throw new InvalidTimetableException($path, 'must be a day from 1 (Monday) to 7 (Sunday)');
		}
		return $day;
	}

	/**
	 * @param array<array-key, mixed> $input
	 * @return 1|7
	 */
	private function firstDay(array $input): int {
		$day = $input['firstDay'] ?? 1;
		if ($day !== 1 && $day !== 7) {
			throw new InvalidTimetableException('firstDay', 'must be 1 (Monday) or 7 (Sunday)');
		}
		return $day;
	}

	/**
	 * @param array<array-key, mixed> $input
	 * @return list<int<1, 7>>
	 */
	private function days(array $input): array {
		if (!isset($input['days'])) {
			return [1, 2, 3, 4, 5];
		}
		$days = [];
		foreach ($this->list($input, 'days', '', 7) as $index => $day) {
			$day = $this->day($day, "days[$index]");
			$days[$day] = $day;
		}
		if ($days === []) {
			throw new InvalidTimetableException('days', 'must not be empty');
		}
		sort($days);
		return $days;
	}

}
