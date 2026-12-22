<script setup lang="ts">
import { ref } from 'vue'
import { api, errorMessage } from '../session'
import { useStaffDate } from '../staff-display'

export type Policies = {
  available: boolean
  cap: number | null
  version: number | null
  items: { id: number; kind: string; state: string; value: number | null; reference: string | null; reason: string | null; created_at: string; can_decide: boolean }[]
}
const props = defineProps<{ policies: Policies; threshold?: number }>()
const emit = defineEmits<{ refresh: [] }>()
const date = useStaffDate()
const kind = ref(props.threshold === undefined ? 'retention' : 'classifier')
const value = ref(props.threshold === undefined ? undefined : Math.round(props.threshold * 100))
const reason = ref('')
const reference = ref('')
const busy = ref(false)
const error = ref('')
const result = ref('')
async function save(id?: number, state?: string) {
  busy.value = true
  error.value = result.value = ''
  try {
    if (id) await api.put('/api/v1/operations/reviews/' + id, { state })
    else await api.post('/api/v1/operations/reviews', {
      kind: kind.value, version: props.policies.version, reason: reason.value,
      value: value.value, reference: reference.value,
    })
    reason.value = reference.value = ''
    result.value = id ? 'Decision recorded.' : kind.value === 'classifier' ? 'Review threshold saved.' : 'Submitted for independent review.'
    emit('refresh')
  } catch (failure) { error.value = errorMessage(failure, 'Unable to record this request.') }
  finally { busy.value = false }
}
</script>

<template>
  <div class="structure-editor">
    <h3>{{ threshold === undefined ? 'Retention and deletion requests' : 'Review policy' }}</h3>
    <p v-if="threshold === undefined">Retention caps apply to new feedback only. A second administrator must review requests. Approval does not delete a record.</p>
    <p v-if="threshold === undefined"><strong>Current cap</strong> · {{ policies.cap ? policies.cap + ' days' : 'Channel settings' }}</p>
    <form class="structure-editor" @submit.prevent="save()">
      <label v-if="threshold === undefined">Request type
        <select v-model="kind"><option value="retention">Retention cap</option><option value="deletion">Deletion review</option></select>
      </label>
      <label v-if="kind === 'deletion'">Feedback reference<input v-model.trim="reference" required maxlength="26"></label>
      <label v-else>{{ kind === 'classifier' ? 'Review below (%)' : 'Maximum retention (days)' }}
        <input v-model.number="value" type="number" min="1" :max="kind === 'classifier' ? 100 : 365" required>
      </label>
      <label>Reason (omit personal information)<textarea v-model.trim="reason" rows="2" maxlength="500" required /></label>
      <button class="primary" :disabled="busy || !reason">{{ kind === 'classifier' ? 'Save policy' : 'Request approval' }}</button>
    </form>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <p v-if="result" role="status">{{ result }}</p>
    <ul class="record-list">
      <li v-for="item in policies.items" :key="item.id">
        <div>
          <strong>{{ item.kind }} #{{ item.id }} · {{ item.state }}</strong>
          <p v-if="item.value">{{ item.value }} {{ item.kind === 'classifier' ? '%' : 'days' }}</p>
          <p v-if="item.reference">{{ item.reference }}</p>
          <p class="feedback-message">{{ item.reason }}</p>
          <small>{{ date(item.created_at) }}</small>
          <div v-if="item.can_decide" class="button-row">
            <button class="secondary" :disabled="busy" @click="save(item.id,'rejected')">Reject</button>
            <button class="primary" :disabled="busy" @click="save(item.id,'approved')">Approve</button>
          </div>
        </div>
      </li>
    </ul>
  </div>
</template>
