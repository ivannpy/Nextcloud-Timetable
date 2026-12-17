<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Model;

use OCA\Timetable\ResponseDefinitions;

/**
 * The documents of one kind.
 *
 * @template-covariant T of array{id: string, name: string, ...}
 * @psalm-import-type TimetableProblem from ResponseDefinitions
 */
final readonly class Listing {
	/**
	 * @param list<StoredDocument<T>> $documents sorted by name
	 * @param list<TimetableProblem> $problems files in the folder that could not be used
	 * @param int $fileCount files of all kinds, which share the limit
	 */
	public function __construct(
		public array $documents,
		public array $problems,
		public int $fileCount,
	) {
	}

	/**
	 * Whether some files are not in the folder for their kind of document.
	 */
	public function isUntidy(): bool {
		foreach ($this->documents as $document) {
			if ($document->isInRoot()) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a document that is not listed may still exist.
	 */
	public function isIncomplete(): bool {
		foreach ($this->problems as $problem) {
			if ($problem['reason'] === 'unreadable' || $problem['reason'] === 'too_many_files') {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the document may still exist, although it is not listed.
	 */
	public function mayHave(string $id): bool {
		return $this->isIncomplete() || in_array($id, array_column($this->problems, 'id'), true);
	}

	/**
	 * @return ?StoredDocument<T>
	 */
	public function find(string $id): ?StoredDocument {
		foreach ($this->documents as $document) {
			if ($document->id() === $id) {
				return $document;
			}
		}
		return null;
	}
}
