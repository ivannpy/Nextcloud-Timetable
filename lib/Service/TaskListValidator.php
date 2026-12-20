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
 * Checks lists of tasks. See docs/format.md for the format.
 *
 * @psalm-import-type TimetableTask from ResponseDefinitions
 * @psalm-import-type TimetableTaskList from ResponseDefinitions
 * @extends DocumentValidator<TimetableTaskList>
 */
class TaskListValidator extends DocumentValidator {
	public const SCHEMA_VERSION = 1;

	public const MAX_TASKS = 500;
	public const MAX_TITLE_LENGTH = 250;
	public const MAX_CALDAV_NAME_LENGTH = 250;
	public const MAX_CALDAV_LENGTH = 16 * 1024;

	#[\Override]
	public function validate(array $input): array {
		$this->checkVersion($input, self::SCHEMA_VERSION);

		// Without this check, a timetable would look like an empty list.
		if (!isset($input['tasks'])) {
			throw new InvalidTimetableException('tasks', 'is missing');
		}

		$seen = [];
		$tasks = [];
		foreach ($this->list($input, 'tasks', '', self::MAX_TASKS) as $index => $task) {
			$tasks[] = $this->validateTask($task, "tasks[$index].", $seen);
		}

		return [
			'schemaVersion' => self::SCHEMA_VERSION,
			'id' => $this->id($input, ''),
			'name' => $this->text($input, 'name', '', self::MAX_NAME_LENGTH, required: true),
			'createdAt' => $this->timestamp($input, 'createdAt', '')
				?? throw new InvalidTimetableException('createdAt', 'is missing'),
			'tasks' => $tasks,
		] + $this->archived($input);
	}

	/**
	 * @param array<string, true> $seen
	 * @return TimetableTask
	 */
	private function validateTask(mixed $task, string $path, array &$seen): array {
		if (!is_array($task)) {
			throw new InvalidTimetableException(rtrim($path, '.'), 'must be an object');
		}
		return [
			'id' => $this->uniqueId($task, $path, $seen),
			'title' => $this->text($task, 'title', $path, self::MAX_TITLE_LENGTH, required: true),
			'notes' => $this->text($task, 'notes', $path, self::MAX_NOTES_LENGTH, multiline: true),
			'due' => $this->date($task, 'due', $path),
			'completedAt' => $this->timestamp($task, 'completedAt', $path),
			'caldav' => $this->caldav($task['caldav'] ?? null, $path . 'caldav'),
			'caldavOrder' => $this->caldavOrder($task['caldavOrder'] ?? null),
		];
	}

	/**
	 * What another app saved with CalDAV. Other clients do not need to understand it.
	 *
	 * @return ?array{name: string, data: ?string}
	 */
	private function caldav(mixed $caldav, string $path): ?array {
		if ($caldav === null) {
			return null;
		}
		if (!is_array($caldav)) {
			throw new InvalidTimetableException($path, 'must be an object');
		}
		$name = $caldav['name'] ?? null;
		$data = $caldav['data'] ?? null;
		if (!is_string($name) || preg_match('/\A[^\/\p{Cc}]+\z/u', $name) !== 1
			|| mb_strlen($name, 'UTF-8') > self::MAX_CALDAV_NAME_LENGTH) {
			throw new InvalidTimetableException($path . '.name', 'must be the name of a file');
		}
		if ($data !== null && (!is_string($data)
			|| !mb_check_encoding($data, 'UTF-8')
			|| strlen($data) > self::MAX_CALDAV_LENGTH)) {
			throw new InvalidTimetableException($path . '.data', 'must be a short string');
		}
		return ['name' => $name, 'data' => $data];
	}

	/**
	 * The server can always find a new number, so a wrong one is no reason to refuse the list.
	 */
	private function caldavOrder(mixed $order): ?int {
		return is_int($order) && $order >= 0 && $order <= TaskOrder::MAX ? $order : null;
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	private function timestamp(array $input, string $key, string $path): ?string {
		$time = $input[$key] ?? null;
		if ($time === null) {
			return null;
		}
		// Fractions of a second are allowed, but not kept.
		if (!is_string($time)
			|| preg_match('/\A(\d{4})-(\d{2})-(\d{2})T((?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d)(?:\.\d{1,9})?Z\z/', $time, $parts) !== 1
			|| !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
			throw new InvalidTimetableException($path . $key, 'must be a UTC time such as 2026-08-10T09:30:00Z');
		}
		return "$parts[1]-$parts[2]-$parts[3]T$parts[4]Z";
	}
}
