<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Exception;

class TimetableNotFoundException extends \Exception {
	public function __construct() {
		parent::__construct('The timetable does not exist');
	}
}
