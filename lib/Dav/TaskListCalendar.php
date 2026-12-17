<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Dav;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCA\Timetable\Service\TaskListService;
use OCA\Timetable\Service\TaskListValidator;
use OCA\Timetable\Service\TaskOrder;
use OCP\IL10N;
use OCP\Lock\LockedException;
use Sabre\CalDAV\CalendarQueryValidator;
use Sabre\CalDAV\Plugin;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\Exception\Conflict;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\InsufficientStorage;
use Sabre\DAV\Exception\Locked;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\Exception\PreconditionFailed;
use Sabre\DAV\Exception\ServiceUnavailable;
use Sabre\DAV\PropPatch;
use Sabre\DAVACL\IACL;
use Sabre\VObject\Reader;

/**
 * A list of tasks as a CalDAV calendar.
 *
 * @psalm-import-type TimetableTask from ResponseDefinitions
 * @psalm-import-type TimetableTaskList from ResponseDefinitions
 */
class TaskListCalendar extends ExternalCalendar implements IACL {
	/**
	 * @param StoredDocument<TimetableTaskList> $list
	 */
	public function __construct(
		private readonly TaskListService $service,
		private readonly TaskListValidator $validator,
		private readonly TodoConverter $converter,
		private readonly IL10N $l10n,
		private readonly string $userId,
		private readonly string $principal,
		private readonly \DateTimeZone $timeZone,
		private StoredDocument $list,
	) {
		parent::__construct(Application::APP_ID, $list->id());
	}

	public function id(): string {
		return $this->list->id();
	}

	/**
	 * The scheduling of the server asks every calendar that gets a new object.
	 */
	public function isShared(): bool {
		return false;
	}

	#[\Override]
	public function getOwner() {
		return $this->principal;
	}

	#[\Override]
	public function getGroup() {
		return null;
	}

	#[\Override]
	public function getACL() {
		return [
			['privilege' => '{DAV:}read', 'principal' => $this->principal, 'protected' => true],
			['privilege' => '{DAV:}write', 'principal' => $this->principal, 'protected' => true],
		];
	}

	#[\Override]
	public function setACL(array $acl) {
		throw new Forbidden('Setting ACL is not supported on this node');
	}

	#[\Override]
	public function getSupportedPrivilegeSet() {
		return null;
	}

	#[\Override]
	public function getLastModified() {
		return $this->list->modifiedAt;
	}

	#[\Override]
	public function getProperties($properties) {
		return [
			'{DAV:}displayname' => $this->list->name(),
			'{' . Plugin::NS_CALENDARSERVER . '}getctag' => $this->list->etag,
			'{' . Plugin::NS_CALDAV . '}supported-calendar-component-set' => new SupportedCalendarComponentSet(['VTODO']),
		];
	}

	#[\Override]
	public function propPatch(PropPatch $propPatch) {
		$propPatch->handle('{DAV:}displayname', function (mixed $name): bool {
			$this->change(static fn (array $list): array => ['name' => $name] + $list);
			return true;
		});
	}

	/**
	 * Moves the file to the trash bin, like the app does.
	 */
	#[\Override]
	public function delete() {
		$this->translate(fn () => $this->service->delete($this->userId, $this->list->id(), $this->list->etag));
	}

	#[\Override]
	public function getChild($name) {
		// Other apps ask for the tasks one by one, so only the one they ask for is translated.
		foreach ($this->list->document['tasks'] as $task) {
			if (self::nameOf($task) === $name) {
				return $this->child($task);
			}
		}
		throw new NotFound('There is no such task');
	}

	/**
	 * @return list<TaskObject>
	 */
	#[\Override]
	public function getChildren() {
		return array_map($this->child(...), $this->list->document['tasks']);
	}

	/**
	 * @param TimetableTask $task
	 */
	private function child(array $task): TaskObject {
		return new TaskObject(
			$this,
			$this->principal,
			self::nameOf($task),
			$this->converter->toCalendar($task, $this->list->document['createdAt'], $this->timeZone),
			$this->list->modifiedAt,
		);
	}

	#[\Override]
	public function childExists($name) {
		try {
			$this->getChild($name);
			return true;
		} catch (NotFound) {
			return false;
		}
	}

	#[\Override]
	public function createFile($name, $data = null) {
		return $this->saveTask($name, $data, null);
	}

