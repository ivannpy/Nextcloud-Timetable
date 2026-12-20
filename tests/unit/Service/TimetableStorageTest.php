<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Tests\unit\Service;

use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Service\TimetableStorage;
use OCA\Timetable\Service\TimetableValidator;
use OCA\Timetable\Tests\unit\Fixtures;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Lock\LockContext;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IConfig;
use OCP\IUser;
use OCP\Lock\LockedException;
use OCP\Lockdown\ILockdownManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Covers reading. Writing is covered against a real server in tests/api.
 */
class TimetableStorageTest extends TestCase {
	private const OTHER_ID = '3f2a9c1e-0b1d-4c5e-8f00-0000000000ff';

	private Folder&MockObject $userFolder;
	private Folder&MockObject $folder;
	private Folder&MockObject $subfolder;
	private TimetableStorage $storage;
	private bool $canAccessFiles = true;
	private ILockManager&MockObject $lockManager;

	protected function setUp(): void {
		$this->userFolder = $this->createMock(Folder::class);
		$this->folder = $this->createMock(Folder::class);
		$this->subfolder = $this->createMock(Folder::class);
		$filenameValidator = $this->createMock(IFilenameValidator::class);
		$filenameValidator->method('sanitizeFilename')->willReturnArgument(0);
		$this->subfolder->method('getNonExistingName')->willReturnArgument(0);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('alice')->willReturn($this->userFolder);
		$lockdownManager = $this->createMock(ILockdownManager::class);
		$lockdownManager->method('canAccessFilesystem')->willReturnCallback(fn (): bool => $this->canAccessFiles);
		$config = $this->createMock(IConfig::class);
		$this->lockManager = $this->createMock(ILockManager::class);
		$config->method('getSystemValueString')->with('instanceid')->willReturn('oc1');
		$this->storage = new TimetableStorage($rootFolder, $filenameValidator, new TimetableValidator(), new NullLogger(), $lockdownManager, $config, $this->lockManager);
	}

