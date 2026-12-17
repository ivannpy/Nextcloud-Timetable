<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Exception;

/**
 * The stored timetable is not the one that the client based its change on.
 */
class ConflictException extends \Exception {
	public function __construct(
		public readonly string $currentEtag,
	) {
		parent::__construct('The timetable was changed in the meantime');
	}
}
