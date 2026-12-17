# SPDX-FileCopyrightText: 2026 Timetable contributors
# SPDX-License-Identifier: AGPL-3.0-or-later

app_name = timetable
artifacts = build/artifacts
# Only what the app needs to run. The app has no PHP dependencies.
files = appinfo css img js l10n lib templates CHANGELOG.md LICENSE README.md

# The archive must not tell who built it. macOS has another tar than Linux.
ifneq (,$(findstring bsdtar,$(shell tar --version)))
tar_flags = --no-xattrs --no-mac-metadata --uid 0 --gid 0 --uname '' --gname ''
else
tar_flags = --owner=0 --group=0 --numeric-owner
endif

.PHONY: all check appstore clean

all:
	npm ci
	npm run build

# Everything that does not need a running server.
check:
	composer lint
	composer cs:check
	composer psalm
	composer test:unit
	npm run lint
	npm run stylelint
	npm run l10n -- --check
	npm test

# Writes the archive for the app store. Signing is a later step: see docs/publicar.md.
appstore: clean all
	mkdir -p $(artifacts)/$(app_name)
	cp -R $(files) $(artifacts)/$(app_name)
	find $(artifacts) \( -name '.gitkeep' -o -name '.DS_Store' -o -name '*.map' \) -delete
	COPYFILE_DISABLE=1 tar $(tar_flags) -czf $(artifacts)/$(app_name).tar.gz -C $(artifacts) $(app_name)
	rm -r $(artifacts)/$(app_name)

clean:
	rm -rf $(artifacts)
	rm -rf js/*.mjs js/*.map js/*.license css/*.css
