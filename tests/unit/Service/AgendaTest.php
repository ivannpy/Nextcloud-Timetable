<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Service\Agenda;
use OCA\Timetable\Tests\unit\Fixtures;
use PHPUnit\Framework\TestCase;

class AgendaTest extends TestCase {
	private const ZONE = 'America/Mexico_City';

	/**
	 * @return list<string> start times of the sessions that were found
	 */
	private function upcoming(array $document, string $now, int $limit = 10, string $zone = self::ZONE): array {
		$items = (new Agenda())->upcoming($document, new \DateTimeImmutable($now, new \DateTimeZone($zone)), $limit);
		return array_map(static fn (array $item): string => $item['start']->format('Y-m-d H:i'), $items);
	}

	public function testIncludesTheRunningSession(): void {
		// 10 August 2026 is a Monday.
		self::assertSame(['2026-08-10 10:00'], $this->upcoming(Fixtures::document(), '2026-08-10 11:59'));
	}

	public function testMovesOnWhenTheSessionEnds(): void {
		self::assertSame(['2026-08-17 10:00'], $this->upcoming(Fixtures::document(), '2026-08-10 12:00'));
	}

	public function testSortsAndLimits(): void {
		$document = Fixtures::document(['activities' => [
			Fixtures::activity(['sessions' => [
				Fixtures::session(['id' => 'a', 'day' => 3]),
				Fixtures::session(['id' => 'b', 'day' => 2, 'start' => '09:00']),
				Fixtures::session(['id' => 'c', 'day' => 2, 'start' => '08:00', 'end' => '08:30']),
			]]),
		]]);

		self::assertSame(
			['2026-08-11 08:00', '2026-08-11 09:00'],
			$this->upcoming($document, '2026-08-10 12:00', 2),
		);
	}

	public function testStaysWithinTheTerm(): void {
		$document = Fixtures::document(['startDate' => '2026-08-17', 'endDate' => '2026-08-20']);

		self::assertSame([], $this->upcoming($document, '2026-08-09 09:00'));
		self::assertSame(['2026-08-17 10:00'], $this->upcoming($document, '2026-08-12 09:00'));
		self::assertSame([], $this->upcoming($document, '2026-08-18 09:00'));
	}

	public function testKeepsWallClockTimeWhenTheClocksChange(): void {
		// Madrid leaves summer time on Sunday, 25 October 2026.
		$document = Fixtures::document();

		self::assertSame(['2026-10-26 10:00'], $this->upcoming($document, '2026-10-24 18:00', 10, 'Europe/Madrid'));
	}
}
