<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\ResponseDefinitions;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILockManager;
use OCP\IConfig;
use OCP\Lockdown\ILockdownManager;
use Psr\Log\LoggerInterface;

/**
 * @psalm-import-type TimetableDocument from ResponseDefinitions
 * @extends DocumentStorage<TimetableDocument>
 */
class TimetableStorage extends DocumentStorage {
	public function __construct(
		IRootFolder $rootFolder,
		IFilenameValidator $filenameValidator,
		TimetableValidator $validator,
		LoggerInterface $logger,
		ILockdownManager $lockdownManager,
		IConfig $config,
		ILockManager $lockManager,
	) {
		parent::__construct($rootFolder, $filenameValidator, $validator, $logger, $lockdownManager, $config, $lockManager);
	}

	#[\Override]
	protected function subfolder(): string {
		return self::TIMETABLES;
	}

	/**
	 * The first version kept timetables there, and users may still put one there by hand.
	 */
	#[\Override]
	protected function usesRoot(): bool {
		return true;
	}
}
