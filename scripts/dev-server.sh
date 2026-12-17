#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Timetable contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Runs a local Nextcloud with this app enabled, without Docker.
# It uses SQLite and PHP's built-in web server, so it is for development only.
#
#   scripts/dev-server.sh            install if needed, then serve
#   scripts/dev-server.sh setup      install only
#   scripts/dev-server.sh occ ...    run an occ command
#
# NEXTCLOUD_VERSION, PORT and PHP can be overridden from the environment.
set -euo pipefail

NEXTCLOUD_VERSION="${NEXTCLOUD_VERSION:-35.0.4}"
PORT="${PORT:-8080}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BASE="$ROOT/.devserver/$NEXTCLOUD_VERSION"
SERVER="$BASE/nextcloud"

if [[ -z "${PHP:-}" ]]; then
	PHP=/opt/homebrew/opt/php@8.5/bin/php
	[[ -x "$PHP" ]] || PHP="$(command -v php)"
fi

occ() {
	"$PHP" -d memory_limit=1G "$SERVER/occ" "$@"
}

download() {
	local name="nextcloud-$NEXTCLOUD_VERSION.tar.bz2"
	local url="https://download.nextcloud.com/server/releases/$name"
	mkdir -p "$BASE"
	curl --fail --location --proto '=https' --output "$BASE/$name" "$url"
	curl --fail --location --proto '=https' --silent --output "$BASE/$name.sha256" "$url.sha256"
	# The checksum file also lists the metadata file, which is not downloaded.
	(cd "$BASE" && grep " [ *]$name\$" "$name.sha256" | shasum -a 256 --check -)
	tar -xjf "$BASE/$name" -C "$BASE"
	rm "$BASE/$name" "$BASE/$name.sha256"
}

# Links each part of the app instead of the whole repository: .devserver is
# inside the repository, so one link to the root would be a loop.
link_app() {
	local target="$SERVER/apps-extra/timetable"
	mkdir -p "$target"
	for part in appinfo css img js l10n lib templates; do
		ln -sfn "$ROOT/$part" "$target/$part"
	done
}

setup() {
	[[ -f "$SERVER/occ" ]] || download
	link_app
	if ! occ status | grep -q 'installed: true'; then
		cat > "$SERVER/config/apps.config.php" <<-'PHP'
			<?php
			$CONFIG = ['apps_paths' => [
				['path' => OC::$SERVERROOT . '/apps', 'url' => '/apps', 'writable' => false],
				['path' => OC::$SERVERROOT . '/apps-extra', 'url' => '/apps-extra', 'writable' => true],
			]];
		PHP
		# The installer refuses to run on macOS, which is not supported for production,
		# unless CI is set.
		CI=1 occ maintenance:install --database sqlite --admin-user admin --admin-pass admin
		occ config:system:set debug --type boolean --value true
		occ config:system:set trusted_domains 0 --value "localhost:$PORT"
		occ app:disable firstrunwizard || true
		# Only reachable from this machine, so the short password is accepted.
		occ app:disable password_policy || true
		OC_PASS=alice occ user:add --password-from-env --display-name Alice alice
	fi
	occ app:enable timetable
}

case "${1:-serve}" in
	setup) setup ;;
	occ) shift; occ "$@" ;;
	serve)
		setup
		echo "http://localhost:$PORT (admin/admin, alice/alice)"
		cd "$SERVER"
		PHP_CLI_SERVER_WORKERS=6 exec "$PHP" -d memory_limit=1G -S "localhost:$PORT"
		;;
	*) echo "Unknown command: $1" >&2; exit 64 ;;
esac
