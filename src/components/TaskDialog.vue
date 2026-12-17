<!--
  - SPDX-FileCopyrightText: 2026 Timetable contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup>
import { mdiDelete } from '@mdi/js'
import { translate as t } from '@nextcloud/l10n'
import { computed, reactive, ref, useId } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { MAX_TITLE_LENGTH } from '../utils/tasks.js'

const props = defineProps({
	/** The task to edit. It is not changed. */
	task: {
		type: Object,
		required: true,
	},

	saving: {
		type: Boolean,
		default: false,
	},
})

const emit = defineEmits(['save', 'delete', 'close'])

const form = reactive({ title: props.task.title, notes: props.task.notes, due: props.task.due ?? '' })
const submitted = ref(false)
const dueId = useId()
const titleError = computed(() => submitted.value && form.title.trim() === '')

/**
 * Sends the task to the parent if it has a title.
 */
function save() {
	submitted.value = true
	if (!titleError.value) {
		emit('save', { ...props.task, title: form.title.trim(), notes: form.notes, due: form.due || null })
	}
}
</script>

<template>
	<NcDialog
		open
		isForm
		size="small"
		:name="t('timetable', 'Edit task')"
		@submit.prevent="save"
		@update:open="emit('close')">
		<div class="task-form">
			<NcTextField
				v-model="form.title"
				autofocus
				:label="t('timetable', 'Task')"
				:maxlength="MAX_TITLE_LENGTH"
				:error="titleError"
				:helperText="titleError ? t('timetable', 'Enter a name') : ''" />
			<div>
				<label :for="dueId">{{ t('timetable', 'Due date (optional)') }}</label>
				<input :id="dueId" v-model="form.due" type="date">
			</div>
			<NcTextArea
				v-model="form.notes"
				:label="t('timetable', 'Notes')"
				:maxlength="2000"
				resize="vertical" />
		</div>

		<template #actions>
			<NcButton
				class="task-form__delete"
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
.task-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding-block: 14px 8px;
}

.task-form input[type='date'] {
	width: 100%;
	margin: 0;
}

.task-form__delete {
	margin-inline-end: auto;
}
</style>
