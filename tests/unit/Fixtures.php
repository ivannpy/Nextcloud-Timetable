<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit;

final class Fixtures {
	public const ID = '3f2a9c1e-0b1d-4c5e-8f00-000000000001';
	public const ACTIVITY_ID = '3f2a9c1e-0b1d-4c5e-8f00-000000000002';
	public const SESSION_ID = '3f2a9c1e-0b1d-4c5e-8f00-000000000003';

	/**
	 * A valid timetable with Maths on Monday from 10:00 to 12:00.
	 */
	public static function document(array $values = []): array {
		return [
			'schemaVersion' => 1,
			'id' => self::ID,
			'name' => 'Term 1',
			'startDate' => null,
			'endDate' => null,
			'days' => [1, 2, 3, 4, 5],
			'firstDay' => 1,
			'activities' => [self::activity()],
			...$values,
		];
	}

	public static function activity(array $values = []): array {
		return [
			'id' => self::ACTIVITY_ID,
			'name' => 'Maths',
			'color' => '#0072b1',
			'notes' => '',
			'sessions' => [self::session()],
			...$values,
		];
	}

	public static function session(array $values = []): array {
		return [
			'id' => self::SESSION_ID,
			'day' => 1,
			'start' => '10:00',
			'end' => '12:00',
			...$values,
		];
	}

	public static function taskList(array $values = []): array {
		return [
			'schemaVersion' => 1,
			'id' => self::ID,
			'name' => '2026-12-17',
			'createdAt' => '2026-12-17T19:30:00Z',
			'tasks' => [self::task()],
			...$values,
		];
	}

	public static function task(array $values = []): array {
		return [
			'id' => self::ACTIVITY_ID,
			'title' => 'Buy milk',
			'notes' => '',
			'due' => '2026-12-18',
			'completedAt' => null,
			'caldav' => null,
			'caldavOrder' => null,
			...$values,
		];
	}
}
