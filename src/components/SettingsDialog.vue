<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { translate as t } from '@nextcloud/l10n'
import { useIsDarkTheme } from '@nextcloud/vue/composables/useIsDarkTheme'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { allThemes, setTheme, theme } from '../utils/theme.js'

defineProps({
	/** Whether widgets switch to the list of the day */
	followsToday: { type: Boolean, required: true },
	/** Whether the lists are also calendars over CalDAV */
	caldav: { type: Boolean, required: true },
	saving: { type: Boolean, required: true },
})
defineEmits(['update:followsToday', 'update:caldav', 'close'])

const isDark = useIsDarkTheme()
/** Which colors of the palette the pictures of the themes show, from top to bottom in each column */
const PREVIEW = [[5, 2], [0, 3], [7, 4], [1, 8]]
</script>

<template>
	<NcAppSettingsDialog open :name="t('timetable', 'Settings')" @update:open="$emit('close')">
		<NcAppSettingsSection id="timetable-colors" :name="t('timetable', 'Colors')">
			<fieldset class="themes">
				<legend class="hidden-visually">
					{{ t('timetable', 'Colors') }}
				</legend>
				<label v-for="{ id, name, colors, background } in allThemes()" :key="id" class="theme">
					<input
						type="radio"
						name="timetable-theme"
						class="theme__input"
						:value="id"
						:checked="theme === id"
						@change="setTheme(id)">
					<span
						class="theme__picture"
						:style="{ backgroundColor: background?.[isDark ? 'dark' : 'light'] ?? (isDark ? '#171717' : '#ffffff') }"
						aria-hidden="true">
						<span v-for="column in PREVIEW" :key="column[0]" class="theme__column">
							<span
								v-for="index in column"
								:key="index"
								class="theme__block"
								:style="{ backgroundColor: colors[index] }" />
						</span>
					</span>
					<span class="theme__name">{{ name }}</span>
				</label>
			</fieldset>
			<p class="themes__hint">
				{{ t('timetable', 'A theme changes all colors at once, only in this browser. Colors that you mixed yourself stay as they are.') }}
			</p>
		</NcAppSettingsSection>
		<NcAppSettingsSection id="timetable-widgets" :name="t('timetable', 'Widgets')">
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="followsToday"
				:disabled="saving"
				@update:modelValue="$emit('update:followsToday', $event)">
				{{ t('timetable', 'Show the task list for today') }}
				<template #description>
					{{ t('timetable', 'A list named after the current day replaces the one of another day. If you pin a list with another name, such as "Shopping", it stays. This applies to all your devices.') }}
				</template>
			</NcCheckboxRadioSwitch>
		</NcAppSettingsSection>
		<NcAppSettingsSection id="timetable-caldav" :name="t('timetable', 'Other apps')">
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="caldav"
				:disabled="saving"
				@update:modelValue="$emit('update:caldav', $event)">
				{{ t('timetable', 'Show the task lists in other task apps') }}
				<template #description>
					{{ t('timetable', 'The lists become task calendars over CalDAV, for apps such as Nextcloud Tasks or Reminders on Apple devices. The Calendar app of Nextcloud then shows them too. This applies to all your devices.') }}
				</template>
			</NcCheckboxRadioSwitch>
		</NcAppSettingsSection>
	</NcAppSettingsDialog>
</template>

<style scoped>
.themes {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
	gap: 12px;
}

.themes__hint {
	margin-block-start: 8px;
	color: var(--color-text-maxcontrast);
}

.theme {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 4px;
	cursor: pointer;
}

.theme__input {
	position: absolute;
	opacity: 0;
	pointer-events: none;
}

.theme__picture {
	display: flex;
	box-sizing: border-box;
	width: 100%;
	padding: 8px;
	border-radius: var(--border-radius-element, 8px);
	gap: 4px;
	outline: 1px solid var(--color-border-dark);
}

.theme__column {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 4px;
}

.theme__block {
	height: 14px;
	border-radius: 4px;
}

.theme__column:nth-child(odd) .theme__block:first-child,
.theme__column:nth-child(even) .theme__block:last-child {
	height: 24px;
}

.theme__input:checked + .theme__picture {
	outline: 3px solid var(--color-primary-element);
}

.theme__input:focus-visible + .theme__picture {
	outline: 3px solid var(--color-main-text);
	outline-offset: 2px;
}

.theme__input:checked ~ .theme__name {
	font-weight: bold;
}
</style>
