<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Migration;

use OCA\Timetable\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Removes what the app keeps in the database when it is uninstalled: which timetable
 * and which list widgets show. The files belong to the users, and stay.
 *
 * Nextcloud also runs this when the app is disabled, so widgets then go back to
 * the timetable and the list that they show by default.
 */
class RemovePreferences implements IRepairStep {
	public function __construct(
		private readonly IUserConfig $userConfig,
	) {
	}

	#[\Override]
	public function getName(): string {
		return 'Remove the preferences of Timetable';
	}

	#[\Override]
	public function run(IOutput $output): void {
		$this->userConfig->deleteApp(Application::APP_ID);
	}
}
