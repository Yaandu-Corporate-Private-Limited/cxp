<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../session'
import { caseError, label } from './types'

type Audience = 'private' | 'public'
type Action = 'submit' | 'approve' | 'return' | 'publish'
type Version = {
  id: number; audience: Audience; version: number; state: string; body: string; own_draft: boolean
  history: { action: string; actor_id: number; created_at: string; reason: string | null }[]
}
type Responses = { can_draft: boolean; can_review: boolean; can_publish: boolean; local_writing_enabled: boolean; versions: Version[] }
type CustomerMessage = { version: number; message: string; published_at: string }
const props = defineProps<{ reference: string }>()
const root = '/api/v1/cases/' + props.reference
const responses = ref<Responses>()
const audience = ref<Audience>('private')
const drafts = ref<Record<Audience, string>>({ private: '', public: '' })
const text = computed({
  get: () => drafts.value[audience.value],
  set: value => { drafts.value[audience.value] = value },
})
const suggestion = ref<{ body: string; basis: 'generic' | 'reviewed_feedback' | 'local_model' }>()
const draftLocale = ref<'en' | 'ta'>('en')
const reason = ref('')
const privacyConfirmed = ref(false)
const preview = ref<CustomerMessage[]>()
const busy = ref(false)
const error = ref('')
const notice = ref('')
const versions = computed(() => responses.value?.versions.filter(version => version.audience === audience.value) ?? [])
const current = computed(() => versions.value[0])
const draftWithStarter = computed(() => suggestion.value
  ? [text.value, suggestion.value.body].filter(Boolean).join('\n\n') : text.value)
const canDraft = computed(() => responses.value?.can_draft && !['in_review', 'approved'].includes(current.value?.state ?? ''))
const canReview = computed(() => responses.value?.can_review && current.value && !current.value.own_draft)
const stateLabel: Record<string, string> = { in_review: 'In review', rework: 'Returned for rework', published: 'Released', release_ready: 'Ready for publication' }
const actionLabel: Record<string, string> = { draft: 'Draft saved', submit: 'Submitted for review', approve: 'Approved', return: 'Returned for rework', publish: 'Released', superseded: 'Superseded' }

async function load() {
  responses.value = (await api.get<Responses>(root + '/responses')).data
}

onMounted(async () => {
  try { await load() } catch (failure) { error.value = caseError(failure, 'Response history could not be loaded.') }
})

const audiences = ['private', 'public'] as const

function audienceStatus(kind: Audience) {
  const latest = responses.value?.versions.find(version => version.audience === kind)
  if (drafts.value[kind]) return 'Unsaved draft'
  return latest ? stateLabel[latest.state] ?? label(latest.state) : 'No draft'
}

function changeAudience(kind: Audience) {
  if (kind === audience.value || busy.value) return
  audience.value = kind
  suggestion.value = undefined
  reason.value = ''
  privacyConfirmed.value = false
  notice.value = ''
  error.value = ''
}

async function perform(task: () => Promise<unknown>, success: string) {
  error.value = ''
  notice.value = ''
  busy.value = true
  try {
    await task()
    await load()
    if (preview.value !== undefined) await loadPreview()
    notice.value = success
  } catch (failure) {
    error.value = caseError(failure, 'The response could not be changed.')
    try { await load() } catch { /* The original error remains visible. */ }
  } finally {
    busy.value = false
  }
}

async function suggest(mode?: 'model') {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  suggestion.value = undefined
  try {
    suggestion.value = (await api.get(root + '/response-suggestion', {
      params: { audience: audience.value, locale: draftLocale.value, mode },
    })).data
  } catch (failure) {
    error.value = caseError(failure, 'Could not generate a draft starter.')
  } finally {
    busy.value = false
  }
}

function useSuggestion() {
  if (!suggestion.value || draftWithStarter.value.length > 4000) return
  text.value = draftWithStarter.value
  suggestion.value = undefined
}
function draft() {
  return perform(async () => {
    await api.post(root + '/responses', { audience: audience.value, body: text.value, base_version: current.value?.version ?? 0 })
    text.value = ''
    suggestion.value = undefined
  }, 'Response draft saved.')
}

function advance(action: Action) {
  const id = current.value?.id
  if (!id || busy.value) return
  if (action === 'approve' && (!canReview.value || (audience.value === 'public' && !privacyConfirmed.value))) return
  if (action === 'return' && !reason.value.trim()) return
  return perform(async () => {
    await api.put(root + '/responses/' + id, { action, reason: action === 'return' ? reason.value : undefined,
      privacy_confirmed: action === 'approve' && audience.value === 'public' ? privacyConfirmed.value : undefined })
    reason.value = ''
    privacyConfirmed.value = false
  }, action === 'publish' && audience.value === 'public' ? 'Public release approval recorded.' : actionLabel[action] + '.')
}

async function loadPreview() {
  preview.value = (await api.get<{ messages: CustomerMessage[] }>(root + '/resolution-preview')).data.messages
}

