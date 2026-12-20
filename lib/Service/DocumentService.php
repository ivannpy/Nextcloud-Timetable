<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCP\Config\IUserConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/**
 * Reads and changes the documents of one user.
 *
 * Every change names the version it is based on, so that two devices can not
 * silently overwrite each other.
 *
 * @template T of array{id: string, name: string, ...}
 */
abstract class DocumentService {
	/** Saving takes far less than a second, so waiting that long is enough. */
	private const LOCK_ATTEMPTS = 11;

	/** Whether this request has the lock until it ends */
	private bool $isHeld = false;

	/**
	 * @param DocumentStorage<T> $storage
	 */
	public function __construct(
		private readonly DocumentStorage $storage,
		private readonly IUserConfig $userConfig,
		private readonly ILockingProvider $lockingProvider,
	) {
	}

	/**
	 * The preference with the ID of the document that widgets show.
	 */
	abstract protected function activeKey(): string;

	/**
	 * The document that widgets show if the user did not pick one.
	 *
	 * @param Listing<T> $listing
	 * @return ?StoredDocument<T>
	 */
	protected function defaultActive(Listing $listing): ?StoredDocument {
		return $listing->documents[0] ?? null;
	}

	/**
	 * @return Listing<T>
	 * @throws LockedException
	 * @throws StorageException
	 */
	public function list(string $userId): Listing {
		$listing = $this->storage->list($userId);
		if (!$listing->isUntidy()) {
			return $listing;
		}
		try {
			return $this->locked($userId, fn (): Listing => $this->tidyList($userId));
		} catch (LockedException) {
			// Another request is changing something. There is no hurry.
			return $listing;
		}
	}

	/**
	 * Moves files to the folder for them first. Only for requests that have the lock.
	 *
	 * @return Listing<T>
	 */
	private function tidyList(string $userId): Listing {
		$listing = $this->storage->list($userId);
		return $listing->isUntidy() && $this->storage->tidy($userId, $listing)
			? $this->storage->list($userId)
			: $listing;
	}

	/**
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 * @return StoredDocument<T>
	 */
	public function get(string $userId, string $id): StoredDocument {
		$listing = $this->storage->list($userId);
		return $listing->find($id) ?? throw $this->missing($listing, $id);
	}

	/**
	 * The document that widgets show: the one that the user picked or, if that
	 * one is gone, another one. Null if there is none, or if the one that the
	 * user picked may be among the files that could not be read.
	 *
	 * @param Listing<T> $listing
	 * @return ?StoredDocument<T>
	 */
	public function active(string $userId, Listing $listing): ?StoredDocument {
		$id = $this->chosenId($userId);
		return $listing->find($id)
			?? ($id !== '' && $listing->mayHave($id) ? null : $this->defaultActive($listing));
	}

	/**
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 * @return StoredDocument<T>
	 */
	public function getActive(string $userId): StoredDocument {
		$listing = $this->storage->list($userId);
		return $this->active($userId, $listing) ?? throw $this->missing($listing, $this->chosenId($userId));
	}

	/**
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 */
	public function setActive(string $userId, string $id): void {
		$this->get($userId, $id);
		$this->storeActive($userId, $id);
	}

	/**
	 * @param T $document
	 * @return StoredDocument<T>
	 * @throws ConflictException if the ID is taken
	 * @throws LockedException
	 * @throws StorageException
	 */
	public function create(string $userId, array $document): StoredDocument {
		return $this->locked($userId, function () use ($userId, $document): StoredDocument {
			$listing = $this->tidyList($userId);
			$existing = $listing->find($document['id']);
			if ($existing !== null) {
				throw new ConflictException($existing->etag);
			}
			if ($listing->isLocked()) {
				// The locked file may be this document already, from an attempt whose answer got lost.
				throw new LockedException($document['id']);
			}
			if (in_array($document['id'], array_column($listing->problems, 'id'), true)) {
				throw new StorageException(StorageException::UNAVAILABLE, 'The file with this ID is damaged');
			}

			/** @var T $complete */
			$complete = $this->complete($document, null);
			$created = $this->storage->create($userId, $complete);
			$this->created($userId, $listing, $created);
			return $created;
		});
	}

