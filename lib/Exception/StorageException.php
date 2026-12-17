<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Exception;

/**
 * The files of the user do not allow the operation. The message is safe to show.
 */
class StorageException extends \Exception {
	public const FOLDER_BLOCKED = 'folder_blocked';
	public const FOLDER_ENCRYPTED = 'folder_encrypted';
	public const FOLDER_SHARED = 'folder_shared';
	public const LIMIT_REACHED = 'limit_reached';
	public const NOT_PERMITTED = 'not_permitted';
	public const NOT_SAVED = 'not_saved';
	public const UNAVAILABLE = 'unavailable';

	public function __construct(
		public readonly string $reason,
		string $message,
		?\Throwable $previous = null,
	) {
		parent::__construct($message, 0, $previous);
	}
}
