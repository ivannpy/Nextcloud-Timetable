<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { translate as t } from '@nextcloud/l10n'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'

defineProps({
	/** Whether widgets switch to the list of the day */
	followsToday: { type: Boolean, required: true },
	saving: { type: Boolean, required: true },
})
defineEmits(['update:followsToday', 'close'])
</script>

<template>
	<NcAppSettingsDialog open :name="t('timetable', 'Settings')" @update:open="$emit('close')">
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
	</NcAppSettingsDialog>
</template>
