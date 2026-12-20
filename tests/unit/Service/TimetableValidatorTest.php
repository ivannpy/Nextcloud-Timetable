<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Exception\UnsupportedVersionException;
use OCA\Timetable\Service\TimetableValidator;
use OCA\Timetable\Tests\unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimetableValidatorTest extends TestCase {
	private TimetableValidator $validator;

	protected function setUp(): void {
		$this->validator = new TimetableValidator();
	}

	public function testKeepsOnlyAnArchivedTrue(): void {
		$validator = new TimetableValidator();
		self::assertSame(Fixtures::document(['archived' => true]), $validator->validate(Fixtures::document(['archived' => true])));
		self::assertSame(Fixtures::document(), $validator->validate(Fixtures::document(['archived' => false])));
		$this->expectExceptionMessage('must be true or false');
		$validator->validate(Fixtures::document(['archived' => 1]));
	}

	public function testValidDocumentIsUnchanged(): void {
		$document = Fixtures::document(['startDate' => '2026-08-10', 'endDate' => '2026-11-27', 'firstDay' => 7]);

		self::assertSame($document, $this->validator->validate($document));
	}

	public function testNormalizes(): void {
		$document = $this->validator->validate([
			'schemaVersion' => 1,
			'id' => strtoupper(Fixtures::ID),
			'name' => "  Term\u{0}\n1 ",
			'days' => [5, 1, 5],
			'unknown' => '<script>',
			'activities' => [[
				'id' => strtoupper(Fixtures::ACTIVITY_ID),
				'name' => 'Maths',
				'color' => '#ABCDEF',
				'notes' => "one\r\ntwo\u{7}",
			]],
		]);

		self::assertSame(Fixtures::document([
			'name' => 'Term 1',
			'days' => [1, 5],
			'activities' => [[
				'id' => Fixtures::ACTIVITY_ID,
				'name' => 'Maths',
				'color' => '#abcdef',
				'notes' => "one\ntwo",
				'sessions' => [],
			]],
		]), $document);
	}

	public function testNewerVersionIsToldApart(): void {
		$this->expectException(UnsupportedVersionException::class);
		$this->validator->validate(Fixtures::document(['schemaVersion' => 2]));
	}

	public static function invalidDocuments(): iterable {
		$session = static fn (array $values): array
			=> Fixtures::document(['activities' => [Fixtures::activity(['sessions' => [Fixtures::session($values)]])]]);
		$activity = static fn (array $values): array => Fixtures::document(['activities' => [Fixtures::activity($values)]]);

		yield 'no version' => ['schemaVersion', []];
		yield 'version as text' => ['schemaVersion', Fixtures::document(['schemaVersion' => '1'])];
		yield 'bad ID' => ['id', Fixtures::document(['id' => '../../etc/passwd'])];
		yield 'ID with line break' => ['id', Fixtures::document(['id' => Fixtures::ID . "\n"])];
		yield 'empty name' => ['name', Fixtures::document(['name' => " \t"])];
		yield 'invisible name' => ['name', Fixtures::document(['name' => "\u{a0}\u{200b}\u{3000}"])];
		yield 'long name' => ['name', Fixtures::document(['name' => str_repeat('ñ', 101)])];
		yield 'name as list' => ['name', Fixtures::document(['name' => ['x']])];
		yield 'broken UTF-8' => ['name', Fixtures::document(['name' => "\xff"])];
		yield 'impossible date' => ['startDate', Fixtures::document(['startDate' => '2026-02-30'])];
		yield 'dates in wrong order' => ['endDate', Fixtures::document(['startDate' => '2026-02-02', 'endDate' => '2026-02-01'])];
		yield 'no days' => ['days', Fixtures::document(['days' => []])];
		yield 'week from Saturday' => ['firstDay', Fixtures::document(['firstDay' => 6])];
		yield 'first day as text' => ['firstDay', Fixtures::document(['firstDay' => '7'])];
		yield 'eighth day' => ['days[0]', Fixtures::document(['days' => [8]])];
		yield 'no activities' => ['activities', array_diff_key(Fixtures::document(), ['activities' => true])];
		yield 'activities as object' => ['activities', Fixtures::document(['activities' => ['a' => Fixtures::activity()]])];
		yield 'activity as text' => ['activities[0]', Fixtures::document(['activities' => ['x']])];
		yield 'same activity twice' => ['activities[1].id', Fixtures::document(['activities' => [Fixtures::activity(['sessions' => []]), Fixtures::activity()]])];
		yield 'too many activities' => ['activities', Fixtures::document(['activities' => array_fill(0, 101, Fixtures::activity())])];
		yield 'markup in color' => ['activities[0].color', $activity(['color' => '"/><script>'])];
		yield 'color with line break' => ['activities[0].color', $activity(['color' => "#123456\n"])];
		yield 'session as number' => ['activities[0].sessions[0]', $activity(['sessions' => [3]])];
		yield 'day zero' => ['activities[0].sessions[0].day', $session(['day' => 0])];
		yield 'time without leading zero' => ['activities[0].sessions[0].start', $session(['start' => '9:00'])];
		yield 'hour 24' => ['activities[0].sessions[0].end', $session(['end' => '24:00'])];
		yield 'ends when it starts' => ['activities[0].sessions[0].end', $session(['end' => '10:00'])];
	}

	#[DataProvider('invalidDocuments')]
	public function testRejects(string $field, array $document): void {
		try {
			$this->validator->validate($document);
			self::fail('The document was accepted');
		} catch (InvalidTimetableException $e) {
			self::assertSame($field, $e->field);
		}
	}
}
