<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

/**
 * Finds the day that a list of tasks is named after.
 *
 * Every client does the same without a connection, so this does not depend on the language of the user
 * or on the data of the platform. The rules are in docs/format.md, with cases in docs/lists-for-today.json.
 */
final readonly class DayName {
	private const SPANISH = [
		'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
		'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
	];
	private const ENGLISH = [
		'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
		'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
	];
	/** The names of the months by the pattern that they belong to */
	private const PATTERNS = [
		'(?<day>[0-9]{1,2}) de (?<month>[a-z]+)(?: del? (?<year>[0-9]{4}))?' => self::SPANISH,
		'(?<month>[a-z]+) (?<day>[0-9]{1,2})(?:,? (?<year>[0-9]{4}))?' => self::ENGLISH,
		'(?<day>[0-9]{1,2}) (?<month>[a-z]+)(?:,? (?<year>[0-9]{4}))?' => self::ENGLISH,
		'(?<year>[0-9]{4})-(?<month>[0-9]{2})-(?<day>[0-9]{2})' => [],
	];

	private function __construct(
		/** Such as `2026-12-17` */
		public string $day,
		/** Whether there is nothing else in the name */
		public bool $isWholeName,
	) {
	}

	/**
	 * @param string $createdAt when the list was made, which tells the year if the name does not
	 */
	public static function find(string $name, string $createdAt): ?self {
		$name = mb_strtolower(trim(preg_replace('/[\s\p{Zs}]+/u', ' ', $name) ?? ''), 'UTF-8');
		foreach (self::PATTERNS as $pattern => $months) {
			if (preg_match('/\A' . $pattern . '(?![\p{L}\p{N}])/u', $name, $found, PREG_UNMATCHED_AS_NULL) !== 1) {
				continue;
			}
			$month = $months[(string)$found['month']] ?? (int)$found['month'];
			$day = self::day($found['year'] ?? null, $month, (int)$found['day'], $createdAt);
			return $day === null ? null : new self($day, $found[0] === $name);
		}
		return null;
	}

	/**
	 * Without a year, it is the one that puts the day closest to when the list was made.
	 */
	private static function day(?string $year, int $month, int $day, string $createdAt): ?string {
		$created = new \DateTimeImmutable(substr($createdAt, 0, 10), new \DateTimeZone('UTC'));
		$thisYear = (int)$created->format('Y');
		$best = null;
		$bestDistance = PHP_INT_MAX;
		foreach ($year === null ? [$thisYear - 1, $thisYear, $thisYear + 1] : [(int)$year] as $candidate) {
			if ($candidate < 1 || !checkdate($month, $day, $candidate)) {
				continue;
			}
			$text = sprintf('%04d-%02d-%02d', $candidate, $month, $day);
			$distance = (int)(new \DateTimeImmutable($text, new \DateTimeZone('UTC')))->diff($created)->days;
			if ($distance < $bestDistance) {
				[$best, $bestDistance] = [$text, $distance];
			}
		}
		return $best;
	}
}
