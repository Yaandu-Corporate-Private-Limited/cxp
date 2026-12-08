<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'

type Channel = { id: number; public_key: string; name: string; kind: 'qr' | 'widget'; branch_id: number; department_id: number | null; active: boolean; retention_days: number; website_origin: string | null; last_received_at?: string | null }
type Branch = { id: number; name: string }
type Department = { id: number; branch_id: number; name: string }
const data = ref<{ channels: Channel[]; branches: Branch[]; departments: Department[] }>()
const name = ref('')
const branch = ref<number | null>(null)
const department = ref<number | null>(null)
const kind = ref<'qr' | 'widget'>('qr')
const website = ref('')
const retention = ref(180)
const editing = ref<Channel | null>(null)
const qr = ref('')
const busy = ref(false)
const error = ref('')
const notice = ref('')
const branches = computed(() => data.value?.branches ?? [])
const departments = computed(() => (data.value?.departments ?? []).filter(item => item.branch_id === branch.value))
const link = computed(() => editing.value ? channelLink(editing.value) : '')
const widgetCode = computed(() => editing.value?.kind === 'widget' ? '<iframe title="Share feedback" src="' + link.value + '" width="100%" height="840" loading="lazy"></iframe>' : '')

function channelLink(channel: Channel) {
  return window.location.origin + '/feedback/' + (channel.kind === 'widget' ? 'widget' : 'channel') + '/' + channel.public_key
}

async function load() {
  data.value = (await api.get('/api/v1/feedback-channels')).data
}

onMounted(async () => {
  try {
    await load()
  } catch (failure) {
    error.value = errorMessage(failure, 'Feedback channels could not be loaded.')
  }
})

async function select(channel: Channel) {
  editing.value = { ...channel, active: Boolean(channel.active) }
  qr.value = ''
  if (channel.kind === 'qr') {
    try {
      const { default: QRCode } = await import('qrcode')
      const image = await QRCode.toDataURL(channelLink(channel), { width: 320, margin: 3 })
      if (editing.value?.id === channel.id) qr.value = image
    } catch {
      error.value = 'The QR image could not be generated. The feedback link is available below.'
    }
  }
}

async function save() {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    if (editing.value) {
      await api.put('/api/v1/feedback-channels/' + editing.value.id, { active: !!editing.value.active, retention_days: editing.value.retention_days })
      notice.value = 'Channel updated.'
    } else {
      const result = await api.post<{ channel: Channel }>('/api/v1/feedback-channels', {
        name: name.value, branch_id: branch.value, department_id: department.value,
        kind: kind.value, website_origin: website.value, retention_days: retention.value,
      })
      await select(result.data.channel)
      name.value = ''
      notice.value = 'Channel created.'
    }
    await load()
  } catch (failure) {
    error.value = errorMessage(failure, 'The channel could not be saved.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="queue-heading">
    <h1>Feedback channels</h1>
    <a class="secondary workspace-action" href="/feedback" target="_blank" rel="noopener">Open direct feedback form</a>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="!data && !error" role="status">Loading channels…</p>
  <template v-if="data">
    <div class="channel-workspace" :class="{ 'with-directory': data.channels.length }">
      <section v-if="data.channels.length || !branches.length" class="panel workspace-surface">
        <div class="section-heading"><h2>Channels</h2><button v-if="branches.length" class="secondary" @click="editing = null; qr = ''">New channel</button></div>
        <p v-if="!data.channels.length">No QR or widget channels are available.</p>
        <ul class="record-list">
          <li v-for="channel in data.channels" :key="channel.id">
            <button type="button" class="text-button" :aria-pressed="editing?.id === channel.id" @click="select(channel)">{{ channel.name }}</button>
            <span>{{ channel.kind === 'qr' ? 'QR' : 'Widget' }} · {{ channel.active ? 'Active' : 'Disabled' }}</span>
          </li>
        </ul>
      </section>
      <form v-if="editing || branches.length" class="panel task-form workspace-reveal" @submit.prevent="save">
        <h2>{{ editing?.name ?? 'Create channel' }}</h2>
        <template v-if="editing">
          <p v-if="editing.last_received_at">Last feedback {{ new Date(editing.last_received_at).toLocaleString() }}</p>
          <p v-if="editing.website_origin">Allowed website {{ editing.website_origin }}</p>
          <a :href="link" target="_blank" rel="noopener">Open feedback form</a>
          <template v-if="qr">
            <img :src="qr" width="200" height="200" alt="QR code for this feedback form">
            <a :href="qr" download="feedback-qr.png">Download QR code</a>
          </template>
          <label v-if="widgetCode">Website embed code <textarea :value="widgetCode" rows="4" readonly></textarea></label>
          <label class="check-label"><input v-model="editing.active" type="checkbox"> Channel active</label>
        </template>
        <div v-else class="task-fields">
          <label>Channel name <input v-model="name" required maxlength="100"></label>
          <label>Source <select v-model="kind"><option value="qr">QR code</option><option value="widget">Website widget</option></select></label>
          <label>Branch
            <select v-model="branch" required @change="department = null"><option :value="null" disabled>Select a branch</option><option v-for="item in branches" :key="item.id" :value="item.id">{{ item.name }}</option></select>
          </label>
          <label>Department
            <select v-model="department"><option :value="null">Branch-wide</option><option v-for="item in departments" :key="item.id" :value="item.id">{{ item.name }}</option></select>
          </label>
          <label v-if="kind === 'widget'">Allowed website origin <input v-model="website" type="url" placeholder="https://example.com" required></label>
        </div>
        <label>Retention days <input v-if="editing" v-model.number="editing.retention_days" type="number" min="1" max="365" required><input v-else v-model.number="retention" type="number" min="1" max="365" required></label>
        <button class="primary" :disabled="busy">{{ editing ? 'Save channel' : 'Create channel' }}</button>
      </form>
    </div>
  </template>
</template>

<style scoped>
.channel-workspace { display: grid; gap: .875rem; align-items: start; }
@media (min-width: 1040px) {
  .channel-workspace.with-directory { grid-template-columns: minmax(14rem, 1fr) minmax(0, 1.65fr); }
}
</style>
