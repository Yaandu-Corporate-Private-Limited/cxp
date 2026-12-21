<script setup lang="ts">
import axios from 'axios'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { api, errorMessage } from '../session'
import FeedbackRating from '../components/FeedbackRating.vue'

type CustomerCase = {
  accepts_evidence?: boolean
  reference: string; status: string; progress: keyof typeof progressText
  messages: { version: number; message: string; published_at: string }[]
  replies: { id: number; message: string; created_at: string }[]
  validation: { id: number; state: string; follow_ups: number; survey_version: number; rating: number | null } | null
}
const progressText = {
  under_review: { title: 'Under review', next: 'The team is reviewing your feedback. You can add details in the conversation below.' },
  in_progress: { title: 'Work in progress', next: 'The team is working on your case. Customer updates will appear in the conversation.' },
  update_available: { title: 'Update available', next: 'Read the organisation’s latest message in the conversation below.' },
  awaiting_confirmation: { title: 'Your confirmation is needed', next: 'Read the response and tell us whether it resolved your feedback.' },
  reopened: { title: 'Case reopened', next: 'The team will review the remaining issue. You can add more details below.' },
  closed_unconfirmed: { title: 'Closed without confirmation', next: 'If the issue remains, you can request reopening below.' },
  closed: { title: 'Case closed', next: 'You can read the case conversation below.' },
}
const base = '/api/v1/customer'
const record = ref<CustomerCase>()
type PortalView = 'progress' | 'messages' | 'resolution'
const view = ref<PortalView>('progress')
const panel = ref<HTMLElement>()
async function showView(next: PortalView) {
  view.value = next
  writingReason.value = false
  error.value = notice.value = ''
  await nextTick()
  panel.value?.querySelector<HTMLElement>('h2[data-view]')?.focus()
}
const receivedReference = ref('')
const progress = computed(() => record.value ? progressText[record.value.progress] ?? progressText.under_review : undefined)
const milestones = ['Received', 'Under review', 'Team working on it', 'Resolution shared', 'Customer confirmation']
const activeMilestone = computed(() => {
  switch (record.value?.progress) {
    case 'closed': return 4
    case 'awaiting_confirmation':
    case 'closed_unconfirmed': return 3
    case 'in_progress':
    case 'update_available':
    case 'reopened': return 2
    default: return 1
  }
})
const reference = ref('')
const method = ref<'tracking' | 'otp'>('tracking')
const code = ref('')
const message = ref('')
const evidence = ref<HTMLInputElement>()
const evidenceName = ref('')
watch(evidence, () => { evidenceName.value = '' })
function removeEvidence() {
  if (!evidence.value) return
  evidence.value.value = ''
  checkEvidence()
  evidence.value.focus()
}
function checkEvidence() {
  const input = evidence.value
  if (!input) return
  evidenceName.value = input.files?.[0]?.name ?? ''
  const tooLarge = (input.files?.[0]?.size ?? 0) > 512 * 1024
  input.setCustomValidity(tooLarge ? 'Choose a file no larger than 512 KB.' : '')
  if (tooLarge) input.reportValidity()
}
const reason = ref('')
const rating = ref<number | null>(null)
const decision = ref<'confirmed' | 'partly_resolved' | 'rejected'>('confirmed')
const writingReason = ref(false)
const reopening = computed(() => view.value === 'resolution' && (writingReason.value || validation.value?.state === 'unverified_closed'))
const choices = [
  { value: 'confirmed', label: 'Yes, confirm resolution' },
  { value: 'partly_resolved', label: 'Partly resolved' },
  { value: 'rejected', label: 'No, request reopening' },
] as const

async function editReason(active: boolean) {
  writingReason.value = active
  error.value = ''
  await nextTick()
  panel.value?.querySelector<HTMLElement>(active ? '#reopen-reason' : '.decision-options input:checked')?.focus()
}

