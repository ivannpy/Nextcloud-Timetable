<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Controller;

use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\Exception\TimetableNotFoundException;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCA\Timetable\Service\TaskListService;
use OCA\Timetable\Service\TaskListValidator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\Lock\LockedException;

/**
 * The API for lists of tasks. See docs/api.md.
 *
 * @psalm-import-type TimetableTaskList from ResponseDefinitions
 * @psalm-import-type TimetableError from ResponseDefinitions
 * @psalm-import-type TimetableTaskListOverview from ResponseDefinitions
 * @psalm-import-type TimetableTaskListStored from ResponseDefinitions
 */
class TaskListController extends DocumentOCSController {
	public function __construct(
		IRequest $request,
		private readonly TaskListService $service,
		private readonly TaskListValidator $validator,
		?string $userId,
	) {
		parent::__construct($request, $userId);
	}

	/**
	 * List the task lists
	 *
	 * @param ?string $today The day on the clock of the client, such as `2026-12-17`. Without it, the time zone of the user counts
	 * @return DataResponse<Http::STATUS_OK, TimetableTaskListOverview, array{}>|DataResponse<Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Task lists returned
	 * 403: The folder can not be read
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tasklists')]
	public function index(?string $today = null): DataResponse {
		try {
			$listing = $this->service->list($this->user());
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
		return new DataResponse([
			'activeId' => $this->service->active($this->user(), $listing, $today)?->id(),
			'chosenId' => $this->service->chosenId($this->user()) ?: null,
			'followsToday' => $this->service->followsToday($this->user()),
			'caldav' => $this->service->usesCalDav($this->user()),
			'fileCount' => $listing->fileCount,
			'folderId' => $listing->folderId,
			'taskLists' => array_map(static fn (StoredDocument $taskList): array => [
				'id' => $taskList->id(),
				'name' => $taskList->name(),
				'createdAt' => $taskList->document['createdAt'],
				'etag' => $taskList->etag,
				'modifiedAt' => $taskList->modifiedAt,
				'fileName' => $taskList->fileName,
				'taskCount' => count($taskList->document['tasks']),
				'openCount' => count(array_filter(
					$taskList->document['tasks'],
					static fn (array $task): bool => $task['completedAt'] === null,
				)),
				'archived' => $taskList->document['archived'] ?? false,
			], $listing->documents),
			'problems' => $listing->problems,
		]);
	}

	/**
	 * Get the task list that widgets show
	 *
	 * Supports `If-None-Match: "<etag>"`, so that a widget can check for changes cheaply.
	 *
	 * @param ?string $today The day on the clock of the client, such as `2026-12-17`. Without it, the time zone of the user counts
	 * @return DataResponse<Http::STATUS_OK, TimetableTaskListStored, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Task list returned
	 * 403: The folder can not be read
	 * 404: There are no task lists
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tasklists/active')]
	public function active(?string $today = null): DataResponse {
		try {
			return $this->stored($this->service->getActiveFor($this->user(), $today));
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
	}

	/**
	 * Choose the task list that widgets show
	 *
	 * @param ?string $id ID of the task list, or null for none
	 * @return DataResponse<Http::STATUS_OK, array{chosenId: ?string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Task list chosen
	 * 403: The folder can not be read
	 * 404: The task list does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/tasklists/active')]
	public function setActive(?string $id = null): DataResponse {
		$id = $id === null ? null : strtolower($id);
		try {
			if ($id === null) {
				$this->service->clearActive($this->user());
			} else {
				$this->service->setActive($this->user(), $id);
			}
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
		return new DataResponse(['chosenId' => $id]);
	}

	/**
	 * Change the settings of the lists. A setting that is left out stays as it is.
	 *
	 * @param ?bool $followsToday Whether widgets switch to the list that is named after the current day once there is one
	 * @param ?bool $caldav Whether the lists are also calendars over CalDAV, for other task apps
	 * @return DataResponse<Http::STATUS_OK, array{followsToday: bool, caldav: bool}, array{}>
	 *
	 * 200: Setting saved
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/tasklists/settings')]
	public function setSettings(?bool $followsToday = null, ?bool $caldav = null): DataResponse {
		if ($followsToday !== null) {
			$this->service->setFollowsToday($this->user(), $followsToday);
		}
		if ($caldav !== null) {
			$this->service->setUsesCalDav($this->user(), $caldav);
		}
		return new DataResponse([
			'followsToday' => $this->service->followsToday($this->user()),
			'caldav' => $this->service->usesCalDav($this->user()),
		]);
	}

	/**
	 * Get a task list
	 *
	 * Supports `If-None-Match: "<etag>"`.
	 *
	 * @param string $id ID of the task list
	 * @return DataResponse<Http::STATUS_OK, TimetableTaskListStored, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Task list returned
	 * 403: The folder can not be read
	 * 404: The task list does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tasklists/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
	public function show(string $id): DataResponse {
		try {
			return $this->stored($this->service->get($this->user(), strtolower($id)));
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
	}

	/**
	 * Create or replace a task list
	 *
	 * The client picks the ID. Send `If-None-Match: *` to create a task list, or
	 * `If-Match` with the ETag of the version that the change is based on to replace it.
	 *
	 * @param string $id ID of the task list, a UUID
	 * @param array<string, mixed> $taskList The whole task list
	 * @return DataResponse<Http::STATUS_OK|Http::STATUS_CREATED, TimetableTaskListStored, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_SERVICE_UNAVAILABLE|Http::STATUS_LOCKED|Http::STATUS_PRECONDITION_FAILED|Http::STATUS_PRECONDITION_REQUIRED, TimetableError, array{}>
	 *
	 * 200: Task list replaced
	 * 201: Task list created
	 * 400: The task list is not valid
	 * 403: The folder can not be changed
	 * 404: The task list to replace does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 412: The task list was changed in the meantime, or the ID is taken
	 * 423: Another change is in progress, try again
	 * 428: Neither `If-Match` nor `If-None-Match: *` was sent
	 * 503: The storage is not available
	 * 507: The folder is full, or the task list is too large
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[RequestHeader(name: 'if-match', description: 'ETag of the version to replace')]
	#[RequestHeader(name: 'if-none-match', description: '`*` to create a timetable')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/tasklists/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
	public function save(string $id, array $taskList = []): DataResponse {
		$etag = $this->parseEtag($this->request->getHeader('if-match'));
		$create = trim($this->request->getHeader('if-none-match')) === '*';
		if (($etag === null) === !$create) {
			return $this->preconditionRequired();
		}

		try {
			$document = $this->validator->validate($taskList);
			if ($document['id'] !== strtolower($id)) {
				throw new InvalidTimetableException('id', 'must be the ID in the URL');
			}
			return $etag === null
				? $this->stored($this->service->create($this->user(), $document), Http::STATUS_CREATED)
				: $this->stored($this->service->update($this->user(), $document, $etag));
		} catch (InvalidTimetableException $e) {
			return new DataResponse([
				'error' => 'invalid_task_list',
				'message' => $e->field . ' ' . $e->getMessage(),
				'field' => $e->field,
			], Http::STATUS_BAD_REQUEST);
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (ConflictException $e) {
			return $this->conflict($e);
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
	}

	/**
	 * Delete a task list
	 *
	 * The file goes to the trash bin of the user, if the server has one. Send `If-Match` with the ETag of
	 * the version to delete.
	 *
	 * @param string $id ID of the task list
	 * @return DataResponse<Http::STATUS_OK, array{deleted: true}, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_SERVICE_UNAVAILABLE|Http::STATUS_LOCKED|Http::STATUS_PRECONDITION_FAILED|Http::STATUS_PRECONDITION_REQUIRED, TimetableError, array{}>
	 *
	 * 200: Task list deleted
	 * 403: The folder can not be changed
	 * 404: The task list does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 412: The task list was changed in the meantime
	 * 423: Another change is in progress, try again
	 * 428: `If-Match` was not sent
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[RequestHeader(name: 'if-match', description: 'ETag of the version to delete')]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/tasklists/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
	public function destroy(string $id): DataResponse {
		$etag = $this->parseEtag($this->request->getHeader('if-match'));
		if ($etag === null) {
			return $this->preconditionRequired();
		}

		try {
			$this->service->delete($this->user(), strtolower($id), $etag);
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (ConflictException $e) {
			return $this->conflict($e);
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
		return new DataResponse(['deleted' => true]);
	}

	/**
	 * @template S of Http::STATUS_*
	 * @param StoredDocument<TimetableTaskList> $taskList
	 * @param S $status
	 * @return DataResponse<S, TimetableTaskListStored, array{}>
	 */
	private function stored(StoredDocument $taskList, int $status = Http::STATUS_OK): DataResponse {
		$response = new DataResponse([
			'etag' => $taskList->etag,
			'modifiedAt' => $taskList->modifiedAt,
			'taskList' => $taskList->document,
		], $status);
		$response->setETag($taskList->etag);
		return $response;
	}
}
