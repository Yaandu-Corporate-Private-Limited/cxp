<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import type Pusher from 'pusher-js'
import { api, useSession } from '../session'
import { caseError } from '../casework/types'

type Notice = { template: string; id: number; message: string; created_at: string; read_at: string | null; ticket_reference: string | null }
const session = useSession()
const notices = ref<Notice[]>([])
const error = ref('')
const loaded = ref(false)
const reading = ref<number>()
let client: Pusher | undefined
let poll: number | undefined
let active = true

async function load() {
  try {
    notices.value = (await api.get<{ data: Notice[] }>('/api/v1/workflow-notices')).data.data
    loaded.value = true
    error.value = ''
  } catch (failure) {
    error.value = caseError(failure, 'Workflow notices could not be loaded.')
  }
}

async function markRead(id: number) {
  reading.value = id
  try {
    await api.put('/api/v1/workflow-notices/' + id)
    await load()
  } catch (failure) {
    error.value = caseError(failure, 'The notice could not be marked as read.')
  } finally {
    reading.value = undefined
  }
}

async function subscribe() {
  const staff = session.staff
  if (!staff?.realtime) return
  const { default: Realtime } = await import('pusher-js')
  if (!active) return
  const secure = window.location.protocol === 'https:'
  client = new Realtime(staff.realtime.key, {
    cluster: 'mt1',
    wsHost: window.location.hostname,
    wsPort: staff.realtime.port,
    wssPort: staff.realtime.port,
    forceTLS: secure,
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
    channelAuthorization: {
      customHandler: (params, callback) => {
        api.post('/broadcasting/auth', params)
          .then(response => callback(null, response.data))
          .catch(() => callback(new Error('Notice subscription could not be authorised.'), null))
      },
    },
  })
  client.subscribe('private-staff.notices.' + staff.id).bind('notices.changed', load)
}

onMounted(() => {
  void load()
  poll = window.setInterval(load, 25_000)
  void subscribe().catch(() => { client?.disconnect() })
})
onUnmounted(() => {
  active = false
  window.clearInterval(poll)
  client?.disconnect()
})
</script>

<template>
  <h1>Workflow notices</h1>
  <section class="panel structure-editor" aria-label="Recent workflow notices">
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-if="!loaded && !error" role="status">Loading notices…</p>
    <p v-if="loaded && !notices.length">No workflow notices.</p>
    <ul v-if="notices.length" class="record-list">
      <li v-for="notice in notices" :key="notice.id">
        <span>{{ notice.message }}</span>
        <time :datetime="notice.created_at">{{ new Date(notice.created_at).toLocaleString() }}</time>
        <RouterLink v-if="notice.ticket_reference" :to="{ path: '/casework', query: { ticket: notice.ticket_reference } }">Open ticket</RouterLink>
        <RouterLink v-else-if="notice.template === 'recognition_approved'" to="/recognition">Open recognition</RouterLink>
        <RouterLink v-else-if="notice.template === 'scheduled_report' && session.staff?.features.scheduled_reports" to="/scheduled-reports">Open scheduled reports</RouterLink>
        <span v-if="notice.read_at">Read</span>
        <button v-else class="secondary" :disabled="reading !== undefined" @click="markRead(notice.id)">Mark as read</button>
      </li>
    </ul>
  </section>
</template>
