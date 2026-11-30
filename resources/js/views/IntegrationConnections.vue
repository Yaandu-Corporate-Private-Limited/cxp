<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../session'
import { caseError } from '../casework/types'

type Connection = { reference: string; name: string; branch: string; active: number; branch_active: boolean; last_received_at: string | null }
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
</script>

<template>
  <h1>Integration connections</h1>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <section v-if="issued" class="panel structure-editor" aria-label="New signing secret">
    <h2>New signing secret</h2>
    <p>Save this secret securely. It is shown once.</p>
    <label>Signing secret <input :value="issued.secret" type="text" readonly autocomplete="off" spellcheck="false"></label>
    <button type="button" class="secondary" @click="issued = undefined">Hide signing secret</button>
  </section>
  <form class="panel structure-editor" @submit.prevent="create">
    <h2>Add a feedback connection</h2>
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
          <p>{{ row.branch }} · {{ !row.active ? 'Revoked' : row.branch_active ? 'Active' : 'Branch inactive' }}</p>
          <p>Webhook path <code>/api/v1/integrations/feedback/{{ row.reference }}/events</code></p>
          <p v-if="row.last_received_at">Last accepted event <time :datetime="row.last_received_at">{{ new Date(row.last_received_at).toLocaleString() }}</time></p>
        </div>
        <div v-if="row.active" class="button-row">
          <button class="secondary" :disabled="busy" @click="pending = { reference: row.reference, action: 'rotate' }">Rotate secret</button>
          <button class="secondary" :disabled="busy" @click="pending = { reference: row.reference, action: 'revoke' }">Revoke connection</button>
        </div>
        <div v-if="pending?.reference === row.reference" class="structure-editor">
          <p>{{ pending.action === 'rotate' ? 'The previous secret stops working immediately.' : 'Revocation permanently stops this connection.' }}</p>
          <div class="button-row">
            <button class="primary" :disabled="busy" @click="update">{{ pending.action === 'rotate' ? 'Confirm rotation' : 'Confirm revocation' }}</button>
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
</template>
