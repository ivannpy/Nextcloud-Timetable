<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Exception\UnsupportedVersionException;
use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\ForbiddenException;
use OCP\Files\GenericFileException;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Lock\LockContext;
use OCP\Files\NotEnoughSpaceException;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IConfig;
use OCP\Lock\LockedException;
use OCP\Lockdown\ILockdownManager;
use Psr\Log\LoggerInterface;

/**
 * Keeps each document as one JSON file in a subfolder of the user's ".Timetable" folder. The dot
 * hides it in the Files app, unless the user chooses to see hidden files.
 *
 * The files are the only copy of the data: the user can back them up, move them
 * to another server or sync them with any WebDAV client. The ID inside the file
 * identifies a document, so the user is free to rename the file.
 *
 * @template T of array{id: string, name: string, ...}
 * @psalm-import-type TimetableProblem from ResponseDefinitions
 */
abstract class DocumentStorage {
	public const FOLDER = '.Timetable';
	/** Where versions up to 0.5.0 kept the documents. The folder is renamed when it is first used. */
	public const OLD_FOLDER = 'Timetable';
	/** The folders inside of it. Each kind of document has its own. */
	public const TIMETABLES = 'Timetables';
	public const TASK_LISTS = 'Tasks';
	/** For all kinds of documents together */
	public const MAX_FILES = 100;
	public const MAX_BYTES = 256 * 1024;
	/** Limits the memory that a request needs, because it reads all files. */
	public const MAX_TOTAL_BYTES = 8 * 1024 * 1024;

	private const EXTENSION = '.json';

	/**
	 * @param DocumentValidator<T> $validator
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IFilenameValidator $filenameValidator,
		private readonly DocumentValidator $validator,
		private readonly LoggerInterface $logger,
		private readonly ILockdownManager $lockdownManager,
		private readonly IConfig $config,
		private readonly ILockManager $lockManager,
	) {
	}

	/**
	 * The subfolder for new files.
	 */
	abstract protected function subfolder(): string;

	/**
	 * Whether files in the ".Timetable" folder itself also count.
	 */
	protected function usesRoot(): bool {
		return false;
	}

	/**
	 * @return Listing<T>
	 * @throws StorageException
	 * @throws LockedException
	 */
	public function list(string $userId): Listing {
		return $this->guard(fn (): Listing => $this->listFolder($this->folder($userId)));
	}

	/**
	 * @return Listing<T>
	 */
	private function listFolder(?Folder $root): Listing {
		if ($root === null) {
			/** @var Listing<T> */
			return new Listing([], [], 0);
		}

		$documents = [];
		$problems = [];
		$bytes = 0;
		$index = 0;
		foreach ($this->files($root) as $path => $file) {
			$bytes += min((int)$file->getSize(), self::MAX_BYTES);
			/** @psalm-suppress TypeDoesNotContainType Psalm does not add up the bytes of all files */
			if ($index++ >= self::MAX_FILES || $bytes > self::MAX_TOTAL_BYTES) {
				$problems[] = ['fileName' => $path, 'reason' => 'too_many_files'];
				continue;
			}

			try {
				$result = $this->read($file, $path);
			} catch (LockedException) {
				// Another request is writing it, or a crashed one left its lock. Only this file has to wait.
				$problems[] = ['fileName' => $path, 'reason' => 'locked'];
				continue;
			}
			if (is_string($result)) {
				$id = $this->damagedId($file, $result);
				$problems[] = ['fileName' => $path, 'reason' => $result] + ($id === null ? [] : ['id' => $id]);
			} elseif (isset($documents[$result->id()])) {
				// A copy made in the Files app. The oldest file keeps the ID.
				$problems[] = ['fileName' => $path, 'reason' => 'duplicate_id'];
			} else {
				$documents[$result->id()] = $result;
			}
		}

		usort(
			$documents,
			static fn (StoredDocument $a, StoredDocument $b): int
				=> strnatcasecmp($a->name(), $b->name()) ?: strcmp($a->id(), $b->id()),
		);
		return new Listing($documents, $problems, count($this->allFiles($root)), $this->folderId($root));
	}

