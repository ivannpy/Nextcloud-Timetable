// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { recommendedJavascript } from '@nextcloud/eslint-config'

export default [
	{ ignores: ['.devserver', 'js', 'l10n', 'vendor', 'vendor-bin'] },
	...recommendedJavascript,
	{
		files: ['scripts/**', 'tests/**'],
		rules: {
			'no-console': 'off',
		},
	},
]
