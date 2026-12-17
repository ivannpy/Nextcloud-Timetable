// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { getLoggerBuilder } from '@nextcloud/logger'

export default getLoggerBuilder()
	.setApp('timetable')
	.detectUser()
	.build()
