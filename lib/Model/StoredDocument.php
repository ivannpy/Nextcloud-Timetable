<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Model;

/**
 * A timetable or a list of tasks together with the state of the file that holds it.
 *
 * @template-covariant T of array{id: string, name: string, ...}
 */
final readonly class StoredDocument {
	/**
	 * @param T $document
	 * @param string $fileName its path in the ".Timetable" folder
	 */
	public function __construct(
		public array $document,
		public string $etag,
		public int $modifiedAt,
		public string $fileName,
	) {
	}

	public function id(): string {
		return $this->document['id'];
	}

	public function name(): string {
		return $this->document['name'];
	}

	/**
	 * Whether the file is not in the folder for its kind of document.
	 */
	public function isInRoot(): bool {
		return !str_contains($this->fileName, '/');
	}
}
