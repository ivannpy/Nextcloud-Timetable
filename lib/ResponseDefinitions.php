<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable;

/**
 * @psalm-type TimetableSession = array{
 *     id: string,
 *     day: int<1, 7>,
 *     start: string,
 *     end: string,
 * }
 *
 * @psalm-type TimetableActivity = array{
 *     id: string,
 *     name: string,
 *     color: string,
 *     notes: string,
 *     sessions: list<TimetableSession>,
 * }
 *
 * @psalm-type TimetableDocument = array{
 *     schemaVersion: int,
 *     id: string,
 *     name: string,
 *     startDate: ?string,
 *     endDate: ?string,
 *     days: list<int<1, 7>>,
 *     firstDay: 1|7,
 *     activities: list<TimetableActivity>,
 * }
 *
 * @psalm-type TimetableStored = array{
 *     etag: string,
 *     modifiedAt: int,
 *     timetable: TimetableDocument,
 * }
 *
 * @psalm-type TimetableSummary = array{
 *     id: string,
 *     name: string,
 *     etag: string,
 *     modifiedAt: int,
 *     fileName: string,
 *     startDate: ?string,
 *     endDate: ?string,
 * }
 *
 * @psalm-type TimetableProblem = array{
 *     fileName: string,
 *     reason: 'duplicate_id'|'invalid'|'too_large'|'too_many_files'|'unreadable'|'unsupported_version',
 *     id?: string,
 * }
 *
 * @psalm-type TimetableList = array{
 *     activeId: ?string,
 *     fileCount: int,
 *     timetables: list<TimetableSummary>,
 *     problems: list<TimetableProblem>,
 * }
 *
 * @psalm-type TimetableTask = array{
 *     id: string,
 *     title: string,
 *     notes: string,
 *     due: ?string,
 *     completedAt: ?string,
 *     caldav: ?array{name: string, data: ?string},
 *     caldavOrder: ?int,
 * }
 *
 * @psalm-type TimetableTaskList = array{
 *     schemaVersion: int,
 *     id: string,
 *     name: string,
 *     createdAt: string,
 *     tasks: list<TimetableTask>,
 * }
 *
 * @psalm-type TimetableTaskListStored = array{
 *     etag: string,
 *     modifiedAt: int,
 *     taskList: TimetableTaskList,
 * }
 *
 * @psalm-type TimetableTaskListSummary = array{
 *     id: string,
 *     name: string,
 *     createdAt: string,
 *     etag: string,
 *     modifiedAt: int,
 *     fileName: string,
 *     taskCount: int,
 *     openCount: int,
 * }
 *
 * @psalm-type TimetableTaskListOverview = array{
 *     activeId: ?string,
 *     chosenId: ?string,
 *     followsToday: bool,
 *     fileCount: int,
 *     taskLists: list<TimetableTaskListSummary>,
 *     problems: list<TimetableProblem>,
 * }
 *
 * @psalm-type TimetableError = array{
 *     error: string,
 *     message: string,
 *     field?: string,
 *     etag?: string,
 * }
 */
class ResponseDefinitions {
}
