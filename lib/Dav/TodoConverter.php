<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Dav;

use OCA\Timetable\ResponseDefinitions;
use OCA\Timetable\Service\TaskListValidator;
use OCA\Timetable\Service\TaskOrder;
use Sabre\DAV\Exception\BadRequest;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VTodo;
use Sabre\VObject\ParseException;
use Sabre\VObject\Property\ICalendar\DateTime;
use Sabre\VObject\Reader;

/**
 * Translates between tasks and iCalendar.
 *
 * The app knows less than iCalendar: priorities, alarms or subtasks, for example. So a task keeps what the
 * other app sent, and only what changed here since then is replaced in it.
 *
 * @psalm-import-type TimetableTask from ResponseDefinitions
 */
class TodoConverter {
	private const ORDER = 'X-APPLE-SORT-ORDER';
	private const UUID = '/\A[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/';

	/**
	 * @param TimetableTask $task
	 * @param string $createdAt of the list. The result must only depend on the stored values, because its
	 *                          hash tells other apps whether the task changed.
	 */
	public function toCalendar(array $task, string $createdAt, \DateTimeZone $timeZone): string {
		$data = $task['caldav']['data'] ?? null;
		$calendar = null;
		if ($data !== null) {
			try {
				$calendar = $this->parse($data);
			} catch (BadRequest) {
				// Someone edited the file by hand.
			}
		}
		if ($calendar === null) {
			$data = null;
			$calendar = new VCalendar(['PRODID' => '-//Timetable//Nextcloud//EN']);
			$calendar->add('VTODO', ['UID' => $task['id'], 'DTSTAMP' => new \DateTimeImmutable($createdAt)]);
		}

		$todo = $this->todo($calendar);
		$known = $this->values($todo, $timeZone, $task);
		$changed = $data === null;
		if ($task['title'] !== $known['title']) {
			$todo->SUMMARY = $task['title'];
			$changed = true;
		}
		if ($task['notes'] !== $known['notes']) {
			unset($todo->DESCRIPTION);
			if ($task['notes'] !== '') {
				$todo->DESCRIPTION = $task['notes'];
			}
			$changed = true;
		}
		if ($task['due'] !== $known['due']) {
			// A start or an alarm belongs to the old date.
			unset($todo->DUE, $todo->DTSTART, $todo->DURATION, $todo->VALARM);
			if ($task['due'] !== null) {
				$todo->add('DUE', str_replace('-', '', $task['due']), ['VALUE' => 'DATE']);
			}
			$changed = true;
		}
		if ($task['completedAt'] !== $known['completedAt']) {
			unset($todo->COMPLETED, $todo->{'PERCENT-COMPLETE'});
			$todo->STATUS = $task['completedAt'] === null ? 'NEEDS-ACTION' : 'COMPLETED';
			if ($task['completedAt'] !== null) {
				$todo->add('COMPLETED', new \DateTimeImmutable($task['completedAt']));
				$todo->add('PERCENT-COMPLETE', '100');
			}
			$changed = true;
		}
		if ($task['caldavOrder'] !== null && $task['caldavOrder'] !== $this->order($todo)) {
			$todo->{self::ORDER} = (string)$task['caldavOrder'];
			$changed = true;
		}
		$result = $changed ? $calendar->serialize() : (string)$data;
		// Circular references keep PHP from freeing the memory.
		$calendar->destroy();
		return $result;
	}

	/**
	 * @param ?TimetableTask $old the task before, or null for a new one
	 * @return TimetableTask
	 * @throws BadRequest
	 */
	public function toTask(string $data, string $name, ?array $old, \DateTimeZone $timeZone, string $untitled): array {
		$calendar = $this->parse($data);
		$todo = $this->todo($calendar);
		$values = $this->values($todo, $timeZone, $old);
		$uid = strtolower((string)$todo->UID);
		$order = $this->order($todo);
		$calendar->destroy();

		return [
			'id' => $old['id'] ?? (preg_match(self::UUID, $uid) === 1 ? $uid : $this->idFor($uid)),
			'title' => $values['title'] === '' ? $untitled : $values['title'],
			'notes' => $values['notes'],
			'due' => $values['due'],
			'completedAt' => $values['completedAt'],
			'caldav' => [
				'name' => $name,
				'data' => strlen($data) > TaskListValidator::MAX_CALDAV_LENGTH ? null : $data,
			],
			'caldavOrder' => $order ?? $old['caldavOrder'] ?? null,
		];
	}