const busy = ref(false)
const loading = ref(true)
const error = ref('')
const notice = ref('')
const validation = computed(() => record.value?.validation)
const latestUpdate = computed(() => record.value?.messages.reduce<CustomerCase['messages'][number] | undefined>(
  (latest, item) => !latest || Date.parse(item.published_at) > Date.parse(latest.published_at) ? item : latest,
  undefined,
))
const resolutionShared = computed(() => record.value?.progress === 'awaiting_confirmation' || record.value?.progress === 'closed_unconfirmed')
const timeline = computed(() => [
  ...(record.value?.messages ?? []).map(item => ({ key: 'message-' + item.version, from: 'Organisation', text: item.message, date: item.published_at })),
  ...(record.value?.replies ?? []).map(item => ({ key: 'reply-' + item.id, from: 'You', text: item.message, date: item.created_at })),
].sort((first, second) => Date.parse(first.date) - Date.parse(second.date)))
const copyStatus = ref('')
async function copyReference() {
  if (!record.value) return
  try {
    await navigator.clipboard.writeText(record.value.reference)
    copyStatus.value = 'Reference copied.'
  } catch {
    copyStatus.value = 'Select the reference above to copy it.'
  }
}
let previousMessage = ''
let requestKey = ''

async function load() {
  try {
    record.value = (await api.get<CustomerCase>(base + '/case')).data
    if (view.value === 'resolution' && !['pending', 'unverified_closed'].includes(record.value.validation?.state ?? '')) {
      writingReason.value = false
      view.value = 'progress'
    }
  } catch (failure) {
    if (!axios.isAxiosError(failure) || failure.response?.status !== 401) throw failure
    clearCase()
  }
}

onMounted(async () => {
  try { await load() } catch { error.value = 'The case could not be loaded.' }
  finally { loading.value = false }
})

async function run(task: () => Promise<unknown>, success: string) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await task()
    notice.value = success
  } catch (failure) {
    if (axios.isAxiosError(failure) && failure.response?.status === 401) {
      clearCase()
      error.value = 'Your case session expired. Verify your access again.'
    } else if (axios.isAxiosError(failure) && failure.response?.status === 409) {
      error.value = failure.response.data.message
      await load().catch(() => undefined)
    } else {
      error.value = errorMessage(failure, 'The request could not be completed.')
    }
  } finally {
    busy.value = false
  }
}

function signIn() {
  view.value = 'progress'
  return run(async () => {
    const { data } = await api.post<{ progress?: 'received'; reference?: string }>(base + '/session', {
      reference: reference.value.trim(), method: method.value, code: code.value.trim(),
    })
    code.value = ''
    if (data.progress === 'received') {
      record.value = undefined
      receivedReference.value = data.reference ?? ''
      return
    }
    receivedReference.value = ''
    await load()
  }, '')
}

function requestCode() {
  return run(() => api.post(base + '/code', { reference: reference.value.trim() }),
    'If email sign-in is available for this reference, a code will be sent.')
}

function reply() {
  if (message.value !== previousMessage) {
    previousMessage = message.value
    requestKey = crypto.randomUUID()
  }
  return run(async () => {
    await api.post(base + '/replies', { message: message.value, request_key: requestKey })
    message.value = ''
    previousMessage = ''
    await load()
    await nextTick()
    panel.value?.querySelector<HTMLElement>('.customer-timeline li:last-child')?.scrollIntoView({ block: 'center' })
  }, 'Reply recorded.')
}

function decide() {
  if (!reopening.value && decision.value !== 'confirmed') return editReason(true)
  if (reopening.value && !reason.value.trim()) return

  return run(async () => {
    const values = {
      validation: validation.value?.id,
      decision: validation.value?.state === 'unverified_closed' ? 'rejected' : decision.value,
      rating: rating.value, reason: reopening.value ? reason.value.trim() : null,
    }
    const file = reopening.value && evidence.value?.files?.[0]
    if (file) {
      const body = new FormData()
      for (const [key,value] of Object.entries(values)) if (value != null) body.append(key, String(value))
      body.append('attachment', file)
      await api.post(base + '/decision', body)
    } else await api.post(base + '/decision', values)
    await load()
    await showView('progress')
    reason.value = ''
    rating.value = null
    decision.value = 'confirmed'
  }, 'Resolution decision recorded.')
}

function clearCase() {
  view.value = 'progress'
  writingReason.value = false
  code.value = receivedReference.value = ''
  record.value = undefined
  copyStatus.value = ''
  reference.value = ''
  message.value = ''
  reason.value = ''
  rating.value = null
  decision.value = 'confirmed'
  previousMessage = ''
  requestKey = ''
}

function signOut() {
  return run(async () => {
    await api.delete(base + '/session')
    clearCase()
  }, 'Signed out.')
}
</script>

