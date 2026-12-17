<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\Service\DayName;
use OCA\Timetable\Service\TaskListService;
use OCA\Timetable\Service\TaskListStorage;
use OCA\Timetable\Tests\unit\Fixtures;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IDateTimeZone;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the cases that the web interface and the native clients also have to pass.
 */
class TaskListServiceTest extends TestCase {
	private static function cases(string $key): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../docs/lists-for-today.json'), true, flags: JSON_THROW_ON_ERROR)[$key];
	}

	public static function names(): iterable {
		foreach (self::cases('names') as $case) {
			yield $case['name'] . ' in ' . substr($case['createdAt'], 0, 4) => [$case];
		}
	}

	#[DataProvider('names')]
	public function testFindsTheDayInAName(array $case): void {
		self::assertSame($case['day'], DayName::find($case['name'], $case['createdAt'])?->day);
	}

	public static function shown(): iterable {
		foreach (self::cases('shown') as $case) {
			yield $case['why'] => [$case];
		}
	}

	#[DataProvider('shown')]
	public function testChoosesTheListForWidgets(array $case): void {
		$service = $this->service($case['chosenId'] ?? '', $case['followsToday'], '2000-01-01T00:00:00Z');
		$lists = array_column(self::cases('lists'), null, 'id');

		self::assertSame($case['shownId'], $service->active(
			'alice', self::listing(...array_map(static fn (string $id): array => $lists[$id], $case['lists'])), $case['today'],
		)?->id());
	}

	public function testUsesTheTimeZoneOfTheUser(): void {
		$listing = self::listing(
			['id' => 'a', 'name' => '2026-12-17', 'createdAt' => '2026-12-17T08:00:00Z'],
			['id' => 'b', 'name' => '2026-12-18', 'createdAt' => '2026-12-17T09:00:00Z'],
		);
		// It is still December 17 in Mexico.
		$service = $this->service('', true, '2026-12-18T03:00:00Z');
		self::assertSame('a', $service->active('alice', $listing)?->id());
		self::assertSame('a', $service->active('alice', $listing, 'tomorrow')?->id());
		self::assertSame('b', $service->active('alice', $listing, '2026-12-18')?->id());
	}

	public function testDoesNotReplaceAChosenListThatIsDamaged(): void {
		$problem = ['fileName' => 'x.json', 'reason' => 'invalid', 'id' => 'x'];
		$list = self::listing(['id' => 'a', 'name' => '2026-12-17', 'createdAt' => '2026-12-17T08:00:00Z'])->documents;
		self::assertNull($this->service('x', true, '2026-12-17T20:00:00Z')->active('alice', new Listing($list, [$problem], 2)));
	}

	private static function listing(array ...$lists): Listing {
		return new Listing(array_map(
			static fn (array $list): StoredDocument => new StoredDocument(Fixtures::taskList($list), 'v1', 0, 'Tasks/x.json'),
			array_values($lists),
		), [], count($lists));
	}

	private function service(string $chosenId, bool $followsToday, string $now): TaskListService {
		$userConfig = $this->createMock(IUserConfig::class);
		$userConfig->method('getValueString')->willReturn($chosenId);
		$userConfig->method('getValueBool')->willReturn($followsToday);
		$timeZone = $this->createMock(IDateTimeZone::class);
		$timeZone->method('getTimeZone')->willReturn(new \DateTimeZone('America/Mexico_City'));
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn((int)strtotime($now));
		return new TaskListService(
			$this->createMock(TaskListStorage::class), $userConfig, $this->createMock(ILockingProvider::class), $timeZone, $timeFactory,
		);
	}
}