	/**
	 * Changes if the folder is another one than before, for example after the server lost its data. Clients
	 * then know that the documents that are missing were not deleted by the user.
	 */
	private function folderId(Folder $root): string {
		return substr(hash('sha256', $this->config->getSystemValueString('instanceid') . ':' . $root->getId()), 0, 16);
	}

	/**
	 * Moves documents that are in the ".Timetable" folder itself, where the first version of the app
	 * kept them, to their subfolder. Files that can not be used stay where they are.
	 *
	 * They are also found where they are, so nothing is lost if this does not work. Only call this
	 * while no other request can change the files.
	 *
	 * @param Listing<T> $listing
	 * @return bool whether something was moved
	 */
	public function tidy(string $userId, Listing $listing): bool {
		$moved = false;
		try {
			$root = $this->existingFolder($userId);
			$folder = null;
			foreach ($listing->documents as $document) {
				if (!$document->isInRoot()) {
					continue;
				}
				$folder ??= $this->child($root, $this->subfolder()) ?? $root->newFolder($this->subfolder());
				$name = $folder->getNonExistingName($document->fileName);
				$this->file($root, $document->fileName)->move($folder->getPath() . '/' . $name);
				$moved = true;
			}
		} catch (\Exception $e) {
			$this->logger->info('Could not move a file to its folder: {error}', ['error' => $this->describe($e)]);
		}
		return $moved;
	}

	/**
	 * @param T $document
	 * @return StoredDocument<T>
	 * @throws StorageException
	 * @throws LockedException
	 */
	public function create(string $userId, array $document): StoredDocument {
		/** @var StoredDocument<T> */
		return $this->guard(function () use ($userId, $document): StoredDocument {
			$root = $this->folder($userId) ?? $this->rootFolder->getUserFolder($userId)->newFolder(self::FOLDER);
			if (count($this->allFiles($root)) >= self::MAX_FILES) {
				throw new StorageException(StorageException::LIMIT_REACHED, 'The folder holds too many files');
			}

			$content = $this->encode($document);
			$this->checkTotalSize($root, $content);
			$folder = $this->child($root, $this->subfolder()) ?? $root->newFolder($this->subfolder());
			$fileName = $this->freeFileName($folder, $document['name']);
			$folder->newFile($fileName, $content);
			return $this->stored($root, $this->subfolder() . '/' . $fileName, $document, $content);
		});
	}

	/**
	 * @param StoredDocument<T> $current
	 * @param T $document
	 * @return StoredDocument<T>
	 * @throws ConflictException if the file changed since it was read
	 * @throws TimetableNotFoundException if the file is gone
	 * @throws StorageException
	 * @throws LockedException
	 */
	public function update(string $userId, StoredDocument $current, array $document): StoredDocument {
		/** @var StoredDocument<T> */
		return $this->guard(function () use ($userId, $current, $document): StoredDocument {
			$folder = $this->existingFolder($userId);
			$content = $this->encode($document);
			$fileName = $current->fileName;
			$file = $this->unchangedFile($folder, $current);
			if ($this->etag($content) === $current->etag) {
				// Nothing to write, so do not fill the history of the file.
				return $current;
			}
			if (strlen($content) > $file->getSize()) {
				$this->checkTotalSize($folder, $content, $file->getId());
			}
			$this->patiently(fn () => $this->throughEditorLock($file, static function () use ($file, $content): void {
				$file->putContent($content);
			}));
			// The file follows the name of the document, unless only other things changed:
			// then a name that the user picked in the Files app is kept.
			if ($document['name'] !== $current->name()) {
				$fileName = $this->rename($file, $fileName, $document['name']);
			}
			return $this->stored($folder, $fileName, $document, $content);
		});
	}

