<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Controller;

use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Exception\ConflictException;
use OCA\Timetable\Exception\StorageException;
use OCA\Timetable\ResponseDefinitions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * What the API for each kind of document has in common.
 *
 * @psalm-import-type TimetableError from ResponseDefinitions
 */
abstract class DocumentOCSController extends OCSController {
	public function __construct(
		IRequest $request,
		private readonly ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * The server rejects anonymous requests before they get here. The ID is only
	 * nullable because the controller is created before that check.
	 */
	protected function user(): string {
		return $this->userId ?? throw new OCSForbiddenException();
	}

	/**
	 * Reads the ETag that a change is based on. Web servers that compress responses
	 * may hand out `W/"abc"` or `"abc-gzip"` for the ETag `abc`.
	 */
	protected function parseEtag(string $header): ?string {
		if (preg_match('/\A(?:W\/)?"?([^"\s,*]+?)(?:-gzip|-br|;gzip)?"?\z/', trim($header), $matches) !== 1) {
			return null;
		}
		return $matches[1];
	}

	/**
	 * @return DataResponse<Http::STATUS_NOT_FOUND, TimetableError, array{}>
	 */
	protected function notFound(): DataResponse {
		return new DataResponse(
			['error' => 'not_found', 'message' => 'It does not exist'],
			Http::STATUS_NOT_FOUND,
		);
	}

	/**
	 * @return DataResponse<Http::STATUS_PRECONDITION_FAILED, TimetableError, array{}>
	 */
	protected function conflict(ConflictException $e): DataResponse {
		return new DataResponse(
			['error' => 'conflict', 'message' => $e->getMessage(), 'etag' => $e->currentEtag],
			Http::STATUS_PRECONDITION_FAILED,
		);
	}

	/**
	 * @return DataResponse<Http::STATUS_PRECONDITION_REQUIRED, TimetableError, array{}>
	 */
	protected function preconditionRequired(): DataResponse {
		return new DataResponse(
			['error' => 'precondition_required', 'message' => 'Send either If-Match or If-None-Match: *'],
			Http::STATUS_PRECONDITION_REQUIRED,
		);
	}

	/**
	 * @return DataResponse<Http::STATUS_LOCKED, TimetableError, array{}>
	 */
	protected function locked(): DataResponse {
		return new DataResponse(
			['error' => 'locked', 'message' => 'Another change is in progress, try again'],
			Http::STATUS_LOCKED,
		);
	}

	/**
	 * @return DataResponse<Http::STATUS_CONFLICT|Http::STATUS_FORBIDDEN|Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_SERVICE_UNAVAILABLE, TimetableError, array{}>
	 */
	protected function storageError(StorageException $e): DataResponse {
		return new DataResponse(
			['error' => $e->reason, 'message' => $e->getMessage()],
			match ($e->reason) {
				StorageException::FOLDER_BLOCKED,
				StorageException::FOLDER_ENCRYPTED,
				StorageException::FOLDER_SHARED => Http::STATUS_CONFLICT,
				StorageException::LIMIT_REACHED, StorageException::NOT_SAVED => Http::STATUS_INSUFFICIENT_STORAGE,
				StorageException::UNAVAILABLE => Http::STATUS_SERVICE_UNAVAILABLE,
				default => Http::STATUS_FORBIDDEN,
			},
		);
	}
}
