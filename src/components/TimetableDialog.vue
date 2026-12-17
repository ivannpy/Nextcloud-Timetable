<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { translate as t } from '@nextcloud/l10n'
import { computed, reactive, ref, useId } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { nameKey } from '../utils/document.js'
import { ALL_DAYS, dayName, sortDays } from '../utils/time.js'

const props = defineProps({
	/** The timetable to edit. It is not changed. */
	timetable: {
		type: Object,
		required: true,
	},

	/** The other timetables */
	others: {
		type: Array,
		required: true,
	},

	/** Either `new`, `edit` or `copy` */
	mode: {
		type: String,
		required: true,
	},

	saving: {
		type: Boolean,
		default: false,
	},
})

const emit = defineEmits(['save', 'close'])

const form = reactive({
	name: props.timetable.name,
	startDate: props.timetable.startDate ?? '',
	endDate: props.timetable.endDate ?? '',
	// The checkboxes work with strings.
	days: props.timetable.days.map(String),
	firstDay: String(props.timetable.firstDay),
})
const submitted = ref(false)
const startId = useId()
const endId = useId()

const title = {
	new: t('timetable', 'New timetable'),
	edit: t('timetable', 'Edit timetable'),
	copy: t('timetable', 'Duplicate timetable'),
}

const nameError = computed(() => {
	if (form.name.trim() === '') {
		return submitted.value ? t('timetable', 'Enter a name') : ''
	}
	// Two devices can still make the same name, and such a timetable must stay editable.
	const key = nameKey(form.name)
	const isTaken = (props.mode !== 'edit' || key !== nameKey(props.timetable.name))
		&& props.others.some(({ name }) => nameKey(name) === key)
	return isTaken ? t('timetable', 'There is already a timetable with this name.') : ''
})
const dateError = computed(() => form.startDate !== '' && form.endDate !== '' && form.endDate < form.startDate)
const daysError = computed(() => form.days.length === 0)

/**
 * Sends the values to the parent if the form is complete.
 */
function save() {
	submitted.value = true
	if (nameError.value || dateError.value || daysError.value) {
		return
	}
	emit('save', {
		name: form.name.trim(),
		startDate: form.startDate || null,
		endDate: form.endDate || null,
		days: form.days.map(Number).sort(),
		firstDay: Number(form.firstDay),
	})
}
</script>

<template>
	<NcDialog
		open
		isForm
		size="small"
		:name="title[mode]"
		@submit.prevent="save"
		@update:open="emit('close')">
		<div class="timetable-form">
			<NcTextField
				v-model="form.name"
				autofocus
				:label="t('timetable', 'Name')"
				:placeholder="t('timetable', 'For example, a term, work or the gym')"
				:maxlength="100"
				:error="nameError !== ''"
				:helperText="nameError" />

			<div class="timetable-form__dates">
				<div>
					<label :for="startId">{{ t('timetable', 'First day (optional)') }}</label>
					<input :id="startId" v-model="form.startDate" type="date">
				</div>
				<div>
					<label :for="endId">{{ t('timetable', 'Last day (optional)') }}</label>
					<input :id="endId" v-model="form.endDate" type="date">
				</div>
			</div>
			<p v-if="dateError" class="timetable-form__error" role="alert">
				{{ t('timetable', 'The last day must not be before the first one.') }}
			</p>
			<p class="timetable-form__hint">
				{{ t('timetable', 'Widgets only show activities between these days.') }}
			</p>

			<fieldset>
				<legend>{{ t('timetable', 'The week starts on') }}</legend>
				<div class="timetable-form__days">
					<NcCheckboxRadioSwitch
						v-for="day in [1, 7]"
						:key="day"
						v-model="form.firstDay"
						type="radio"
						name="firstDay"
						:value="String(day)">
						{{ dayName(day) }}
					</NcCheckboxRadioSwitch>
				</div>
			</fieldset>

			<fieldset>
				<legend>{{ t('timetable', 'Days to show') }}</legend>
				<div class="timetable-form__days">
					<NcCheckboxRadioSwitch
						v-for="day in sortDays(ALL_DAYS, Number(form.firstDay))"
						:key="day"
						v-model="form.days"
						name="days"
						:value="String(day)">
						{{ dayName(day) }}
					</NcCheckboxRadioSwitch>
				</div>
				<p v-if="daysError" class="timetable-form__error" role="alert">
					{{ t('timetable', 'Select at least one day.') }}
				</p>
			</fieldset>
		</div>

		<template #actions>
			<NcButton type="submit" variant="primary" :disabled="saving">
				{{ t('timetable', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.timetable-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-block: 14px 8px;
}

.timetable-form__dates {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.timetable-form__dates > div {
	flex: 1;
}

.timetable-form__dates input {
	width: 100%;
	margin: 0;
}

.timetable-form__days {
	display: grid;
	grid-template-columns: 1fr 1fr;
}

.timetable-form__hint {
	color: var(--color-text-maxcontrast);
}

.timetable-form__error {
	color: var(--color-text-error, var(--color-error-text));
}

.timetable-form legend {
	font-weight: bold;
}
</style>
