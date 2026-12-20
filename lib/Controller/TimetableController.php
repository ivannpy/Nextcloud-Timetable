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
use OCA\Timetable\Service\TimetableService;
use OCA\Timetable\Service\TimetableValidator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\Lock\LockedException;

/**
 * The API for the web interface and for native clients. See docs/api.md.
 *
 * @psalm-import-type TimetableDocument from ResponseDefinitions
 * @psalm-import-type TimetableError from ResponseDefinitions
 * @psalm-import-type TimetableList from ResponseDefinitions
 * @psalm-import-type TimetableStored from ResponseDefinitions
 */
class TimetableController extends DocumentOCSController {
	public function __construct(
		IRequest $request,
		private readonly TimetableService $service,
		private readonly TimetableValidator $validator,
		?string $userId,
	) {
		parent::__construct($request, $userId);
	}

	/**
	 * List the timetables
	 *
	 * @return DataResponse<Http::STATUS_OK, TimetableList, array{}>|DataResponse<Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Timetables returned
	 * 403: The folder can not be read
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/timetables')]
	public function index(): DataResponse {
		try {
			$listing = $this->service->list($this->user());
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
		return new DataResponse([
			'activeId' => $this->service->active($this->user(), $listing)?->id(),
			'fileCount' => $listing->fileCount,
			'folderId' => $listing->folderId,
			'timetables' => array_map(static fn (StoredDocument $timetable): array => [
				'id' => $timetable->id(),
				'name' => $timetable->name(),
				'etag' => $timetable->etag,
				'modifiedAt' => $timetable->modifiedAt,
				'fileName' => $timetable->fileName,
				'startDate' => $timetable->document['startDate'],
				'endDate' => $timetable->document['endDate'],
				'archived' => $timetable->document['archived'] ?? false,
			], $listing->documents),
			'problems' => $listing->problems,
		]);
	}

	/**
	 * Get the timetable that widgets show
	 *
	 * Supports `If-None-Match: "<etag>"`, so that a widget can check for changes cheaply.
	 *
	 * @return DataResponse<Http::STATUS_OK, TimetableStored, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Timetable returned
	 * 403: The folder can not be read
	 * 404: There are no timetables
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/active')]
	public function active(): DataResponse {
		try {
			return $this->stored($this->service->getActive($this->user()));
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
	}

	/**
	 * Choose the timetable that widgets show
	 *
	 * @param string $id ID of the timetable
	 * @return DataResponse<Http::STATUS_OK, array{activeId: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Timetable chosen
	 * 403: The folder can not be read
	 * 404: The timetable does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/active')]
	public function setActive(string $id): DataResponse {
		$id = strtolower($id);
		try {
			$this->service->setActive($this->user(), $id);
		} catch (TimetableNotFoundException) {
			return $this->notFound();
		} catch (LockedException) {
			return $this->locked();
		} catch (StorageException $e) {
			return $this->storageError($e);
		}
		return new DataResponse(['activeId' => $id]);
	}

	/**
	 * Get a timetable
	 *
	 * Supports `If-None-Match: "<etag>"`.
	 *
	 * @param string $id ID of the timetable
	 * @return DataResponse<Http::STATUS_OK, TimetableStored, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 *
	 * 200: Timetable returned
	 * 403: The folder can not be read
	 * 404: The timetable does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 423: A file is being changed, try again
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/timetables/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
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
	 * Create or replace a timetable
	 *
	 * The client picks the ID. Send `If-None-Match: *` to create a timetable, or
	 * `If-Match` with the ETag of the version that the change is based on to replace it.
	 *
	 * @param string $id ID of the timetable, a UUID
	 * @param array<string, mixed> $timetable The whole timetable
	 * @return DataResponse<Http::STATUS_OK|Http::STATUS_CREATED, TimetableStored, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_SERVICE_UNAVAILABLE|Http::STATUS_LOCKED|Http::STATUS_PRECONDITION_FAILED|Http::STATUS_PRECONDITION_REQUIRED, TimetableError, array{}>
	 *
	 * 200: Timetable replaced
	 * 201: Timetable created
	 * 400: The timetable is not valid
	 * 403: The folder can not be changed
	 * 404: The timetable to replace does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 412: The timetable was changed in the meantime, or the ID is taken
	 * 423: Another change is in progress, try again
	 * 428: Neither `If-Match` nor `If-None-Match: *` was sent
	 * 503: The storage is not available
	 * 507: The folder is full, or the timetable is too large
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[RequestHeader(name: 'if-match', description: 'ETag of the version to replace')]
	#[RequestHeader(name: 'if-none-match', description: '`*` to create a timetable')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/timetables/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
	public function save(string $id, array $timetable = []): DataResponse {
		$etag = $this->parseEtag($this->request->getHeader('if-match'));
		$create = trim($this->request->getHeader('if-none-match')) === '*';
		if (($etag === null) === !$create) {
			return $this->preconditionRequired();
		}

		try {
			$document = $this->validator->validate($timetable);
			if ($document['id'] !== strtolower($id)) {
				throw new InvalidTimetableException('id', 'must be the ID in the URL');
			}
			return $etag === null
				? $this->stored($this->service->create($this->user(), $document), Http::STATUS_CREATED)
				: $this->stored($this->service->update($this->user(), $document, $etag));
		} catch (InvalidTimetableException $e) {
			return new DataResponse([
				'error' => 'invalid_timetable',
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
	 * Delete a timetable
	 *
	 * The file goes to the trash bin of the user, if the server has one. Send `If-Match` with the ETag of
	 * the version to delete.
	 *
	 * @param string $id ID of the timetable
	 * @return DataResponse<Http::STATUS_OK, array{deleted: true}, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_SERVICE_UNAVAILABLE|Http::STATUS_LOCKED|Http::STATUS_PRECONDITION_FAILED|Http::STATUS_PRECONDITION_REQUIRED, TimetableError, array{}>
	 *
	 * 200: Timetable deleted
	 * 403: The folder can not be changed
	 * 404: The timetable does not exist
	 * 409: The folder is a file, or belongs to another user
	 * 412: The timetable was changed in the meantime
	 * 423: Another change is in progress, try again
	 * 428: `If-Match` was not sent
	 * 503: The storage is not available
	 * 507: The folder is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[RequestHeader(name: 'if-match', description: 'ETag of the version to delete')]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/timetables/{id}', requirements: ['id' => '[0-9a-fA-F-]{36}'])]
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
	 * @param StoredDocument<TimetableDocument> $timetable
	 * @param S $status
	 * @return DataResponse<S, TimetableStored, array{}>
	 */
	private function stored(StoredDocument $timetable, int $status = Http::STATUS_OK): DataResponse {
		$response = new DataResponse([
			'etag' => $timetable->etag,
			'modifiedAt' => $timetable->modifiedAt,
			'timetable' => $timetable->document,
		], $status);
		$response->setETag($timetable->etag);
		return $response;
	}
}