	private function file(int $id, string $name, string $content, ?int $size = null): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		$file->method('getSize')->willReturn($size ?? strlen($content));
		$file->method('getContent')->willReturn($content);
		$file->method('getMTime')->willReturn(0);
		return $file;
	}

	private function contains(File ...$files): void {
		$this->folders(files: $files);
	}

	/**
	 * @param list<File> $files in the folder for timetables
	 * @param list<File> $rootFiles in the "Timetable" folder itself
	 * @param list<File> $taskLists
	 */
	private function folders(array $files = [], array $rootFiles = [], array $taskLists = []): void {
		$tasks = $this->createMock(Folder::class);
		$tasks->method('getDirectoryListing')->willReturn($taskLists);
		$this->userFolder->method('get')->with('.Timetable')->willReturn($this->folder);
		$this->folder->method('getDirectoryListing')->willReturn([$this->subfolder, $tasks, ...$rootFiles]);
		$this->subfolder->method('getDirectoryListing')->willReturn($files);
		$all = ['Timetables' => $this->subfolder, 'Tasks' => $tasks];
		foreach ($files as $file) {
			$all['Timetables/' . $file->getName()] = $file;
		}
		foreach ($rootFiles as $file) {
			$all[$file->getName()] = $file;
		}
		$this->folder->method('get')->willReturnCallback(
			static fn (string $path): Node => $all[$path] ?? throw new NotFoundException(),
		);
	}

	private static function json(array $values = []): string {
		return json_encode(Fixtures::document($values), JSON_THROW_ON_ERROR);
	}

	public function testNoFolderMeansNoTimetables(): void {
		$this->userFolder->method('get')->willThrowException(new NotFoundException());
		$this->userFolder->expects(self::never())->method('newFolder');

		self::assertSame([], $this->storage->list('alice')->documents);
	}

	public function testHidesTheFolderOfOlderVersions(): void {
		$old = $this->createMock(Folder::class);
		$documents = $this->createMock(Folder::class);
		$documents->method('getName')->willReturn('Timetables');
		$old->method('getDirectoryListing')->willReturn([$documents]);
		$this->userFolder->method('getPath')->willReturn('/alice/files');
		$this->userFolder->method('get')->willReturnCallback(
			static fn (string $name): Node => $name === 'Timetable' ? $old : throw new NotFoundException(),
		);
		$old->expects(self::once())->method('move')->with('/alice/files/.Timetable')->willReturn($this->folder);
		$this->folder->method('getDirectoryListing')->willReturn([]);
		$this->folder->method('get')->willThrowException(new NotFoundException());

		self::assertSame([], $this->storage->list('alice')->documents);
	}

	public function testLeavesAFolderOfTheUserWithTheOldName(): void {
		$old = $this->createMock(Folder::class);
		$notes = $this->createMock(File::class);
		$notes->method('getName')->willReturn('notes.txt');
		$old->method('getDirectoryListing')->willReturn([$notes]);
		$this->userFolder->method('get')->willReturnCallback(
			static fn (string $name): Node => $name === 'Timetable' ? $old : throw new NotFoundException(),
		);
		$old->expects(self::never())->method('move');

		self::assertNull($this->storage->list('alice')->folderId);
	}

	public function testKeepsUsingTheOldFolderIfItCanNotBeRenamed(): void {
		$documents = $this->createMock(Folder::class);
		$documents->method('getName')->willReturn('Timetables');
		$this->userFolder->method('getPath')->willReturn('/alice/files');
		$this->userFolder->method('get')->willReturnCallback(
			fn (string $name): Node => $name === 'Timetable' ? $this->folder : throw new NotFoundException(),
		);
		$this->folder->method('getDirectoryListing')->willReturn([$documents]);
		$this->folder->method('get')->willThrowException(new NotFoundException());
		$this->folder->method('move')->willThrowException(new \OCP\Files\NotPermittedException());

		self::assertNotNull($this->storage->list('alice')->folderId);
	}

	public function testFileInTheWayOfTheFolder(): void {
		$this->userFolder->method('get')->willReturn($this->createMock(File::class));

		$this->expectException(StorageException::class);
		$this->storage->list('alice');
	}

	public function testDoesNotUseTheFolderOfAnotherUser(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('mallory');
		$this->folder->method('getOwner')->willReturn($owner);
		$this->contains();

		$this->expectExceptionMessage('belongs to another user');
		$this->storage->create('alice', Fixtures::document());
	}

	public function testDoesNotUseASharedFolderWithoutAnOwner(): void {
		$this->folder->method('isShared')->willReturn(true);
		$this->contains();

		$this->expectExceptionMessage('belongs to another user');
		$this->storage->create('alice', Fixtures::document());
	}

	public function testAnAppPasswordWithoutFilesIsNotAnEmptyAccount(): void {
		$this->canAccessFiles = false;

		try {
			$this->storage->list('alice');
			$this->fail('The list must not look empty');
		} catch (StorageException $e) {
			$this->assertSame(StorageException::NOT_PERMITTED, $e->reason);
		}
	}

	public function testDoesNotTouchAnEndToEndEncryptedFolder(): void {
		$this->folder->method('isEncrypted')->willReturn(true);
		$this->contains();
		$this->subfolder->expects(self::never())->method('newFile');

		foreach ([
			fn () => $this->storage->list('alice'),
			fn () => $this->storage->create('alice', Fixtures::document()),
		] as $operation) {
			try {
				$operation();
				self::fail('The encryption was ignored');
			} catch (StorageException $e) {
				self::assertSame(StorageException::FOLDER_ENCRYPTED, $e->reason);
			}
		}
	}

	public function testStorageFailuresAreTranslated(): void {
		$this->userFolder->method('get')->willThrowException(new \RuntimeException('secret path'));

		try {
			$this->storage->list('alice');
			self::fail('The failure was ignored');
		} catch (StorageException $e) {
			self::assertSame(StorageException::UNAVAILABLE, $e->reason);
			self::assertStringNotContainsString('secret', $e->getMessage());
		}
	}

	public function testLockedFileIsNotReportedAsMissing(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.json');
		$file->method('getContent')->willThrowException(new LockedException('a.json'));
		$this->contains($file, $this->file(2, 'b.json', self::json(['name' => 'Other'])));

		$listing = $this->storage->list('alice');
		self::assertSame(['Other'], array_map(static fn ($document): string => $document->name(), $listing->documents));
		self::assertSame([['fileName' => 'Timetables/a.json', 'reason' => 'locked']], $listing->problems);
		self::assertTrue($listing->isLocked());
		self::assertTrue($listing->mayHave(Fixtures::document()['id']));
	}

	public function testSavesAFileThatAnEditorKeepsLocked(): void {
		$file = $this->file(1, 'a.json', self::json());
		$this->contains($file);
		$current = $this->storage->list('alice')->documents[0];
		$lock = $this->createMock(ILock::class);
		$lock->method('getType')->willReturn(ILock::TYPE_APP);
		$lock->method('getOwner')->willReturn('text');
		$this->lockManager->method('isLockProviderAvailable')->willReturn(true);
		$this->lockManager->method('getLocks')->with(1)->willReturn([$lock]);
		$this->lockManager->expects(self::once())->method('runInScope')->willReturnCallback(
			static function (LockContext $context, callable $callback) use ($file): void {
				self::assertSame([ILock::TYPE_APP, 'text', $file], [$context->getType(), $context->getOwner(), $context->getNode()]);
				$callback();
			},
		);
		$file->expects(self::once())->method('putContent');

		$this->storage->update('alice', $current, Fixtures::document(['activities' => []]));
	}

	public function testKeepsLocksOfTheUser(): void {
		$file = $this->file(1, 'a.json', self::json());
		$this->contains($file);
		$current = $this->storage->list('alice')->documents[0];
		$lock = $this->createMock(ILock::class);
		$lock->method('getType')->willReturn(ILock::TYPE_USER);
		$this->lockManager->method('isLockProviderAvailable')->willReturn(true);
		$this->lockManager->method('getLocks')->willReturn([$lock]);
		$this->lockManager->expects(self::never())->method('runInScope');
		$file->method('putContent')->willThrowException(new LockedException('a.json'));

		$this->expectException(LockedException::class);
		$this->storage->update('alice', $current, Fixtures::document(['activities' => []]));
	}

	public function testListsByNameAndIgnoresOtherFiles(): void {
		$this->contains(
			$this->file(1, 'b.json', self::json(['name' => 'Term 10'])),
			$this->file(2, 'a.JSON', self::json(['name' => 'Term 9', 'id' => Fixtures::ACTIVITY_ID, 'activities' => []])),
			$this->file(3, 'notes.md', '# Notes'),
		);

		$listing = $this->storage->list('alice');

		self::assertSame(['Term 9', 'Term 10'], array_map(
			static fn ($timetable): string => $timetable->name(),
			$listing->documents,
		));
		self::assertSame('Timetables/b.json', $listing->find(Fixtures::ID)?->fileName);
		self::assertSame([], $listing->problems);
	}

	public function testEtagFollowsTheContent(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.json');
		$file->method('getMTime')->willReturn(0);
		$file->method('getContent')->willReturnOnConsecutiveCalls(
			self::json(['name' => 'A']),
			self::json(['name' => 'B']),
			self::json(['name' => 'A']),
		);
		$this->contains($file);

		$etags = array_map(fn (): ?string => $this->storage->list('alice')->find(Fixtures::ID)?->etag, range(1, 3));

		self::assertNotSame($etags[0], $etags[1]);
		self::assertSame($etags[0], $etags[2]);
	}

	public function testOldestFileKeepsTheId(): void {
		$this->contains(
			$this->file(7, 'copy.json', self::json(['name' => 'Copy'])),
			$this->file(3, 'original.json', self::json(['name' => 'Original'])),
		);

		$listing = $this->storage->list('alice');

		self::assertSame('Timetables/original.json', $listing->find(Fixtures::ID)?->fileName);
		self::assertSame([['fileName' => 'Timetables/copy.json', 'reason' => 'duplicate_id']], $listing->problems);
	}

	public static function brokenFiles(): iterable {
		yield 'not JSON' => ['invalid', '{'];
		yield 'not an object' => ['invalid', '"text"'];
		yield 'other JSON' => ['invalid', '{"a": 1}'];
		yield 'too deep' => ['invalid', str_repeat('[', 40) . str_repeat(']', 40)];
		yield 'too large' => ['too_large', '{}', TimetableStorage::MAX_BYTES + 1];
	}

	#[DataProvider('brokenFiles')]
	public function testReportsBrokenFiles(string $reason, string $content, ?int $size = null): void {
		$this->contains($this->file(1, 'x.json', $content, $size));

		self::assertSame([['fileName' => 'Timetables/x.json', 'reason' => $reason]], $this->storage->list('alice')->problems);
	}

	public static function damagedIds(): iterable {
		$id = Fixtures::ID;
		yield 'newer version' => [$id, self::json(['schemaVersion' => 99])];
		yield 'other order' => [$id, '{"activities": [{"id": "' . self::OTHER_ID . '"}], "id": "' . strtoupper($id) . '"}'];
		yield 'cut off' => [$id, substr(self::json(['name' => 'A "{[" name']), 0, -5)];
		yield 'cut off after a strange name' => [$id, '{"name": "{\\"id\\": [", "id": "' . $id . '", "activities": ['];
		// The IDs of activities and tasks are not the one of the file.
		yield 'without ID' => [null, '{"activities": [{"id": "' . self::OTHER_ID . '"}]}'];
		yield 'cut off without ID' => [null, '{"activities": [{"id": "' . self::OTHER_ID . '"}'];
		yield 'beginning lost' => [null, '"activities": [{"id": "' . self::OTHER_ID . '"}]}'];
		yield 'only zeros' => [null, str_repeat("\0", 5000)];
		yield 'empty' => [null, ''];
	}

	#[DataProvider('damagedIds')]
	public function testFindsTheIdOfADamagedFile(?string $id, string $content): void {
		$file = $this->file(1, 'x.json', $content);
		$file->method('fopen')->willReturnCallback(static function () use ($content) {
			$stream = fopen('php://memory', 'r+');
			fwrite($stream, $content);
			rewind($stream);
			return $stream;
		});
		$this->contains($file);

		$listing = $this->storage->list('alice');
		self::assertSame([], $listing->documents);
		self::assertSame($id, $listing->problems[0]['id'] ?? null);
	}

	public function testRefusesAFileThatWouldNotBeListed(): void {
		$count = intdiv(TimetableStorage::MAX_TOTAL_BYTES, TimetableStorage::MAX_BYTES);
		$this->contains(...array_map(
			fn (int $id): File => $this->file($id, "$id.json", '{}', TimetableStorage::MAX_BYTES),
			range(1, $count),
		));
		$this->subfolder->expects(self::never())->method('newFile');

		$this->expectExceptionMessage('too large in total');
		$this->storage->create('alice', Fixtures::document());
	}

	public function testDoesNotOverwriteAFileThatJustChanged(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('a.json');
		$file->method('getMTime')->willReturn(0);
		$file->method('getContent')->willReturnOnConsecutiveCalls(self::json(), self::json(['name' => 'Changed']));
		$file->expects(self::never())->method('putContent');
		$this->contains($file);
		$current = $this->storage->list('alice')->documents[0];

		$this->expectException(ConflictException::class);
		$this->storage->update('alice', $current, Fixtures::document());
	}

	public static function fileNames(): iterable {
		yield 'plain' => ['Term 1', 'Term 1.json'];
		yield 'slashes' => ['../a/b\\c', '-a-b-c.json'];
		yield 'only dots' => ['...', 'Timetables.json'];
		yield 'cut between characters' => [str_repeat('課', 100), str_repeat('課', 66) . '.json'];
	}

	#[DataProvider('fileNames')]
	public function testNamesTheFileAfterTheTimetable(string $name, string $fileName): void {
		$file = $this->file(1, $fileName, '');
		$this->folders([$file]);
		$this->subfolder->expects(self::once())->method('newFile')->with($fileName)->willReturn($file);

		$stored = $this->storage->create('alice', Fixtures::document(['name' => $name]));
		self::assertSame("Timetables/$fileName", $stored->fileName);
	}

	public function testMovesTimetablesOfTheFirstVersion(): void {
		$old = $this->file(1, 'old.json', self::json());
		$broken = $this->file(2, 'broken.json', '{');
		$this->folders(rootFiles: [$old, $broken]);
		$this->subfolder->method('getPath')->willReturn('/alice/files/Timetable/Timetables');
		$old->expects(self::once())->method('move')->with('/alice/files/Timetable/Timetables/old.json');
		$broken->expects(self::never())->method('move');

		$listing = $this->storage->list('alice');
		self::assertTrue($listing->isUntidy());
		self::assertSame([['fileName' => 'broken.json', 'reason' => 'invalid']], $listing->problems);
		self::assertTrue($this->storage->tidy('alice', $listing));
	}

	public function testKeepsWorkingIfATimetableCanNotBeMoved(): void {
		$old = $this->file(1, 'old.json', self::json());
		$old->method('move')->willThrowException(new \RuntimeException());
		$this->folders(rootFiles: [$old]);

		self::assertFalse($this->storage->tidy('alice', $this->storage->list('alice')));
		self::assertSame('old.json', $this->storage->list('alice')->find(Fixtures::ID)?->fileName);
	}

	public function testListsOfTasksShareTheLimit(): void {
		$this->folders(taskLists: array_map(
			fn (int $id): File => $this->file($id, "$id.json", '{}'),
			range(1, TimetableStorage::MAX_FILES),
		));

		$listing = $this->storage->list('alice');
		self::assertSame([[], TimetableStorage::MAX_FILES], [$listing->problems, $listing->fileCount]);
		$this->expectExceptionMessage('too many files');
		$this->storage->create('alice', Fixtures::document());
	}
}
