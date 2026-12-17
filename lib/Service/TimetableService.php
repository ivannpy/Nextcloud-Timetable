<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\Model\Listing;
use OCA\Timetable\Model\StoredDocument;
use OCA\Timetable\ResponseDefinitions;
use OCP\Config\IUserConfig;
use OCP\Lock\ILockingProvider;

/**
 * @psalm-import-type TimetableDocument from ResponseDefinitions
 * @extends DocumentService<TimetableDocument>
 */
class TimetableService extends DocumentService {
	public function __construct(TimetableStorage $storage, IUserConfig $userConfig, ILockingProvider $lockingProvider) {
		parent::__construct($storage, $userConfig, $lockingProvider);
	}

	#[\Override]
	protected function activeKey(): string {
		return 'active_timetable';
	}

	#[\Override]
	protected function created(string $userId, Listing $listing, StoredDocument $created): void {
		$chosenId = $this->chosenId($userId);
		if ($listing->find($chosenId) === null && !$listing->mayHave($chosenId)) {
			// Pin the one that is shown, because the new one may come first by name.
			$this->storeActive($userId, $this->active($userId, $listing)?->id() ?? $created->id());
		}
	}
}