	/**
	 * The number by which other apps sort, or null if there is none.
	 *
	 * @throws BadRequest
	 */
	public function orderOf(string $data): ?int {
		$calendar = $this->parse($data);
		$order = $this->order($this->todo($calendar));
		$calendar->destroy();
		return $order;
	}

	private function order(VTodo $todo): ?int {
		$order = trim((string)$todo->{self::ORDER});
		return preg_match('/\A\d{1,10}\z/', $order) === 1 && (int)$order <= TaskOrder::MAX ? (int)$order : null;
	}

	/**
	 * What the app understands of a VTODO.
	 *
	 * @param ?TimetableTask $task
	 * @return array{title: string, notes: string, due: ?string, completedAt: ?string}
	 */
	private function values(VTodo $todo, \DateTimeZone $timeZone, ?array $task): array {
		$due = null;
		if ($todo->DUE instanceof DateTime) {
			$date = $todo->DUE->getDateTime($timeZone);
			// A time in UTC can be on another day for the user. Any other time zone is the one of the task.
			$due = ($date->getTimezone()->getName() === 'UTC' && $todo->DUE->hasTime() ? $date->setTimezone($timeZone) : $date)
				->format('Y-m-d');
		}
		$completedAt = null;
		if ($todo->COMPLETED instanceof DateTime) {
			$completedAt = $todo->COMPLETED->getDateTime($timeZone)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
		} elseif (strtoupper((string)$todo->STATUS) === 'COMPLETED') {
			$completedAt = $task['completedAt'] ?? gmdate('Y-m-d\TH:i:s\Z');
		}
		return [
			'title' => $this->text((string)$todo->SUMMARY, TaskListValidator::MAX_TITLE_LENGTH, false),
			'notes' => $this->text((string)$todo->DESCRIPTION, TaskListValidator::MAX_NOTES_LENGTH, true),
			'due' => $due,
			'completedAt' => $completedAt,
		];
	}

	/**
	 * Cleans the text like `DocumentValidator`, but shortens it instead of refusing it.
	 */
	private function text(string $text, int $length, bool $multiline): string {
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = $multiline
			? preg_replace('/[^\P{Cc}\n\t]/u', '', $text)
			: preg_replace('/\p{Cc}+/u', ' ', $text);
		$text = trim(mb_substr(trim((string)$text), 0, $length, 'UTF-8'));
		return $multiline || preg_match('/[^\p{Z}\p{C}]/u', $text) === 1 ? $text : '';
	}

	/**
	 * @throws BadRequest
	 */
	private function parse(string $data): VCalendar {
		try {
			$calendar = Reader::read($data);
		} catch (ParseException $e) {
			throw new BadRequest('This is not iCalendar: ' . $e->getMessage());
		}
		if (!$calendar instanceof VCalendar || count($calendar->select('VTODO')) === 0) {
			throw new BadRequest('The list only holds tasks');
		}
		return $calendar;
	}

	private function todo(VCalendar $calendar): VTodo {
		$todos = $calendar->select('VTODO');
		foreach ($todos as $todo) {
			// The others are exceptions of a task that repeats.
			if ($todo instanceof VTodo && !isset($todo->{'RECURRENCE-ID'})) {
				return $todo;
			}
		}
		$todo = reset($todos);
		if (!$todo instanceof VTodo) {
			throw new BadRequest('The list only holds tasks');
		}
		return $todo;
	}

	/**
	 * A UUID that is always the same for this UID.
	 */
	private function idFor(string $uid): string {
		$hash = sha1('timetable/' . $uid);
		return sprintf(
			'%s-%s-5%s-a%s-%s',
			substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 13, 3), substr($hash, 17, 3), substr($hash, 20, 12),
		);
	}
}
