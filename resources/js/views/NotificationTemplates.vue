<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, ref, watch } from 'vue'
import { api, errorMessage } from '../session'

type Template = { key: string; message: string; default_message: string; customised: boolean; revision: number }

const endpoint = '/api/v1/notification-templates'
const titles: Record<string, string> = {
  recognition_approved: 'Approved recognition',
  scheduled_report: 'Scheduled report ready',
  sla_reminder: 'SLA reminder',
  sla_breached: 'SLA breach',
  verification_requested: 'Verification requested',
  verification_decided: 'Verification decision',
  sla_exception_requested: 'SLA exception requested',
  sla_exception_decided: 'SLA exception decision',
}
const templates = ref<Template[]>([])
const key = ref('')
const selected = computed(() => templates.value.find(template => template.key === key.value))
const draft = ref('')
const busy = ref(false)
const error = ref('')
const notice = ref('')

watch(selected, template => { draft.value = template?.message ?? '' }, { immediate: true })

async function load() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    templates.value = (await api.get<{ data: Template[] }>(endpoint)).data.data
    key.value ||= templates.value[0]?.key ?? ''
  } catch (failure) {
    error.value = errorMessage(failure, 'Could not load templates.')
  } finally {
    busy.value = false
  }
}

async function publish(operation: 'save' | 'reset') {
  if (busy.value || !selected.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const current = selected.value
    const result = (await api.put<{ data: Template }>(endpoint + '/' + current.key, {
      operation, revision: current.revision, ...(operation === 'save' ? { message: draft.value.trim() } : {}),
    })).data.data
    templates.value = templates.value.map(template => template.key === result.key ? result : template)
    notice.value = operation === 'save' ? 'Template saved.' : 'Default message restored.'
  } catch (failure) {
    error.value = axios.isAxiosError(failure) && failure.response?.status === 409
      ? 'This template changed. Reload templates before editing.'
      : errorMessage(failure, 'Could not save the template.')
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <header class="queue-heading">
    <h1>Notification templates</h1>
    <div class="button-row">
      <RouterLink class="secondary workspace-action" to="/operations">Back to operations</RouterLink>
      <button type="button" class="secondary" :disabled="busy" @click="load">Reload templates</button>
    </div>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="busy && !templates.length" role="status">Loading templates…</p>
  <form v-if="selected" class="panel task-form" @submit.prevent="publish('save')">
    <label>Notification
      <select v-model="key" :disabled="busy">
        <option v-for="template in templates" :key="template.key" :value="template.key">{{ titles[template.key] || template.key }}</option>
      </select>
    </label>
    <label>Message <textarea v-model="draft" required minlength="3" maxlength="140" rows="3" aria-describedby="template-help"></textarea></label>
    <p id="template-help">Use plain text without customer details. Changes apply to future notices.</p>
    <p>Default message: {{ selected.default_message }}</p>
    <div class="button-row">
      <button class="primary" :disabled="busy || draft.trim() === selected.message || draft.trim().length < 3">Save template</button>
      <button type="button" class="secondary" :disabled="busy || !selected.customised" @click="publish('reset')">Restore default</button>
    </div>
  </form>
</template>
