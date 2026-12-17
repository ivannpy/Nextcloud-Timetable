<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Dashboard;

use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Service\Agenda;
use OCA\Timetable\Service\TimetableService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Dashboard\IAPIWidget;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IDateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Lock\LockedException;

/**
 * Shows the next activities on the dashboard, and in the dashboard widgets of the
 * official mobile clients, which use the same API.
 *
 * @psalm-import-type AgendaItem from Agenda
 */
class UpcomingActivitiesWidget implements IAPIWidget, IAPIWidgetV2, IIconWidget, IReloadableWidget {
	public function __construct(
		private readonly TimetableService $service,
		private readonly Agenda $agenda,
		private readonly ITimeFactory $timeFactory,
		private readonly IDateTimeZone $timeZone,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urlGenerator,
	) {
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('Upcoming activities');
	}

	#[\Override]
	public function getOrder(): int {
		return 20;
	}

	#[\Override]
	public function getIconClass(): string {
		return 'icon-calendar-dark';
	}

	#[\Override]
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg'),
		);
	}

	#[\Override]
	public function getUrl(): string {
		return $this->urlGenerator->linkToRouteAbsolute('timetable.page.index');
	}

	#[\Override]
	public function getReloadInterval(): int {
		return 300;
	}

	#[\Override]
	public function load(): void {
	}

	/**
	 * @return list<WidgetItem>
	 */
	#[\Override]
	public function getItems(string $userId, ?string $since = null, int $limit = 7): array {
		try {
			$timetable = $this->service->active($userId, $this->service->list($userId));
		} catch (StorageException|LockedException) {
			return [];
		}
		if ($timetable === null) {
			return [];
		}

		$timestamp = $this->timeFactory->getTime();
		$now = (new \DateTimeImmutable('@' . $timestamp))
			->setTimezone($this->timeZone->getTimeZone($timestamp, $userId));
		return array_map(
			fn (array $item): WidgetItem => $this->toWidgetItem($item, $now),
			$this->agenda->upcoming($timetable->document, $now, $limit),
		);
	}

	#[\Override]
	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		return new WidgetItems(
			$this->getItems($userId, $since, $limit),
			$this->l10n->t('No upcoming activities'),
		);
	}

	/**
	 * @param AgendaItem $item
	 */
	private function toWidgetItem(array $item, \DateTimeImmutable $now): WidgetItem {
		return new WidgetItem(
			$item['activity']['name'],
			$this->day($item['start'], $now) . ' ' . $this->time($item['start']) . '–' . $this->time($item['end']),
			$this->getUrl(),
			$this->urlGenerator->linkToRouteAbsolute(
				'timetable.page.dot',
				['color' => ltrim($item['activity']['color'], '#')],
			),
			(string)$item['start']->getTimestamp(),
		);
	}

	private function day(\DateTimeImmutable $start, \DateTimeImmutable $now): string {
		return match ($start->format('Y-m-d')) {
			$now->format('Y-m-d') => $this->l10n->t('Today'),
			$now->modify('+1 day')->format('Y-m-d') => $this->l10n->t('Tomorrow'),
			default => (string)$this->l10n->l(
				'weekdayName',
				\DateTime::createFromImmutable($start),
				['width' => 'wide'],
			),
		};
	}

	private function time(\DateTimeImmutable $time): string {
		return (string)$this->l10n->l('time', \DateTime::createFromImmutable($time), ['width' => 'short']);
	}
}