	/**
	 * Moves the file to the trash bin, if the server has one.
	 *
	 * @param StoredDocument<T> $current
	 * @throws ConflictException if the file changed since it was read
	 * @throws TimetableNotFoundException if the file is gone
	 * @throws StorageException
	 * @throws LockedException
	 */
	public function delete(string $userId, StoredDocument $current): void {
		$this->guard(function () use ($userId, $current): void {
			$folder = $this->existingFolder($userId);
			$file = $this->unchangedFile($folder, $current);
			$this->patiently(fn () => $this->throughEditorLock($file, static function () use ($file): void {
				$file->delete();
			}));
			// A storage that refuses to delete a file does not always say so.
			if ($folder->nodeExists($current->fileName)) {
				throw new NotPermittedException();
			}
		});
	}

	/**
	 * Translates what the many kinds of storage can throw. Locks are left to the
	 * caller, because they mean "try again" and not "this does not work".
	 *
	 * @template R
	 * @param \Closure(): R $operation
	 * @return R
	 * @throws ConflictException
	 * @throws TimetableNotFoundException
	 * @throws StorageException
	 * @throws LockedException
	 */
	private function guard(\Closure $operation): mixed {
		try {
			return $operation();
		} catch (StorageException|ConflictException|TimetableNotFoundException|LockedException $e) {
			throw $e;
		} catch (NotPermittedException|ForbiddenException $e) {
			throw new StorageException(
				StorageException::NOT_PERMITTED,
				'The folder "' . self::FOLDER . '" can not be accessed or changed',
				$e,
			);
		} catch (GenericFileException|NotEnoughSpaceException $e) {
			throw new StorageException(
				StorageException::NOT_SAVED,
				'The file could not be saved, the storage may be full',
				$e,
			);
		} catch (\Exception $e) {
			$this->logger->error('The storage failed: {error}', ['error' => $this->describe($e)]);
			throw new StorageException(StorageException::UNAVAILABLE, 'The storage is not available', $e);
		}
	}

	private function folder(string $userId): ?Folder {
		// With an app password that may not use the files, Nextcloud shows an empty account.
		// Clients would take that for an account without documents, and drop their copies.
		if (!$this->lockdownManager->canAccessFilesystem()) {
			throw new StorageException(
				StorageException::NOT_PERMITTED,
				'This app password is not allowed to access the files',
			);
		}
		$home = $this->rootFolder->getUserFolder($userId);
		return $this->child($home, self::FOLDER, $userId) ?? $this->oldFolder($home, $userId);
	}

	/**
	 * Renames the folder of versions up to 0.5.0, so that it is hidden. Moving keeps its ID, so
	 * `folderId` stays the same, and clients see no change.
	 *
	 * A folder of that name is only taken if it has documents, because the user may have one of their
	 * own. If it can not be renamed, it stays in use where it is, so that nothing looks deleted.
	 */
	private function oldFolder(Folder $home, string $userId): ?Folder {
		try {
			$old = $this->child($home, self::OLD_FOLDER, $userId);
		} catch (StorageException) {
			// A file, or a folder of somebody else: it was never used, and is not in the way any more.
			return null;
		}
		if ($old === null || !$this->hasDocuments($old)) {
			return null;
		}
		try {
			$moved = $old->move($home->getPath() . '/' . self::FOLDER);
			return $moved instanceof Folder ? $moved : null;
		} catch (\Exception $e) {
			// Another request may have renamed it at the same time.
			$this->logger->info('Could not hide the folder: {error}', ['error' => $this->describe($e)]);
			return $this->child($home, self::FOLDER, $userId) ?? $old;
		}
	}

