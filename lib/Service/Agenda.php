<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\ResponseDefinitions;

/**
 * Finds the next sessions of a timetable.
 *
 * Times in a timetable are wall clock times without a time zone: an activity at
 * 10:00 is at 10:00 wherever the user is. The time zone comes from the caller.
 *
 * @psalm-import-type TimetableDocument from ResponseDefinitions
 * @psalm-import-type TimetableActivity from ResponseDefinitions
 * @psalm-import-type TimetableSession from ResponseDefinitions
 * @psalm-type AgendaItem = array{
 *     activity: TimetableActivity,
 *     session: TimetableSession,
 *     start: \DateTimeImmutable,
 *     end: \DateTimeImmutable,
 * }
 */
class Agenda {
	/**
	 * @param TimetableDocument $timetable
	 * @return list<AgendaItem> the next time of each session, unless it is after the last day
	 */
	public function upcoming(array $timetable, \DateTimeImmutable $now, int $limit): array {
		$items = [];
		for ($offset = 0; $offset <= 7; $offset++) {
			$day = $now->setTime(0, 0)->modify("+$offset days");
			$date = $day->format('Y-m-d');
			if (($timetable['startDate'] !== null && $date < $timetable['startDate'])
				|| ($timetable['endDate'] !== null && $date > $timetable['endDate'])) {
				continue;
			}
			foreach ($this->onDay($timetable, $day, $now) as $item) {
				// An activity that is running now takes place again in seven days.
				$items[$item['session']['id']] ??= $item;
			}
		}
		return array_slice(array_values($items), 0, max(0, $limit));
	}

	/**
	 * @param TimetableDocument $timetable
	 * @return list<AgendaItem>
	 */
	private function onDay(array $timetable, \DateTimeImmutable $day, \DateTimeImmutable $now): array {
		$items = [];
		foreach ($timetable['activities'] as $activity) {
			foreach ($activity['sessions'] as $session) {
				if ($session['day'] !== (int)$day->format('N')) {
					continue;
				}
				$end = $this->at($day, $session['end']);
				if ($end > $now) {
					$items[] = [
						'activity' => $activity,
						'session' => $session,
						'start' => $this->at($day, $session['start']),
						'end' => $end,
					];
				}
			}
		}
		usort($items, /**
			 * @param AgendaItem $a
			 * @param AgendaItem $b
			 */ static fn (array $a, array $b): int
			=> [$a['start'], $a['end'], $a['activity']['name']] <=> [$b['start'], $b['end'], $b['activity']['name']]);
		return $items;
	}

	private function at(\DateTimeImmutable $day, string $time): \DateTimeImmutable {
		[$hour, $minute] = explode(':', $time);
		return $day->setTime((int)$hour, (int)$minute);
	}
}
