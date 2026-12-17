<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\Service\TimetableService;
use OCA\Timetable\Service\TimetableStorage;
use OCA\Timetable\Tests\unit\Fixtures;
use OCP\Config\IUserConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TimetableServiceTest extends TestCase {
	private const OTHER_ID = '3f2a9c1e-0b1d-4c5e-8f00-00000000000f';

	private TimetableStorage&MockObject $storage;
	private IUserConfig&MockObject $userConfig;
	private ILockingProvider&MockObject $lockingProvider;
	private TimetableService $service;

	protected function setUp(): void {
		$this->storage = $this->createMock(TimetableStorage::class);
		$this->userConfig = $this->createMock(IUserConfig::class);
		$this->lockingProvider = $this->createMock(ILockingProvider::class);
		$this->service = new TimetableService($this->storage, $this->userConfig, $this->lockingProvider);
	}

	private function stored(string $id = Fixtures::ID, string $etag = 'v1'): StoredDocument {
		return new StoredDocument(Fixtures::document(['id' => $id]), $etag, 0, "Timetables/$id.json");
	}

	private function has(StoredDocument ...$timetables): void {
		$this->storage->method('list')->willReturn(new Listing(array_values($timetables), [], count($timetables)));
	}

	public function testUpdatesTheExpectedVersion(): void {
		$this->has($this->stored());
		$this->storage->expects(self::once())->method('update')->willReturn($this->stored(etag: 'v2'));

		self::assertSame('v2', $this->service->update('alice', Fixtures::document(), 'v1')->etag);
	}

	public function testDoesNotOverwriteAnotherChange(): void {
		$this->has($this->stored(etag: 'v2'));
		$this->storage->expects(self::never())->method('update');
		// The lock must not survive the failure.
		$this->lockingProvider->expects(self::once())->method('acquireLock');
		$this->lockingProvider->expects(self::once())->method('releaseLock');

		try {
			$this->service->update('alice', Fixtures::document(), 'v1');
			self::fail('The change was accepted');
		} catch (ConflictException $e) {
			self::assertSame('v2', $e->currentEtag);
		}
	}

	public function testDoesNotDeleteAnotherVersion(): void {
		$this->has($this->stored(etag: 'v2'));
		$this->storage->expects(self::never())->method('delete');

		$this->expectException(ConflictException::class);
		$this->service->delete('alice', Fixtures::ID, 'v1');
	}

	public function testDoesNotCreateTheSameIdTwice(): void {
		$this->has($this->stored());
		$this->storage->expects(self::never())->method('create');

		$this->expectException(ConflictException::class);
		$this->service->create('alice', Fixtures::document());
	}

	public function testFirstTimetableBecomesActive(): void {
		$this->has();
		$this->storage->method('create')->willReturn($this->stored());
		$this->userConfig->expects(self::once())->method('setValueString')
			->with('alice', 'timetable', 'active_timetable', Fixtures::ID);

		$this->service->create('alice', Fixtures::document());
	}

	public function testNewTimetableDoesNotReplaceTheActiveOne(): void {
		$this->has($this->stored(self::OTHER_ID));
		$this->storage->method('create')->willReturn($this->stored());
		$this->userConfig->expects(self::once())->method('setValueString')
			->with('alice', 'timetable', 'active_timetable', self::OTHER_ID);

		$this->service->create('alice', Fixtures::document());
	}

	public function testUnreadableFilesDoNotCountAsDeleted(): void {
		$this->storage->method('list')->willReturn(new Listing([], [['fileName' => 'x.json', 'reason' => 'unreadable']], 1));

		$this->expectException(StorageException::class);
		$this->service->get('alice', Fixtures::ID);
	}

	public function testDamagedFilesDoNotCountAsDeleted(): void {
		$problem = ['fileName' => 'x.json', 'reason' => 'invalid', 'id' => Fixtures::ID];
		$this->storage->method('list')->willReturn(new Listing([], [$problem], 1));
		$this->storage->expects(self::never())->method('create');

		foreach ([
			fn () => $this->service->get('alice', Fixtures::ID),
			fn () => $this->service->create('alice', Fixtures::document()),
		] as $operation) {
			try {
				$operation();
				self::fail('The damaged file was ignored');
			} catch (StorageException $e) {
				self::assertSame(StorageException::UNAVAILABLE, $e->reason);
			}
		}
		$this->expectException(TimetableNotFoundException::class);
		$this->service->get('alice', self::OTHER_ID);
	}

	public function testWaitsForAnotherChange(): void {
		$this->has($this->stored());
		$this->storage->method('update')->willReturn($this->stored(etag: 'v2'));
		$attempts = 0;
		$this->lockingProvider->method('acquireLock')->willReturnCallback(static function () use (&$attempts): void {
			if (++$attempts < 3) {
				throw new LockedException('timetable');
			}
		});

		self::assertSame('v2', $this->service->update('alice', Fixtures::document(), 'v1')->etag);
	}

	public function testActiveFallsBackToTheFirst(): void {
		$this->userConfig->method('getValueString')->willReturn('gone');
		$first = $this->stored();

		self::assertSame($first, $this->service->active('alice', new Listing([$first, $this->stored(self::OTHER_ID)], [], 1)));
		self::assertNull($this->service->active('alice', new Listing([], [], 1)));
	}

	public function testActiveIsNotReplacedWhileItMayExist(): void {
		$this->userConfig->method('getValueString')->willReturn('unreadable');
		$this->storage->method('list')->willReturn(
			new Listing([$this->stored()], [['fileName' => 'x.json', 'reason' => 'unreadable']], 1),
		);

		$this->expectException(StorageException::class);
		$this->service->getActive('alice');
	}

	public function testNoActiveTimetable(): void {
		$this->has();

		$this->expectException(TimetableNotFoundException::class);
		$this->service->getActive('alice');
	}

	public function testOnlyExistingTimetablesBecomeActive(): void {
		$this->has();
		$this->userConfig->expects(self::never())->method('setValueString');

		$this->expectException(TimetableNotFoundException::class);
		$this->service->setActive('alice', Fixtures::ID);
	}

	public function testTidiesUpOnlyWithTheLock(): void {
		$old = new StoredDocument(Fixtures::document(), 'v1', 0, 'old.json');
		$this->storage->method('list')->willReturn(new Listing([$old], [], 1));
		$this->storage->expects(self::never())->method('tidy');
		$this->lockingProvider->method('acquireLock')->willThrowException(new LockedException('timetable'));

		self::assertSame([$old], $this->service->list('alice')->documents);
	}
}
