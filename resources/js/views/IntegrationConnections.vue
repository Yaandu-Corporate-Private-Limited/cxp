<script setup lang="ts">
import { useStaffDate } from '../staff-display'
import { onMounted, ref } from 'vue'
import Button from '../components/staff-ui/Button.vue'
import { api } from '../session'
import { caseError } from '../casework/types'

const formatStaffDate = useStaffDate()

type Connection = { reference: string; name: string; branch: string; active: number; branch_active: boolean; last_received_at: string | null }
type History = { name: string; days: { day: string; received: number; replayed: number; rejected: number; conflicts: number }[] }
const history = ref<History>()
const endpoint = '/api/v1/integration-connections'
const rows = ref<Connection[]>([])
const branches = ref<{ id: number; name: string }[]>([])
const name = ref('')
const branch = ref<number>()
const issued = ref<{ reference: string; secret: string }>()
const pending = ref<{ reference: string; action: 'rotate' | 'revoke' }>()
const busy = ref(false)
const error = ref('')
const notice = ref('')
const page = ref(1)
const hasMore = ref(false)

async function load(target = page.value) {
  const { data } = await api.get(endpoint, { params: { page: target } })
  rows.value = data.data
  branches.value = data.branches
  hasMore.value = data.has_more
  page.value = target
}

async function perform(operation: () => Promise<void>) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try { await operation() } catch (failure) {
    error.value = caseError(failure, 'The integration request could not be completed.')
  } finally {
    busy.value = false
  }
}

onMounted(() => perform(load))

function create() {
  return perform(async () => {
    const { data } = await api.post(endpoint, { name: name.value, branch_id: branch.value })
    issued.value = data
    name.value = ''
    branch.value = undefined
    notice.value = 'Integration connection created.'
    await load(1)
  })
}

function loadHistory(reference: string) {
  return perform(async () => {
    history.value = undefined
    history.value = (await api.get<History>(endpoint + '/' + reference + '/delivery-history')).data
  })
}

function update() {
  return perform(async () => {
    if (!pending.value) return
    const { reference, action } = pending.value
    const { data } = await api.put(endpoint + '/' + reference, { action })
    pending.value = undefined
    issued.value = action === 'rotate' ? data : undefined
    notice.value = action === 'rotate' ? 'Signing secret rotated.' : 'Integration connection revoked.'
    await load()
  })
}
const revokeDialog = ref<HTMLDialogElement>()
const revokeTrigger = ref<HTMLElement>()

function startRevocation(reference: string, event: MouseEvent) {
  pending.value = { reference, action: 'revoke' }
  revokeTrigger.value = event.currentTarget as HTMLElement
  revokeDialog.value?.showModal()
}

function closeRevocation() {
  pending.value = undefined
  revokeTrigger.value?.focus()
}

async function confirmRevocation() {
  await update()
  if (!pending.value) revokeDialog.value?.close()
}

async function copyPath(reference: string) {
  try {
    await navigator.clipboard.writeText('/api/v1/integrations/feedback/' + reference + '/events')
    notice.value = 'Webhook path copied.'
  } catch {
    error.value = 'Could not copy the webhook path.'
  }
}

const createOpen = ref(false)
</script>

