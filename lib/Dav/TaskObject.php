<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Dav;

use Sabre\CalDAV\ICalendarObject;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAVACL\IACL;

/**
 * A task as a file with a VTODO.
 */
class TaskObject implements ICalendarObject, IACL {
	public function __construct(
		private readonly TaskListCalendar $list,
		private readonly string $principal,
		private readonly string $name,
		private readonly string $data,
		private readonly int $modifiedAt,
	) {
	}

	public static function etag(string $data): string {
		return '"' . substr(hash('sha256', $data), 0, 32) . '"';
	}

	#[\Override]
	public function getName() {
		return $this->name;
	}

	#[\Override]
	public function setName($name) {
		throw new Forbidden('Tasks can not be renamed');
	}

	#[\Override]
	public function get() {
		return $this->data;
	}

	#[\Override]
	public function put($data) {
		return $this->list->saveTask($this->name, $data, $this->getETag());
	}

	#[\Override]
	public function delete() {
		$this->list->deleteTask($this->name, $this->getETag());
	}

	#[\Override]
	public function getETag() {
		return self::etag($this->data);
	}

	#[\Override]
	public function getContentType() {
		return 'text/calendar; charset=utf-8; component=vtodo';
	}

	#[\Override]
	public function getSize() {
		return strlen($this->data);
	}

	#[\Override]
	public function getLastModified() {
		return $this->modifiedAt;
	}

	#[\Override]
	public function getOwner() {
		return $this->principal;
	}

	#[\Override]
	public function getGroup() {
		return null;
	}

	#[\Override]
	public function getACL() {
		return $this->list->getACL();
	}

	#[\Override]
	public function setACL(array $acl) {
		throw new Forbidden('Setting ACL is not supported on this node');
	}

	#[\Override]
	public function getSupportedPrivilegeSet() {
		return null;
	}
}