	/**
	 * @param T $document
	 * @return StoredDocument<T>
	 * @throws ConflictException if the stored document is not the one with this ETag
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 */
	public function update(string $userId, array $document, string $etag): StoredDocument {
		return $this->locked($userId, function () use ($userId, $document, $etag): StoredDocument {
			$current = $this->getVersion($userId, $document['id'], $etag);
			/** @var T $complete */
			$complete = $this->complete($document, $current);
			return $this->storage->update($userId, $current, $complete);
		});
	}

	/**
	 * Adds what the server keeps in a document and clients do not have to send.
	 *
	 * @param T $document
	 * @param ?StoredDocument<T> $current the version that it replaces
	 * @return T
	 */
	protected function complete(array $document, ?StoredDocument $current): array {
		return $document;
	}

	/**
	 * @throws ConflictException if the stored document is not the one with this ETag
	 * @throws LockedException
	 * @throws StorageException
	 * @throws TimetableNotFoundException
	 */
	public function delete(string $userId, string $id, string $etag): void {
		$this->locked($userId, function () use ($userId, $id, $etag): void {
			$this->storage->delete($userId, $this->getVersion($userId, $id, $etag));
			if ($this->chosenId($userId) === $id) {
				$this->storeActive($userId, '');
			}
		});
	}

	/**
	 * @return StoredDocument<T>
	 */
	private function getVersion(string $userId, string $id, string $etag): StoredDocument {
		$listing = $this->tidyList($userId);
		$current = $listing->find($id) ?? throw $this->missing($listing, $id);
		if (!hash_equals($current->etag, $etag)) {
			throw new ConflictException($current->etag);
		}
		return $current;
	}

	/**
	 * @param Listing<T> $listing the documents before
	 * @param StoredDocument<T> $created
	 */
	protected function created(string $userId, Listing $listing, StoredDocument $created): void {
	}

	/**
	 * A client deletes its own copy when a document does not exist, so be sure.
	 *
	 * @param Listing<T> $listing
	 */
	protected function missing(Listing $listing, string $id): StorageException|TimetableNotFoundException|LockedException {
		if ($listing->isLocked()) {
			return new LockedException($id);
		}
		return $listing->mayHave($id)
			? new StorageException(StorageException::UNAVAILABLE, 'Some files can not be read')
			: new TimetableNotFoundException();
	}

	/**
	 * The ID of the document that the user picked, or an empty string.
	 */
	public function chosenId(string $userId): string {
		return $this->userConfig->getValueString($userId, Application::APP_ID, $this->activeKey(), lazy: true);
	}

	protected function storeActive(string $userId, string $id): void {
		$this->userConfig->setValueString($userId, Application::APP_ID, $this->activeKey(), $id, lazy: true);
	}

	/**
	 * Makes checking the version and writing the file one step.
	 *
	 * @template R
	 * @param \Closure(): R $operation
	 * @return R
	 * @throws LockedException if another request is changing the files of this user
	 */
	private function locked(string $userId, \Closure $operation): mixed {
		if ($this->isHeld) {
			return $operation();
		}
		$this->acquire($userId, self::LOCK_ATTEMPTS);
		try {
			return $operation();
		} finally {
			$this->lockingProvider->releaseLock($this->key($userId), ILockingProvider::LOCK_EXCLUSIVE);
		}
	}

	/**
	 * Keeps other requests from changing anything until this one ends.
	 *
	 * For requests that read the files before they change them. Nextcloud can keep a file locked until the
	 * end of a request that only read it, so two of them would wait for each other.
	 *
	 * @throws LockedException
	 */
	public function hold(string $userId): void {
		if ($this->isHeld) {
			return;
		}
		$this->acquire($userId, 5 * self::LOCK_ATTEMPTS);
		$this->isHeld = true;
		register_shutdown_function(function () use ($userId): void {
			$this->lockingProvider->releaseLock($this->key($userId), ILockingProvider::LOCK_EXCLUSIVE);
		});
	}

	private function acquire(string $userId, int $attempts): void {
		for ($attempt = 1; ; $attempt++) {
			try {
				$this->lockingProvider->acquireLock($this->key($userId), ILockingProvider::LOCK_EXCLUSIVE);
				return;
			} catch (LockedException $e) {
				if ($attempt === $attempts) {
					throw $e;
				}
				usleep(100_000);
			}
		}
	}

	private function key(string $userId): string {
		return Application::APP_ID . '/' . md5($userId);
	}
}