async function togglePreview() {
  if (preview.value !== undefined) {
    preview.value = undefined
    return
  }
  try { await loadPreview() } catch (failure) { error.value = caseError(failure, 'The customer preview could not be loaded.') }
}
</script>

<template>
  <section class="structure-editor" aria-labelledby="response-heading">
    <h3 id="response-heading">Resolution responses</h3>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <template v-if="responses">
      <div class="response-audiences" role="group" aria-label="Audience">
        <button v-for="kind in audiences" :key="kind" type="button" :disabled="busy"
          :aria-pressed="audience === kind" @click="changeAudience(kind)">
          <strong>{{ kind === 'private' ? 'Private customer message' : 'Public response' }}</strong>
          <small>{{ audienceStatus(kind) }}</small>
        </button>
      </div>
      <p v-if="audience === 'public'" class="form-help">Use plain text and omit names, personal information and clinical details. Release records approval for publication in Yaandu CX.</p>
      <p v-else class="form-help">Released messages appear in the customer preview for this case.</p>
      <template v-if="current">
        <p>Version {{ current.version }} · {{ stateLabel[current.state] ?? label(current.state) }}</p>
        <p class="feedback-message">{{ current.body }}</p>
        <label v-if="canReview && current.state === 'in_review' && audience === 'public'" class="check-label">
          <input v-model="privacyConfirmed" type="checkbox"> I reviewed this text for personal and clinical information.
        </label>
        <div class="button-row">
          <button v-if="responses.can_draft && current.state === 'draft'" class="secondary" :disabled="busy" @click="advance('submit')">Submit response for review</button>
          <button v-if="canReview && current.state === 'in_review'" class="primary" :disabled="busy || (audience === 'public' && !privacyConfirmed)" @click="advance('approve')">Approve response</button>
          <button v-if="responses.can_publish && current.state === 'approved'" class="primary" :disabled="busy" @click="advance('publish')">{{ audience === 'public' ? 'Record public release approval' : 'Release response' }}</button>
        </div>
        <form v-if="canReview && ['in_review', 'approved'].includes(current.state)" class="structure-editor" @submit.prevent="advance('return')">
          <label>Reason for rework <textarea v-model="reason" maxlength="1000" rows="2" required></textarea></label>
          <button class="secondary" :disabled="busy || !reason.trim()">Return response for rework</button>
        </form>
      </template>
      <form v-if="canDraft" class="structure-editor" @submit.prevent="draft">
        <label>Draft starter language
          <select v-model="draftLocale" :disabled="busy" @change="suggestion = undefined">
            <option value="en">English</option>
            <option value="ta">தமிழ்</option>
          </select>
        </label>
        <div class="button-row">
          <button type="button" class="secondary" :disabled="busy" @click="suggest()">Suggest draft starter</button>
          <button v-if="responses.local_writing_enabled" type="button" class="secondary" :disabled="busy" @click="suggest('model')">Suggest model wording</button>
        </div>
        <div v-if="suggestion">
          <p role="status">{{ suggestion.basis === 'local_model' ? 'Review this model-generated wording before saving.' : suggestion.basis === 'reviewed_feedback' ? 'Starter based on reviewed feedback.' : 'General acknowledgement starter.' }}</p>
          <p :lang="draftLocale">{{ suggestion.body }}</p>
          <button type="button" class="secondary" :disabled="busy || draftWithStarter.length > 4000" @click="useSuggestion">{{ text.trim() ? 'Append starter to draft' : 'Use starter in draft' }}</button>
        </div>
        <label>Response draft <textarea v-model="text" maxlength="4000" rows="4" required></textarea></label>
        <div class="button-row">
          <button class="secondary" :disabled="busy">Save new draft</button>
          <button v-if="current" class="text-button" type="button" :disabled="busy" @click="text = current.body">Copy latest wording</button>
        </div>
      </form>
      <details v-if="versions.length">
        <summary>Version history</summary>
        <ul class="record-list">
          <li v-for="version in versions" :key="version.id">
            <div>
              <strong>Version {{ version.version }} · {{ stateLabel[version.state] ?? label(version.state) }}</strong>
              <p v-if="version.id !== current?.id" class="feedback-message">{{ version.body }}</p>
              <ul>
                <li v-for="event in version.history" :key="event.action">
                  {{ actionLabel[event.action] }} · Staff {{ event.actor_id }} · {{ event.created_at }}
                  <span v-if="event.reason">{{ event.reason }}</span>
                </li>
              </ul>
            </div>
          </li>
        </ul>
      </details>
      <div><button class="secondary" :aria-expanded="preview !== undefined" :disabled="busy" @click="togglePreview">{{ preview === undefined ? 'Preview customer messages' : 'Hide customer preview' }}</button></div>
      <div v-if="preview !== undefined">
        <h4>Released private messages</h4>
        <p v-if="!preview.length">No released private messages.</p>
        <ul v-else class="record-list">
          <li v-for="message in preview" :key="message.version"><p class="feedback-message">{{ message.message }}</p></li>
        </ul>
      </div>
    </template>
  </section>
</template>