<template>
  <main class="entry customer-entry">
    <header class="customer-header">
      <div class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
      <RouterLink to="/feedback">Share feedback</RouterLink>
    </header>
    <div ref="panel" class="entry-panel feedback-public portal-page" :class="{ conversation: record && view === 'messages' }">
      <h1 :class="{ 'sr-only': record }">Track feedback</h1>
      <p v-if="loading" role="status">Checking case access…</p>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="notice" role="status">{{ notice }}</p>
      <section v-if="receivedReference" class="customer-progress" aria-labelledby="received-heading">
        <h2 id="received-heading">Feedback received</h2>
        <p>Keep your receipt and access code. Check this reference again later for updates.</p>
        <p><strong class="case-reference">{{ receivedReference }}</strong></p>
        <button type="button" class="secondary" @click="receivedReference = ''">Back to tracking</button>
      </section>
      <template v-else-if="!loading && !record">
        <p class="entry-help">Use the reference from your feedback receipt to view updates and reply privately.</p>
        <form @submit.prevent="signIn">
          <label>Feedback reference <input v-model="reference" maxlength="26" autocapitalize="characters" spellcheck="false" required></label>
          <label>Access method
            <select v-model="method" @change="code = ''">
              <option value="tracking">Anonymous tracking code</option>
              <option value="otp">Email sign-in code</option>
            </select>
          </label>
          <button v-if="method === 'otp'" type="button" class="secondary" :disabled="busy || reference.trim().length !== 26" @click="requestCode">Request email code</button>
          <label>{{ method === 'otp' ? 'Email sign-in code' : 'Anonymous tracking code' }}
            <input v-model="code" :maxlength="method === 'otp' ? 6 : 32" :autocomplete="method === 'otp' ? 'one-time-code' : 'off'" :inputmode="method === 'otp' ? 'numeric' : 'text'" required>
          </label>
          <button class="primary" :disabled="busy">View my case</button>
        </form>
        <RouterLink class="entry-footer" to="/feedback">Send new feedback</RouterLink>
      </template>
      <template v-else-if="record">
        <div class="section-heading customer-case-summary">
          <div><strong class="case-reference">{{ record.reference }}</strong><button type="button" class="text-button" @click="copyReference">Copy reference</button><span v-if="copyStatus" role="status">{{ copyStatus }}</span></div>
          <button class="secondary" :disabled="busy" @click="signOut">Sign out</button>
        </div>
        <button v-if="view !== 'progress' && !reopening" type="button" :disabled="busy" class="text-button" @click="showView('progress')">← Back to progress</button>
        <section v-if="view === 'progress' && progress" class="customer-progress" aria-labelledby="customer-progress-heading">
          <h2 id="customer-progress-heading" tabindex="-1" data-view>{{ progress.title }}</h2>
          <p>{{ progress.next }}</p>
          <ol class="portal-timeline" aria-label="Feedback progress">
            <li v-for="(milestone, index) in milestones" :key="milestone"
              :class="{ reached: index <= activeMilestone }"
              :aria-current="index === activeMilestone ? 'step' : undefined">
              {{ milestone }}
            </li>
          </ol>
          <div v-if="latestUpdate" class="portal-update">
            <h3>{{ resolutionShared ? 'What we did' : 'Latest update' }}</h3>
            <p class="feedback-message">{{ latestUpdate.message }}</p>
          </div>
          <div class="button-row">
            <button v-if="validation && ['pending', 'unverified_closed'].includes(validation.state)" class="primary" @click="showView('resolution')">Review resolution</button>
            <button :class="resolutionShared ? 'secondary' : 'primary'" @click="showView('messages')">{{ record.progress === 'update_available' ? 'Read update' : 'Send a message' }}</button>
            <button type="button" class="secondary" :disabled="busy" @click="run(load, 'Status refreshed.')">Refresh status</button>
          </div>
        </section>
        <section v-if="view === 'messages'" class="portal-messages">
        <h2 id="customer-conversation" tabindex="-1" data-view>Messages</h2>
        <p class="entry-intro">Only messages meant for you appear here.</p>
        <p v-if="!timeline.length">There are no messages yet.</p>
        <ol v-else class="customer-timeline">
          <li v-for="item in timeline" :key="item.key" :class="{ 'customer-own-message': item.from === 'You' }">
            <header><strong>{{ item.from }}</strong><time :datetime="item.date">{{ new Date(item.date).toLocaleDateString() }}</time></header>
            <p class="feedback-message">{{ item.text }}</p>
          </li>
        </ol>
        </section>
        <section v-if="validation && (view === 'resolution' || (view === 'progress' && !['pending', 'unverified_closed'].includes(validation.state)))" class="customer-decision" :class="{ reopening: reopening }" aria-labelledby="validation-title">
          <h2 id="validation-title" tabindex="-1" data-view>{{ reopening ? 'Tell us what is still wrong' : validation.state === 'pending' ? 'Was your feedback resolved?' : 'Resolution decision' }}</h2>
          <div v-if="view === 'resolution' && !reopening && latestUpdate" class="portal-update">
            <h3>What we did</h3><p class="feedback-message">{{ latestUpdate.message }}</p>
          </div>
          <p v-if="validation.state === 'unverified_closed'">Closed without your confirmation. You can still request reopening.</p>
          <p v-else-if="validation.state === 'confirmed'">You confirmed the resolution.</p>
          <p v-else-if="validation.state === 'partly_resolved'">Your feedback was partly resolved. The team will follow up on what is still outstanding.</p>
          <p v-else-if="validation.state === 'rejected'">Your request to reopen the case was recorded.</p>
          <p v-else-if="validation.follow_ups">Please confirm whether the resolution addressed your feedback.</p>
          <form v-if="['pending', 'unverified_closed'].includes(validation.state)" class="structure-editor" @submit.prevent="decide">
            <fieldset v-if="!reopening" class="decision-options" :disabled="busy">
              <legend class="sr-only">Did this resolve your feedback?</legend>
              <label v-for="choice in choices" :key="choice.value">
                <input v-model="decision" type="radio" name="resolution" :value="choice.value" required>
                {{ choice.label }}
              </label>
            </fieldset>
            <template v-else>
              <p class="entry-intro">Tell the team what still needs attention. You can add a photo or document.</p>
              <label for="reopen-reason">Reason for reopening</label>
              <textarea id="reopen-reason" v-model="reason" placeholder="Describe what is still a problem" rows="5" maxlength="2000" required :readonly="busy"></textarea>
            </template>
            <div v-if="record.accepts_evidence" v-show="reopening" :key="validation.id" class="reopen-evidence">
              <label>
                <span aria-hidden="true">＋</span> Add a photo or document (optional)
                <input ref="evidence" type="file" accept=".png,.jpg,.jpeg,.pdf" :disabled="busy || !reopening"
                  aria-describedby="evidence-help" @change="checkEvidence">
              </label>
              <div v-if="evidenceName" class="reopen-file">
                <span>{{ evidenceName }}</span>
                <button type="button" class="text-button" :disabled="busy" @click="removeEvidence">Remove</button>
              </div>
              <p id="evidence-help" class="form-help">PDF, PNG or JPEG up to 512 KB. Files are scanned before saving.</p>
            </div>
            <FeedbackRating v-if="!reopening" v-model="rating" label="How satisfied are you? (optional)" clear-label="Clear rating" />
            <button class="primary" :disabled="busy || (reopening && !reason.trim())">
              {{ reopening ? 'Request reopening' : decision === 'confirmed' ? 'Submit decision' : 'Continue' }}
            </button>
            <button v-if="reopening" type="button" class="secondary" :disabled="busy"
              @click="validation.state === 'pending' ? editReason(false) : showView('progress')">
              {{ validation.state === 'pending' ? 'Back to resolution' : 'Back to progress' }}
            </button>
          </form>
        </section>
        <section v-if="view === 'messages'" class="customer-replies" aria-labelledby="reply-title">
          <h2 class="sr-only" id="reply-title">Send a private reply</h2>
          <form class="structure-editor" @submit.prevent="reply">
            <label><span class="sr-only">Private reply</span> <textarea v-model="message" placeholder="Write a message" :readonly="busy" rows="2" maxlength="4000" required></textarea></label>
            <button class="primary" :disabled="busy || !message.trim()">Send reply</button>
          </form>
        </section>
      </template>
    </div>
  </main>
</template>

<style scoped>
.customer-entry { font-family: var(--staff-font); }
</style>
