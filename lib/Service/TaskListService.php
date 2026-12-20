<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IDateTimeZone;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * @psalm-import-type TimetableTaskList from ResponseDefinitions
 * @extends DocumentService<TimetableTaskList>
 */
class TaskListService extends DocumentService {
	private const FOLLOWS_TODAY = 'follows_today';
	private const CALDAV = 'caldav';

	public function __construct(
		TaskListStorage $storage,
		private readonly IUserConfig $userConfig,
		ILockingProvider $lockingProvider,
		private readonly IDateTimeZone $timeZone,
		private readonly ITimeFactory $timeFactory,
	) {
		parent::__construct($storage, $userConfig, $lockingProvider);
	}

	#[\Override]
	protected function activeKey(): string {
		return 'active_task_list';
	}

	/**
	 * The list that widgets show. Clients decide the same without a connection, see "Widgets" in docs/api.md.
	 *
	 * @param Listing<TimetableTaskList> $listing
	 * @param ?string $today the day on the clock of the client, or null to use the time zone of the user
	 * @return ?StoredDocument<TimetableTaskList>
	 */
	#[\Override]
	public function active(string $userId, Listing $listing, ?string $today = null): ?StoredDocument {
		$active = parent::active($userId, $listing);
		if ($active === null || !$this->followsToday($userId)) {
			return $active;
		}
		$today = $this->day($userId, $today);
		if ($active->id() === $this->chosenId($userId) && in_array(self::dayOf($active)?->day, [null, $today], true)) {
			// The user wants to see this one on every day, or it is one of several for today.
			return $active;
		}
		return $this->forDay($listing, $today) ?? $active;
	}

	/**
	 * @return StoredDocument<TimetableTaskList>
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 */
	public function getActiveFor(string $userId, ?string $today): StoredDocument {
		$listing = $this->list($userId);
		return $this->active($userId, $listing, $today) ?? throw $this->missing($listing, $this->chosenId($userId));
	}

	/**
	 * Whether widgets switch to the list that is named after the current day.
	 */
	public function followsToday(string $userId): bool {
		return $this->userConfig->getValueBool($userId, Application::APP_ID, self::FOLLOWS_TODAY, true, lazy: true);
	}

	public function setFollowsToday(string $userId, bool $followsToday): void {
		$this->userConfig->setValueBool($userId, Application::APP_ID, self::FOLLOWS_TODAY, $followsToday, lazy: true);
	}

	/**
	 * Whether the lists are also calendars over CalDAV. They are off unless the user turns them on,
	 * because the Calendar app of Nextcloud shows every calendar, also these.
	 */
	public function usesCalDav(string $userId): bool {
		return $this->userConfig->getValueBool($userId, Application::APP_ID, self::CALDAV, false, lazy: true);
	}

	public function setUsesCalDav(string $userId, bool $usesCalDav): void {
		$this->userConfig->setValueBool($userId, Application::APP_ID, self::CALDAV, $usesCalDav, lazy: true);
	}

	#[\Override]
	protected function complete(array $document, ?StoredDocument $current): array {
		$document['tasks'] = TaskOrder::number($document['tasks'], $current?->document['tasks'] ?? []);
		return $document;
	}

	/**
	 * The newest one, because a list is often only for one day.
	 */
	#[\Override]
	protected function defaultActive(Listing $listing): ?StoredDocument {
		$lists = $listing->documents;
		usort($lists, static fn (StoredDocument $a, StoredDocument $b): int
			=> $b->document['createdAt'] <=> $a->document['createdAt'] ?: strcmp($a->id(), $b->id()));
		return $lists[0] ?? null;
	}

	/**
	 * If there are several for that day, "17 de diciembre" goes before "17 de diciembre (2)", and then the
	 * one that was made first.
	 *
	 * @param Listing<TimetableTaskList> $listing
	 * @return ?StoredDocument<TimetableTaskList>
	 */
	private function forDay(Listing $listing, string $day): ?StoredDocument {
		$first = null;
		$firstRank = [];
		foreach ($listing->documents as $list) {
			$named = self::dayOf($list);
			if ($named === null || $named->day !== $day) {
				continue;
			}
			$rank = [$named->isWholeName ? 0 : 1, $list->document['createdAt'], $list->id()];
			if ($first === null || $rank < $firstRank) {
				[$first, $firstRank] = [$list, $rank];
			}
		}
		return $first;
	}

	/**
	 * @param StoredDocument<TimetableTaskList> $list
	 */
	private static function dayOf(StoredDocument $list): ?DayName {
		return DayName::find($list->name(), $list->document['createdAt']);
	}

	private function day(string $userId, ?string $today): string {
		if ($today !== null && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $today) === 1) {
			return $today;
		}
		$now = $this->timeFactory->getTime();
		return (new \DateTimeImmutable('@' . $now))->setTimezone($this->timeZone->getTimeZone($now, $userId))->format('Y-m-d');
	}

	/**
	 * Forgets the choice of the user.
	 */
	public function clearActive(string $userId): void {
		$this->storeActive($userId, '');
	}
}
