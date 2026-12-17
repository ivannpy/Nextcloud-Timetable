<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Exception;

class InvalidTimetableException extends \Exception {
	/**
	 * @param string $field path of the offending value, such as `activities[0].sessions[1].end`
	 */
	public function __construct(
		public readonly string $field,
		string $message,
	) {
		parent::__construct($message);
	}
}
