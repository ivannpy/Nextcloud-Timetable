// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.js',
}, {
	createEmptyCSSEntryPoints: true,
	extractLicenseInformation: true,
	thirdPartyLicense: false,
})
