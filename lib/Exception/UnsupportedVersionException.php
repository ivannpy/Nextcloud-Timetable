<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Timetable contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Timetable\Exception;

/**
 * The document was written by a newer version of the app or of a client.
 */
class UnsupportedVersionException extends InvalidTimetableException {
}
