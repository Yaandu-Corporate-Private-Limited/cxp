<script setup lang="ts">
import { useStaffDate } from '../staff-display'
const formatDate = useStaffDate()
import { onMounted, ref } from 'vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import { api } from '../session'
import { caseError, label } from './types'

type Conversation = {
  replies: { id: number; message: string; created_at: string }[]
  validation: { id: number; evidence: boolean; can_close: boolean; attempts: {sequence:number; created_at:string}[]; limit:number; next:string|null; state: string; follow_ups: number; rating: number | null; reason: string | null; reassignment_pending: boolean } | null
}
const emit = defineEmits<{ closed: [] }>()
const props = defineProps<{ reference: string }>()
const conversation = ref<Conversation>()
const error = ref('')

const reason = ref('')
const saving = ref(false)
async function closeCase() {
  saving.value = true
  try {
    await api.post('/api/v1/cases/' + props.reference + '/customer/close', { validation: conversation.value?.validation?.id, reason: reason.value })
    reason.value = ''
    await load()
    emit('closed')
  } catch (failure) { error.value = caseError(failure, 'Closure could not be confirmed.') }
  finally { saving.value = false }
}

async function load() {
  error.value = ''
  try {
    conversation.value = (await api.get<Conversation>('/api/v1/cases/' + props.reference + '/customer')).data
  } catch (failure) {
    error.value = caseError(failure, 'Customer replies could not be loaded.')
  }
}

onMounted(load)
</script>

<template>
  <section class="structure-editor" aria-labelledby="customer-conversation-heading">
    <div class="section-heading">
      <h3 id="customer-conversation-heading">Customer replies and validation</h3>
      <button class="secondary" @click="load">Refresh customer updates</button>
    </div>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <template v-if="conversation">
      <div v-if="conversation.validation" class="validation-status">
        <StatusBadge :label="label(conversation.validation.state)"
          :tone="conversation.validation.state === 'confirmed' ? 'success' : 'neutral'" />
        <span>Follow-ups {{ conversation.validation.follow_ups }}</span>
        <span v-if="conversation.validation.rating">Rating {{ conversation.validation.rating }}/5</span>
      </div>
      <p v-else class="form-help">No customer validation recorded.</p>
      <template v-if="conversation.validation">
        <ol v-if="conversation.validation.attempts?.length">
          <li v-for="item in conversation.validation.attempts" :key="item.sequence">Follow-up {{ item.sequence }} recorded · {{ formatDate(item.created_at) }}</li>
        </ol>
        <p v-if="conversation.validation.next">Next review {{ formatDate(conversation.validation.next) }} · Limit {{ conversation.validation.limit }}</p>
        <a v-if="conversation.validation.evidence" :href="'/api/v1/cases/' + reference + '/customer/evidence/' + conversation.validation.id" download>Download reopening evidence</a>
        <form v-if="conversation.validation.can_close" class="structure-editor" @submit.prevent="closeCase">
          <label>Closure reason<textarea v-model.trim="reason" maxlength="1000" required /></label>
          <button class="secondary" :disabled="saving || !reason">Close without confirmation</button>
        </form>
      </template>
      <p v-if="conversation.validation?.reassignment_pending">Choose a new case owner for the reopening request.</p>
      <p v-if="conversation.validation?.reason" class="feedback-message">{{ conversation.validation.reason }}</p>
      <p v-if="!conversation.replies.length">No customer replies.</p>
      <ul v-else class="record-list">
        <li v-for="item in conversation.replies" :key="item.id">
          <p class="feedback-message">{{ item.message }}</p>
          <time v-if="formatDate(item.created_at)" :datetime="item.created_at">{{ formatDate(item.created_at) }}</time>
        </li>
      </ul>
    </template>
  </section>
</template>