	private function hasDocuments(Folder $folder): bool {
		foreach ($folder->getDirectoryListing() as $node) {
			$name = $node->getName();
			if ($node instanceof Folder
				? in_array($name, [self::TIMETABLES, self::TASK_LISTS], true)
				: str_ends_with($name, self::EXTENSION)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A folder that may hold documents, or null if it does not exist.
	 *
	 * @param ?string $userId the user who has to own it, or null for the owner of the parent
	 */
	private function child(Folder $parent, string $name, ?string $userId = null): ?Folder {
		try {
			$node = $parent->get($name);
		} catch (NotFoundException) {
			return null;
		}
		if (!$node instanceof Folder) {
			throw new StorageException(
				StorageException::FOLDER_BLOCKED,
				'A file named "' . $name . '" is in the way of the folder',
			);
		}
		// Shares are accepted automatically. Without this check, anybody could share
		// a folder with this name and receive the documents of the other user.
		// Not every storage names an owner, so also ask whether the folder came with a share.
		$owner = $node->getOwner()?->getUID();
		$userId ??= $parent->getOwner()?->getUID();
		if ($node->isShared() || ($owner !== null && $userId !== null && $owner !== $userId)) {
			throw new StorageException(
				StorageException::FOLDER_SHARED,
				'The folder "' . $name . '" belongs to another user',
			);
		}
		// For a folder, this means end-to-end encryption. Server-side encryption does not
		// count, and needs no care. Only the devices of the user have the keys, so the files
		// can not be read here, and a new one would be stored without encryption.
		if ($node->isEncrypted()) {
			throw new StorageException(
				StorageException::FOLDER_ENCRYPTED,
				'The folder "' . $name . '" is end-to-end encrypted, which is not supported',
			);
		}
		return $node;
	}

	private function existingFolder(string $userId): Folder {
		return $this->folder($userId) ?? throw new TimetableNotFoundException();
	}

	/**
	 * @return array<string, File> the files of this kind of document by their path in the ".Timetable"
	 *                             folder, oldest first
	 */
	private function files(Folder $root): array {
		$files = $this->usesRoot() ? $this->filesIn($root) : [];
		$folder = $this->child($root, $this->subfolder());
		if ($folder !== null) {
			$files += $this->filesIn($folder, $this->subfolder() . '/');
		}
		uasort($files, static fn (File $a, File $b): int => $a->getId() <=> $b->getId());
		return $files;
	}

	/**
	 * @return array<string, File> the files of all kinds of documents, which share the limits
	 */
	private function allFiles(Folder $root): array {
		$files = $this->filesIn($root);
		foreach ([self::TIMETABLES, self::TASK_LISTS] as $name) {
			$folder = $this->child($root, $name);
			$files += $folder === null ? [] : $this->filesIn($folder, $name . '/');
		}
		return $files;
	}

	/**
	 * Hidden files are left out: macOS puts "._name.json" next to each file that it
	 * copies to a server.
	 *
	 * @return array<string, File>
	 */
	private function filesIn(Folder $folder, string $prefix = ''): array {
		$files = [];
		foreach ($folder->getDirectoryListing() as $node) {
			$name = $node->getName();
			if ($node instanceof File
				&& !str_starts_with($name, '.')
				&& str_ends_with(strtolower($name), self::EXTENSION)) {
				$files[$prefix . $name] = $node;
			}
		}
		return $files;
	}

	/**
	 * @throws NotFoundException
	 */
	private function file(Folder $folder, string $path): File {
		$file = $folder->get($path);
		if (!$file instanceof File) {
			throw new NotFoundException();
		}
		return $file;
	}

	/**
	 * Other apps and WebDAV clients do not know the lock of this app, so look at
	 * the file again right before changing it.
	 *
	 * @param StoredDocument<T> $current
	 * @throws ConflictException
	 * @throws TimetableNotFoundException
	 */
	private function unchangedFile(Folder $folder, StoredDocument $current): File {
		try {
			$file = $this->file($folder, $current->fileName);
		} catch (NotFoundException) {
			throw new TimetableNotFoundException();
		}
		$etag = $this->etag($this->content($file));
		if ($etag !== $current->etag) {
			throw new ConflictException($etag);
		}
		return $file;
	}

	/**
	 * Refuses a file that the next listing would skip.
	 *
	 * @param ?int $replacedId ID of the file that gets the content, unless it is a new one
	 */
	private function checkTotalSize(Folder $folder, string $content, ?int $replacedId = null): void {
		$bytes = strlen($content);
		foreach ($this->allFiles($folder) as $file) {
			if ($file->getId() !== $replacedId) {
				$bytes += min((int)$file->getSize(), self::MAX_BYTES);
			}
		}
		if ($bytes > self::MAX_TOTAL_BYTES) {
			throw new StorageException(StorageException::LIMIT_REACHED, 'The files are too large in total');
		}
	}

	/**
	 * @return StoredDocument<T>|'invalid'|'too_large'|'unreadable'|'unsupported_version'
	 */
	private function read(File $file, string $path): StoredDocument|string {
		if ($file->getSize() > self::MAX_BYTES) {
			return 'too_large';
		}

		try {
			$content = $this->content($file);
			$modifiedAt = $file->getMTime();
			// Some editors on Windows add a byte order mark.
			$input = json_decode(preg_replace('/\A\xEF\xBB\xBF/', '', $content) ?? $content, true, 16, JSON_THROW_ON_ERROR);
			if (!is_array($input)) {
				return 'invalid';
			}
			$document = $this->validator->validate($input);
		} catch (UnsupportedVersionException) {
			return 'unsupported_version';
		} catch (\JsonException|InvalidTimetableException) {
			return 'invalid';
		} catch (LockedException $e) {
			throw $e;
		} catch (\Exception $e) {
			// For example a file that can not be decrypted. The other files still work.
			$this->logger->warning('Could not read a file: {error}', ['error' => $this->describe($e)]);
			return 'unreadable';
		}
		return new StoredDocument($document, $this->etag($content), $modifiedAt, $path);
	}

	/**
	 * Finds the ID in a file that is damaged or too new. Clients need it to tell
	 * such a document from a deleted one, because they drop their copy of the latter.
	 * For the same reason, a wrong ID is worse than none: the tasks or activities in
	 * the file have IDs too.
	 */
	private function damagedId(File $file, string $reason): ?string {
		if ($reason === 'unreadable') {
			return null;
		}
		try {
			if ($reason !== 'too_large') {
				$input = json_decode($this->content($file), true);
				if (is_array($input)) {
					$id = $input['id'] ?? null;
					return is_string($id) && $this->validator->isId(strtolower($id)) ? strtolower($id) : null;
				}
			}
			// The ID is at the beginning, so there is no need to read a large file.
			$stream = $file->fopen('r');
			$start = is_resource($stream) ? (string)stream_get_contents($stream, 4096) : '';
			if (is_resource($stream)) {
				fclose($stream);
			}
		} catch (\Exception) {
			return null;
		}
		// Only values that are not objects or lists may come before it.
		$pattern = '/\A(?:\xEF\xBB\xBF)?\s*\{(?:[^{}\[\]"]|"(?:[^"\\\\]|\\\\.)*+")*?"id"\s*:\s*"([0-9a-f-]{36})"/i';
		return preg_match($pattern, $start, $matches) === 1
			&& $this->validator->isId(strtolower($matches[1]))
				? strtolower($matches[1])
				: null;
	}

	private function content(File $file): string {
		return $this->patiently(static fn (): string => $file->getContent());
	}

	/**
	 * Writes a file that an editor such as Text keeps locked.
	 *
	 * Opening a file in an editor locks it for all other apps (files_lock, "Temporary files lock"), until the
	 * editor closes it. An editor that never loaded, for example in the Nextcloud app for iOS, keeps the lock
	 * until the background jobs of the server clean it up, so the app could not save anything for a long time.
	 * The app acts for the owner of the file, and the editor notices that the file changed. Locks that the user
	 * made by hand, or that WebDAV clients made, are kept.
	 */
	private function throughEditorLock(File $file, \Closure $operation): void {
		try {
			$locks = $this->lockManager->isLockProviderAvailable() ? $this->lockManager->getLocks($file->getId()) : [];
		} catch (\Exception $e) {
			$this->logger->info('Could not look for locks: {error}', ['error' => $this->describe($e)]);
			$locks = [];
		}
		$lock = $locks[0] ?? null;
		if ($lock === null || $lock->getType() !== ILock::TYPE_APP || $this->lockManager->getLockInScope() !== null) {
			$operation();
			return;
		}
		$this->logger->info('Saving a file that {app} keeps locked', ['app' => $lock->getOwner()]);
		$this->lockManager->runInScope(new LockContext($file, ILock::TYPE_APP, $lock->getOwner()), $operation);
	}

	/**
	 * Waits for a moment if another request is reading or writing the file.
	 *
	 * @template R
	 * @param \Closure(): R $operation
	 * @return R
	 * @throws LockedException
	 */
	private function patiently(\Closure $operation): mixed {
		for ($attempt = 1; ; $attempt++) {
			try {
				return $operation();
			} catch (LockedException $e) {
				if ($attempt === 4) {
					throw $e;
				}
				usleep($attempt * 50_000);
			}
		}
	}

	/**
	 * @param T $document
	 * @return StoredDocument<T>
	 */
	private function stored(Folder $folder, string $fileName, array $document, string $content): StoredDocument {
		// Fetch the file again, because writing and moving change its metadata.
		$file = $this->file($folder, $fileName);
		return new StoredDocument($document, $this->etag($content), $file->getMTime(), $fileName);
	}

	/**
	 * Identifies a version by its content. The ETag of the file is no use here: on
	 * local storage it can stay the same when a file changes twice within a second.
	 */
	private function etag(string $content): string {
		return substr(hash('sha256', $content), 0, 32);
	}

	/**
	 * @param T $document
	 */
	private function encode(array $document): string {
		$content = json_encode(
			$document,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
		) . "\n";
		if (strlen($content) > self::MAX_BYTES) {
			throw new StorageException(StorageException::LIMIT_REACHED, 'The document is too large');
		}
		return $content;
	}

	/**
	 * @param string $path the file in the ".Timetable" folder
	 * @return string its path afterwards
	 */
	private function rename(File $file, string $path, string $name): string {
		if ($this->fileName($name) === $file->getName()) {
			return $path;
		}

		try {
			$folder = $file->getParent();
			$newName = $this->freeFileName($folder, $name);
			$this->throughEditorLock($file, static function () use ($file, $folder, $newName): void {
				$file->move($folder->getPath() . '/' . $newName);
			});
		} catch (\Exception $e) {
			// The content is saved already, and the name of the file has no meaning to the app.
			$this->logger->info('Could not rename a file: {error}', ['error' => $this->describe($e)]);
			return $path;
		}
		$parent = dirname($path);
		return $parent === '.' ? $newName : $parent . '/' . $newName;
	}

	private function freeFileName(Folder $folder, string $name): string {
		return $folder->getNonExistingName($this->fileName($name));
	}

	private function fileName(string $name): string {
		// Slashes are never allowed, whatever the server is configured to accept.
		// File systems limit names to 255 bytes, so leave room for " (2).json".
		$name = mb_strcut(str_replace(['/', '\\'], '-', $name), 0, 200, 'UTF-8');
		$name = trim($name, " .\t");
		if ($name === '') {
			$name = $this->subfolder();
		}
		try {
			return $this->filenameValidator->sanitizeFilename($name . self::EXTENSION);
		} catch (\InvalidArgumentException) {
			return $this->subfolder() . self::EXTENSION;
		}
	}

	/**
	 * Logging the exception itself would also log the arguments of the functions
	 * in its trace, and one of them is the content of the document.
	 */
	private function describe(\Exception $e): string {
		return $e::class . ' in ' . $e->getFile() . ':' . $e->getLine() . ': ' . $e->getMessage();
	}
}
