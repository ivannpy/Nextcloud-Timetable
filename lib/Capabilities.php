<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable;

use OCA\Timetable\AppInfo\Application;
use OCA\Timetable\Service\TaskListValidator;
use OCA\Timetable\Service\TimetableStorage;
use OCA\Timetable\Service\TimetableValidator;
use OCP\Capabilities\ICapability;

/**
 * Lets native clients find out whether the app is installed and what it speaks.
 */
class Capabilities implements ICapability {
	/**
	 * @return array{timetable: array{apiVersions: list<string>, schemaVersion: int, folder: string, taskListSchemaVersion: int, maxFiles: int, archive: bool}}
	 */
	#[\Override]
	public function getCapabilities(): array {
		return [
			Application::APP_ID => [
				'apiVersions' => ['v1'],
				'schemaVersion' => TimetableValidator::SCHEMA_VERSION,
				'folder' => TimetableStorage::FOLDER,
				// Clients look at this to find out whether there are task lists.
				'taskListSchemaVersion' => TaskListValidator::SCHEMA_VERSION,
				'maxFiles' => TimetableStorage::MAX_FILES,
				// Documents keep `archived`. Older servers drop it.
				'archive' => true,
			],
		];
	}
}