	#[\Override]
	public function calendarQuery(array $filters) {
		$validator = new CalendarQueryValidator();
		$names = [];
		foreach ($this->getChildren() as $task) {
			$calendar = Reader::read($task->get());
			if ($validator->validate($calendar, $filters)) {
				$names[] = $task->getName();
			}
			// Circular references keep PHP from freeing the memory.
			$calendar->destroy();
		}
		return $names;
	}

	/**
	 * @param resource|string|null $data
	 * @param ?string $etag version of the task that the other app knows, or null for a new one
	 * @return ?string ETag of the task, or null if it is not stored exactly like it was sent
	 */
	public function saveTask(string $name, mixed $data, ?string $etag): ?string {
		$data = is_resource($data) ? (string)stream_get_contents($data) : (string)$data;
		$this->change(function (array $list) use ($name, $data, $etag): array {
			$index = $this->indexOf($list, $name, $etag);
			$task = $this->converter->toTask(
				$data, $name, $index === null ? null : $list['tasks'][$index], $this->timeZone, $this->l10n->t('Untitled'),
			);
			$order = $this->converter->orderOf($data);
			if ($index !== null) {
				$before = $this->converter->orderOf($this->converter->toCalendar($list['tasks'][$index], $list['createdAt'], $this->timeZone));
				$list['tasks'][$index] = $task;
				if ($order !== null && $order !== $before) {
					// The user moved it in the other app.
					array_splice($list['tasks'], $index, 1);
					$list['tasks'] = TaskOrder::insert(TaskOrder::number($list['tasks']), $task);
				}
			} else {
				if (count($list['tasks']) >= TaskListValidator::MAX_TASKS) {
					throw new InsufficientStorage('The list has too many tasks');
				}
				if (in_array($task['id'], array_column($list['tasks'], 'id'), true)) {
					throw new Conflict('The list already has a task with this UID');
				}
				$list['tasks'] = $order === null
					? [...$list['tasks'], $task]
					: TaskOrder::insert(TaskOrder::number($list['tasks']), $task);
			}
			return $list;
		});
		$saved = $this->getChild($name);
		return $saved->get() === $data ? $saved->getETag() : null;
	}

	public function deleteTask(string $name, string $etag): void {
		$this->change(function (array $list) use ($name, $etag): array {
			$index = $this->indexOf($list, $name, $etag);
			if ($index !== null) {
				array_splice($list['tasks'], $index, 1);
			}
			return $list;
		});
	}

	/**
	 * @param TimetableTaskList $list
	 */
	private function indexOf(array $list, string $name, ?string $etag): ?int {
		foreach ($list['tasks'] as $index => $task) {
			if (self::nameOf($task) !== $name) {
				continue;
			}
			$data = $this->converter->toCalendar($task, $list['createdAt'], $this->timeZone);
			if ($etag !== TaskObject::etag($data)) {
				throw new PreconditionFailed('The task was changed in the meantime');
			}
			return $index;
		}
		return null;
	}

	/**
	 * @param TimetableTask $task
	 */
	private static function nameOf(array $task): string {
		return $task['caldav']['name'] ?? $task['id'] . '.ics';
	}

	/**
	 * Applies the change to the newest version, because other tasks of the list may have changed.
	 *
	 * @param \Closure(TimetableTaskList): array<string, mixed> $change
	 */
	private function change(\Closure $change): void {
		$this->translate(function () use ($change): void {
			for ($attempt = 1; ; $attempt++) {
				$document = $this->validator->validate($change($this->list->document));
				try {
					$this->list = $this->service->update($this->userId, $document, $this->list->etag);
					return;
				} catch (ConflictException $e) {
					if ($attempt === 5) {
						throw $e;
					}
					$this->list = $this->service->get($this->userId, $this->list->id());
				}
			}
		});
	}

	private function translate(\Closure $operation): void {
		try {
			$operation();
		} catch (InvalidTimetableException $e) {
			throw new Forbidden($e->field . ' ' . $e->getMessage());
		} catch (TimetableNotFoundException) {
			throw new NotFound('The list does not exist');
		} catch (ConflictException) {
			throw new PreconditionFailed('The list was changed in the meantime');
		} catch (LockedException) {
			throw new Locked();
		} catch (StorageException $e) {
			throw match ($e->reason) {
				StorageException::LIMIT_REACHED, StorageException::NOT_SAVED => new InsufficientStorage($e->getMessage()),
				StorageException::UNAVAILABLE => new ServiceUnavailable($e->getMessage()),
				default => new Forbidden($e->getMessage()),
			};
		}
	}
}
