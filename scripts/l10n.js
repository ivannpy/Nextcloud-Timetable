// SPDX-FileCopyrightText: 2026 Timetable contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

// Checks that the translations in l10n/*.json are complete, and writes the
// l10n/*.js files that Nextcloud loads in the browser.
// With --check it writes nothing and fails if a file is out of date.

import { readdir, readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import process from 'node:process'

const ROOT = join(import.meta.dirname, '..')
const CHECK = process.argv.includes('--check')
const PATTERNS = [
	/\bt\(\s*'timetable',\s*'((?:[^'\\]|\\.)*)'/g,
	/->t\(\s*'((?:[^'\\]|\\.)*)'/g,
]

/**
 * @param {string} folder - Folder to search
 * @return {Promise<string[]>} Paths of the source files in it
 */
async function sources(folder) {
	const entries = await readdir(join(ROOT, folder), { recursive: true })
	return entries.filter((name) => /\.(js|vue|php)$/.test(name)).map((name) => join(ROOT, folder, name))
}

const strings = new Set(['Timetable'])
for (const file of [...await sources('src'), ...await sources('lib')]) {
	const code = await readFile(file, 'utf8')
	for (const pattern of PATTERNS) {
		for (const [, text] of code.matchAll(pattern)) {
			strings.add(text.replaceAll('&quot;', '"').replace(/\\(.)/g, '$1'))
		}
	}
}

let failed = false
/**
 * @param {string} message - What is wrong
 */
function fail(message) {
	console.error(message)
	failed = true
}

for (const name of await readdir(join(ROOT, 'l10n'))) {
	if (!name.endsWith('.json')) {
		continue
	}
	const language = name.slice(0, -'.json'.length)
	const { translations, pluralForm } = JSON.parse(await readFile(join(ROOT, 'l10n', name), 'utf8'))
	for (const text of strings) {
		if (!translations[text]) {
			fail(`${language}: missing "${text}"`)
		}
	}
	for (const text of Object.keys(translations)) {
		if (!strings.has(text)) {
			fail(`${language}: unused "${text}"`)
		}
	}

	const path = join(ROOT, 'l10n', `${language}.js`)
	const script = `OC.L10N.register(\n\t"timetable",\n\t${JSON.stringify(translations, null, '\t').replaceAll('\n', '\n\t')},\n\t${JSON.stringify(pluralForm)});\n`
	if (CHECK) {
		if (await readFile(path, 'utf8').catch(() => '') !== script) {
			fail(`${language}: run "npm run l10n"`)
		}
	} else {
		await writeFile(path, script)
	}
}

process.exitCode = failed ? 1 : 0
