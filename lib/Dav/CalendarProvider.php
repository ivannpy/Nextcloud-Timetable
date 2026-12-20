<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Dav;

use OCA\DAV\CalDAV\Integration\ExternalCalendar;
use OCA\DAV\CalDAV\Integration\ICalendarProvider;
use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCA\Timetable\Service\TaskListService;
use OCA\Timetable\Service\TaskListValidator;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use Sabre\DAV\Exception\ServiceUnavailable;

/**
 * Shows each list of tasks as a CalDAV calendar, for Nextcloud Tasks, Reminders of Apple and others.
 *
 * The files stay the only copy of the data, so there is nothing to keep in sync. Only for users who turned
 * it on in the settings, because the Calendar app of Nextcloud would show the lists too.
 *
 * @psalm-import-type TimetableTaskList from ResponseDefinitions
 */
class CalendarProvider implements ICalendarProvider {
	private const PRINCIPAL = 'principals/users/';

	public function __construct(
		private readonly TaskListService $service,
		private readonly TaskListValidator $validator,
		private readonly TodoConverter $converter,
		private readonly IRequest $request,
		private readonly IConfig $config,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function getAppId(): string {
		return Application::APP_ID;
	}

	/**
	 * @return list<ExternalCalendar>
	 */
	#[\Override]
	public function fetchAllForCalendarHome(string $principalUri): array {
		$userId = $this->userId($principalUri);
		if ($userId === null) {
			return [];
		}
		try {
			$listing = $this->lists($userId);
		} catch (StorageException|LockedException $e) {
			// The other calendars of the user still have to work.
			$this->logger->info('The lists of tasks are not available: {error}', ['error' => $e->getMessage()]);
			return [];
		}
		return array_map(
			fn (StoredDocument $list): TaskListCalendar => $this->calendar($userId, $principalUri, $list),
			$listing->documents,
		);
	}

	#[\Override]
	public function hasCalendarInCalendarHome(string $principalUri, string $calendarUri): bool {
		return $this->getCalendarInCalendarHome($principalUri, $calendarUri) !== null;
	}

	#[\Override]
	public function getCalendarInCalendarHome(string $principalUri, string $calendarUri): ?ExternalCalendar {
		$userId = $this->userId($principalUri);
		if ($userId === null) {
			return null;
		}
		try {
			$listing = $this->lists($userId);
		} catch (StorageException|LockedException $e) {
			throw new ServiceUnavailable($e->getMessage());
		}
		$list = $listing->find($calendarUri);
		if ($list === null && $listing->mayHave($calendarUri)) {
			// Other apps would delete their copy if this looked like a deleted list.
			throw new ServiceUnavailable('The file of this list can not be read');
		}
		return $list === null ? null : $this->calendar($userId, $principalUri, $list);
	}

	private function userId(string $principalUri): ?string {
		if (!str_starts_with($principalUri, self::PRINCIPAL)) {
			return null;
		}
		$userId = substr($principalUri, strlen(self::PRINCIPAL));
		return $this->service->usesCalDav($userId) ? $userId : null;
	}

	/**
	 * @return Listing<TimetableTaskList>
	 * @throws LockedException
	 * @throws StorageException
	 */
	private function lists(string $userId): Listing {
		if ($this->isChange()) {
			$this->service->hold($userId);
		}
		return $this->service->list($userId);
	}

	/**
	 * @param StoredDocument<TimetableTaskList> $list
	 */
	private function calendar(string $userId, string $principalUri, StoredDocument $list): TaskListCalendar {
		return new TaskListCalendar(
			$this->service, $this->validator, $this->converter, $this->l10n, $userId, $principalUri, $this->timeZone($userId), $list,
		);
	}

	/**
	 * Whether the request changes one of these calendars, and not only reads them.
	 */
	private function isChange(): bool {
		return !in_array($this->request->getMethod(), ['GET', 'HEAD', 'OPTIONS', 'PROPFIND', 'REPORT'], true)
			&& str_contains($this->request->getRequestUri(), '/app-generated--' . Application::APP_ID . '--');
	}

	private function timeZone(string $userId): \DateTimeZone {
		try {
			return new \DateTimeZone($this->config->getUserValue($userId, 'core', 'timezone') ?: 'UTC');
		} catch (\Exception) {
			return new \DateTimeZone('UTC');
		}
	}
}