<template>
  <div class="queue-heading"><div><h1>Integration connections</h1><p class="staff-page-description">Manage where feedback comes from.</p></div><button type="button" class="primary" :aria-expanded="createOpen" @click="createOpen = !createOpen">Add connection</button></div>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <section class="panel feedback-detail" aria-labelledby="google-business-profile">
    <div class="section-heading">
      <h2 id="google-business-profile">Google Business Profile</h2>
      <span class="queue-status">Unavailable</span>
    </div>
    <p>Google review access is pending. Once available, you can connect by signing in with the Google account that manages your locations.</p>
  </section>
  <section v-if="issued" class="panel structure-editor" aria-label="New signing secret">
    <h2>New signing secret</h2>
    <p>Save this secret securely. It is shown once.</p>
    <label>Signing secret <input :value="issued.secret" type="text" readonly autocomplete="off" spellcheck="false"></label>
    <button type="button" class="secondary" @click="issued = undefined">Hide signing secret</button>
  </section>
  <form v-if="createOpen" class="panel structure-editor" @submit.prevent="create">
    <h2>Add a feedback webhook</h2>
    <label>Connection name <input v-model="name" required maxlength="120" :disabled="busy"></label>
    <label>Branch
      <select v-model="branch" required :disabled="busy">
        <option :value="undefined" disabled>Choose a branch</option>
        <option v-for="item in branches" :key="item.id" :value="item.id">{{ item.name }}</option>
      </select>
    </label>
    <button class="primary" :disabled="busy || !branches.length">Create connection</button>
  </form>
  <section class="panel feedback-detail structure-editor" aria-label="Feedback connections">
    <h2>Feedback connections</h2>
    <p v-if="!rows.length && !busy">No connections yet.</p>
    <ul class="record-list">
      <li v-for="row in rows" :key="row.reference">
        <div>
          <strong>{{ row.name }}</strong>
          <p class="staff-record-meta">{{ row.branch }} · <span class="queue-status">{{ !row.active ? 'Revoked' : row.branch_active ? 'Active' : 'Branch inactive' }}</span></p>
          <p>Webhook path <code>/…/{{ row.reference.slice(-6) }}/events</code> <button type="button" class="text-button" @click="copyPath(row.reference)">Copy webhook path</button></p>
          <p v-if="row.last_received_at">Last accepted event <time :datetime="row.last_received_at">{{ formatStaffDate(row.last_received_at) }}</time></p>
        </div>
        <div class="button-row">
          <button class="secondary" :disabled="busy" @click="loadHistory(row.reference)">Delivery history</button>
          <template v-if="row.active">
          <button class="secondary" :disabled="busy" @click="pending = { reference: row.reference, action: 'rotate' }">Rotate secret</button>
          <Button variant="danger" :disabled="busy" @click="startRevocation(row.reference, $event)">Revoke connection</Button>
          </template>
        </div>
        <div v-if="pending?.reference === row.reference && pending.action === 'rotate'" class="structure-editor">
          <p>The previous secret stops working immediately.</p>
          <div class="button-row">
            <button class="primary" :disabled="busy" @click="update">Confirm rotation</button>
            <button class="secondary" :disabled="busy" @click="pending = undefined">Cancel</button>
          </div>
        </div>
      </li>
    </ul>
    <div v-if="page > 1 || hasMore" class="button-row">
      <button class="secondary" :disabled="busy || page <= 1" @click="perform(() => load(page - 1))">Previous</button>
      <button class="secondary" :disabled="busy || !hasMore" @click="perform(() => load(page + 1))">Next</button>
    </div>
  </section>
  <dialog ref="revokeDialog" class="panel revoke-dialog" aria-labelledby="connection-revoke-heading"
    @close="closeRevocation" @cancel="busy && $event.preventDefault()">
    <h2 id="connection-revoke-heading">Revoke connection</h2>
    <p>Revocation permanently stops this connection.</p>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <div class="button-row">
      <button type="button" class="secondary" autofocus :disabled="busy" @click="revokeDialog?.close()">Cancel</button>
      <Button variant="danger" :loading="busy" @click="confirmRevocation">Confirm revocation</Button>
    </div>
  </dialog>
  <section v-if="history" class="panel" aria-labelledby="delivery-history-heading">
    <h2 id="delivery-history-heading">Delivery history</h2>
    <p>{{ history.name }} · Last 30 UTC calendar days</p>
    <p v-if="!history.days.length">No signed delivery outcomes recorded in this period.</p>
    <ul v-else class="record-list">
      <li v-for="day in history.days" :key="day.day">
        <strong><time :datetime="day.day">{{ day.day }}</time></strong>
        <span>{{ day.received }} accepted · {{ day.replayed }} duplicate · {{ day.rejected }} rejected · {{ day.conflicts }} conflict</span>
      </li>
    </ul>
    <p>To retry a delivery, the sending system signs a fresh timestamp with the same event ID and unchanged payload. For a corrected payload, use a new event ID.</p>
    <button class="secondary" type="button" @click="history = undefined">Close delivery history</button>
  </section>
</template>

<style scoped>
.revoke-dialog { margin: auto; max-width: min(28rem, 90vw); }
.revoke-dialog::backdrop { background: color-mix(in srgb, var(--staff-ink) 55%, transparent); }
</style>
