<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { mdiClose, mdiDelete, mdiPlus } from '@mdi/js'
import { translate as t } from '@nextcloud/l10n'
import { computed, reactive, ref, useId } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcColorPicker from '@nextcloud/vue/components/NcColorPicker'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { palette, textColor } from '../utils/color.js'
import { createSession } from '../utils/document.js'
import { shownColor, storedColor } from '../utils/theme.js'
import { ALL_DAYS, dayName, sortDays } from '../utils/time.js'

const props = defineProps({
	/** The activity to edit. It is not changed. */
	item: {
		type: Object,
		required: true,
	},

	/** Day that starts the week: 1 (Monday) or 7 (Sunday) */
	firstDay: {
		type: Number,
		required: true,
	},

	isNew: {
		type: Boolean,
		default: false,
	},

	saving: {
		type: Boolean,
		default: false,
	},
})

const emit = defineEmits(['save', 'delete', 'close'])

const form = reactive(JSON.parse(JSON.stringify(props.item)))
const submitted = ref(false)
/** The form keeps the color of the palette, and the user sees the one of the theme. */
const color = computed({
	get: () => shownColor(form.color),
	set: (value) => {
		form.color = storedColor(value)
	},
})
const colors = palette().map(({ color, name }) => ({ color: shownColor(color), name }))
const days = sortDays(ALL_DAYS, props.firstDay)
const errorId = useId()

const nameError = computed(() => submitted.value && form.name.trim() === '')
const endsTooEarly = ({ start, end }) => start !== '' && end !== '' && end <= start
const timeError = computed(() => form.sessions.some(endsTooEarly))

/**
 * Adds a session like the last one, on the next day.
 */
function addSession() {
	const last = form.sessions.at(-1)
	form.sessions.push(last
		? createSession({ day: last.day % 7 + 1, start: last.start, end: last.end })
		: createSession())
}

/**
 * Sends the activity to the parent if the form is complete. The browser checks
 * that the times are filled in.
 */
function save() {
	submitted.value = true
	if (nameError.value || timeError.value) {
		return
	}
	emit('save', JSON.parse(JSON.stringify(form)))
}
</script>

<template>
	<NcDialog
		open
		isForm
		size="normal"
		:name="isNew ? t('timetable', 'New activity') : t('timetable', 'Edit activity')"
		@submit.prevent="save"
		@update:open="emit('close')">
		<div class="activity-form">
			<div class="activity-form__row">
				<NcTextField
					v-model="form.name"
					autofocus
					:label="t('timetable', 'Name')"
					:maxlength="100"
					:error="nameError"
					:helperText="nameError ? t('timetable', 'Enter a name') : ''" />
				<NcColorPicker v-model="color" :palette="colors" advancedFields>
					<NcButton
						:aria-label="t('timetable', 'Change color')"
						:style="{ backgroundColor: color, color: textColor(color) }">
						{{ t('timetable', 'Color') }}
					</NcButton>
				</NcColorPicker>
			</div>

			<fieldset class="activity-form__sessions">
				<legend>{{ t('timetable', 'Days and times') }}</legend>
				<div v-for="(session, index) in form.sessions" :key="session.id" class="activity-form__session">
					<select v-model.number="session.day" :aria-label="t('timetable', 'Day')">
						<option v-for="day in days" :key="day" :value="day">
							{{ dayName(day) }}
						</option>
					</select>
					<input
						v-model="session.start"
						type="time"
						required
						:aria-label="t('timetable', 'Start')">
					<span aria-hidden="true">–</span>
					<input
						v-model="session.end"
						type="time"
						required
						:aria-label="t('timetable', 'End')"
						:aria-invalid="endsTooEarly(session)"
						:aria-describedby="endsTooEarly(session) ? errorId : undefined">
					<NcButton
						variant="tertiary"
						:aria-label="t('timetable', 'Remove this time')"
						:disabled="form.sessions.length === 1"
						@click="form.sessions.splice(index, 1)">
						<template #icon>
							<NcIconSvgWrapper :path="mdiClose" />
						</template>
					</NcButton>
				</div>
				<p
					v-if="timeError"
					:id="errorId"
					class="activity-form__error"
					role="alert">
					{{ t('timetable', 'An activity must end after it starts.') }}
				</p>
				<NcButton variant="tertiary" :disabled="form.sessions.length >= 50" @click="addSession">
					<template #icon>
						<NcIconSvgWrapper :path="mdiPlus" />
					</template>
					{{ t('timetable', 'Add a time') }}
				</NcButton>
			</fieldset>

			<NcTextArea
				v-model="form.notes"
				:label="t('timetable', 'Notes')"
				:maxlength="2000"
				resize="vertical" />
		</div>

		<template #actions>
			<NcButton
				v-if="!isNew"
				class="activity-form__delete"
				variant="tertiary"
				:disabled="saving"
				@click="emit('delete')">
				<template #icon>
					<NcIconSvgWrapper :path="mdiDelete" />
				</template>
				{{ t('timetable', 'Delete') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="saving">
				{{ t('timetable', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.activity-form {
	display: flex;
	flex-direction: column;
	gap: 16px;
	padding-block: 8px;
}

.activity-form__row {
	display: flex;
	align-items: flex-start;
	gap: 8px;
}

/* The labels of the fields float above their border. */
.activity-form__row :deep(.input-field) {
	margin-block-start: 6px;
}

.activity-form__row :deep(.button-vue) {
	margin-block-start: 6px;
}

.activity-form__sessions legend {
	margin-block-end: 4px;
	font-weight: bold;
}

.activity-form__session {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px;
	margin-block-end: 4px;
}

.activity-form__session select,
.activity-form__session input {
	margin: 0;
}

.activity-form__error {
	color: var(--color-text-error, var(--color-error-text));
}

.activity-form__delete {
	margin-inline-end: auto;
}
</style>
