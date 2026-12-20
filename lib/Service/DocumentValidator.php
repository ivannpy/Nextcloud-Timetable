<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Service;

use OCA\Timetable\Exception\InvalidTimetableException;
use OCA\Timetable\Exception\UnsupportedVersionException;

/**
 * Turns untrusted input, from a request or a file, into a normalized document.
 *
 * Only known fields survive.
 *
 * @template T of array{id: string, name: string, ...}
 */
abstract class DocumentValidator {
	public const MAX_NAME_LENGTH = 100;
	public const MAX_NOTES_LENGTH = 2000;

	private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

	/**
	 * @param array<array-key, mixed> $input
	 * @return T
	 * @throws InvalidTimetableException
	 */
	abstract public function validate(array $input): array;

	/**
	 * @param array<array-key, mixed> $input
	 */
	protected function checkVersion(array $input, int $supported): void {
		$version = $input['schemaVersion'] ?? null;
		if (!is_int($version) || $version < 1) {
			throw new InvalidTimetableException('schemaVersion', 'must be a positive integer');
		}
		if ($version > $supported) {
			throw new UnsupportedVersionException('schemaVersion', 'is newer than this server supports');
		}
	}

	/**
	 * Archived documents are only hidden in the lists of the clients. Only `true` is stored, so that a
	 * document that was never archived keeps its ETag.
	 *
	 * @param array<array-key, mixed> $input
	 * @return array{archived?: true}
	 */
	protected function archived(array $input): array {
		$archived = $input['archived'] ?? false;
		if (!is_bool($archived)) {
			throw new InvalidTimetableException('archived', 'must be true or false');
		}
		return $archived ? ['archived' => true] : [];
	}

	public function isId(string $id): bool {
		return preg_match(self::UUID, $id) === 1;
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	protected function id(array $input, string $path): string {
		$id = $input['id'] ?? null;
		// Swift prints UUIDs in upper case.
		$id = is_string($id) ? strtolower($id) : '';
		if (!$this->isId($id)) {
			throw new InvalidTimetableException($path . 'id', 'must be a UUID');
		}
		return $id;
	}

	/**
	 * @param array<array-key, mixed> $input
	 * @param array<string, true> $seen
	 */
	protected function uniqueId(array $input, string $path, array &$seen): string {
		$id = $this->id($input, $path);
		if (isset($seen[$id])) {
			throw new InvalidTimetableException($path . 'id', 'is used more than once');
		}
		$seen[$id] = true;
		return $id;
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	protected function text(
		array $input,
		string $key,
		string $path,
		int $maxLength,
		bool $required = false,
		bool $multiline = false,
	): string {
		$text = $input[$key] ?? '';
		if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) {
			throw new InvalidTimetableException($path . $key, 'must be a string');
		}

		// Control characters have no place in labels. Notes keep their line breaks.
		$text = str_replace(["\r\n", "\r"], "\n", $text);
		$text = $multiline
			? preg_replace('/[^\P{Cc}\n\t]/u', '', $text)
			: preg_replace('/\p{Cc}+/u', ' ', $text);
		$text = trim((string)$text);

		// Spaces of any kind and invisible characters do not make a name.
		if ($required && preg_match('/[^\p{Z}\p{C}]/u', $text) !== 1) {
			throw new InvalidTimetableException($path . $key, 'must not be empty');
		}
		if (mb_strlen($text, 'UTF-8') > $maxLength) {
			throw new InvalidTimetableException($path . $key, "must have at most $maxLength characters");
		}
		return $text;
	}

	/**
	 * @param array<array-key, mixed> $input
	 */
	protected function date(array $input, string $key, string $path = ''): ?string {
		$date = $input[$key] ?? null;
		if ($date === null) {
			return null;
		}
		if (!is_string($date)
			|| preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) !== 1
			|| !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
			throw new InvalidTimetableException($path . $key, 'must be a date such as 2026-08-10');
		}
		return $date;
	}

	/**
	 * @param array<array-key, mixed> $input
	 * @return list<mixed>
	 */
	protected function list(array $input, string $key, string $path, int $max): array {
		$list = $input[$key] ?? [];
		if (!is_array($list) || !array_is_list($list)) {
			throw new InvalidTimetableException($path . $key, 'must be a list');
		}
		if (count($list) > $max) {
			throw new InvalidTimetableException($path . $key, "must have at most $max entries");
		}
		return $list;
	}
}
