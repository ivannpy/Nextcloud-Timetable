<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Service\TaskListValidator;
use OCA\Timetable\Tests\unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TaskListValidatorTest extends TestCase {
	public function testKeepsAValidList(): void {
		$list = Fixtures::taskList();

		self::assertSame($list, (new TaskListValidator())->validate($list));
	}

	public function testKeepsOnlyAnArchivedTrue(): void {
		$validator = new TaskListValidator();
		self::assertSame(Fixtures::taskList(['archived' => true]), $validator->validate(Fixtures::taskList(['archived' => true])));
		self::assertSame(Fixtures::taskList(), $validator->validate(Fixtures::taskList(['archived' => false])));
		$this->expectExceptionMessage('must be true or false');
		$validator->validate(Fixtures::taskList(['archived' => 'yes']));
	}

	public function testNormalizes(): void {
		$list = (new TaskListValidator())->validate(Fixtures::taskList([
			'createdAt' => '2026-12-17T19:30:00.123Z',
			'more' => 1,
			'tasks' => [['id' => strtoupper(Fixtures::ACTIVITY_ID), 'title' => " Buy\nmilk "]],
		]));

		self::assertSame(Fixtures::taskList(['createdAt' => '2026-12-17T19:30:00Z', 'tasks' => [[
			'id' => Fixtures::ACTIVITY_ID,
			'title' => 'Buy milk',
			'notes' => '',
			'due' => null,
			'completedAt' => null,
			'caldav' => null,
			'caldavOrder' => null,
		]]]), $list);
	}

	public static function invalid(): iterable {
		yield 'a timetable' => ['tasks', Fixtures::document()];
		yield 'no date' => ['createdAt', Fixtures::taskList(['createdAt' => null])];
		yield 'local time' => ['createdAt', Fixtures::taskList(['createdAt' => '2026-12-17T19:30:00+01:00'])];
		yield 'no title' => ['tasks[0].title', Fixtures::taskList(['tasks' => [Fixtures::task(['title' => ' '])]])];
		yield 'impossible date' => ['tasks[0].due', Fixtures::taskList(['tasks' => [Fixtures::task(['due' => '2026-02-30'])]])];
		yield 'path as a name' => [
			'tasks[0].caldav.name',
			Fixtures::taskList(['tasks' => [Fixtures::task(['caldav' => ['name' => '../x', 'data' => null]])]]),
		];
		yield 'ID used twice' => ['tasks[1].id', Fixtures::taskList(['tasks' => [Fixtures::task(), Fixtures::task()]])];
		yield 'too many' => ['tasks', Fixtures::taskList(['tasks' => array_fill(0, TaskListValidator::MAX_TASKS + 1, [])])];
	}

	#[DataProvider('invalid')]
	public function testRefuses(string $field, array $list): void {
		try {
			(new TaskListValidator())->validate($list);
			self::fail('The list was accepted');
		} catch (InvalidTimetableException $e) {
			self::assertSame($field, $e->field);
		}
	}
}
