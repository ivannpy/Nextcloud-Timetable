<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Service\TaskOrder;
use OCA\Timetable\Tests\unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TaskOrderTest extends TestCase {
	private static function tasks(?int ...$numbers): array {
		return array_map(
			static fn (int $index): array => Fixtures::task(['id' => "task-$index", 'caldavOrder' => $numbers[$index]]),
			array_keys($numbers),
		);
	}

	public static function orders(): iterable {
		yield 'nothing' => [[], []];
		yield 'a new list' => [[null, null], [1_048_576, 1_049_600]];
		yield 'a new task' => [[10, 20, null], [10, 20, 1044]];
		yield 'the last one went up' => [[10, 40, 20, 30], [10, 15, 20, 30]];
		yield 'the first one went down' => [[20, 30, 10, 40], [20, 30, 35, 40]];
		yield 'to the top' => [[40, 10, 20], [4, 10, 20]];
		yield 'equal numbers of another app stay' => [[10, 20, 20, 30], [10, 20, 20, 30]];
		yield 'no room' => [[10, 30, 11, 12], [1_048_576, 1_049_600, 1_050_624, 1_051_648]];
		yield 'too large' => [[TaskOrder::MAX, null], [1_048_576, 1_049_600]];
	}

	#[DataProvider('orders')]
	public function testNumbersFollowTheOrder(array $before, array $after): void {
		self::assertSame($after, array_column(TaskOrder::number(self::tasks(...$before)), 'caldavOrder'));
	}

	public function testClientsNeedNotSendTheNumbers(): void {
		$old = self::tasks(10, 20, 30);
		$sent = array_map(static fn (array $task): array => ['caldavOrder' => null] + $task, [$old[1], $old[0], $old[2]]);
		self::assertCount(2, array_intersect([10, 20, 30], array_column(TaskOrder::number($sent, $old), 'caldavOrder')));
	}

	public function testAnotherAppMovesATask(): void {
		$task = Fixtures::task(['id' => 'moved', 'caldavOrder' => 20]);
		self::assertSame(
			['task-0', 'moved', 'task-1', 'task-2'],
			array_column(TaskOrder::insert(self::tasks(10, 20, 30), $task), 'id'),
		);
	}
}
