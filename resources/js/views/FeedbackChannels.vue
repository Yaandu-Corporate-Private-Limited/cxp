<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { api, errorMessage } from '../session'
import { useStaffDate } from '../staff-display'
import Icon from '../components/Icon.vue'
import Card from '../components/staff-ui/Card.vue'
import CardHeader from '../components/staff-ui/CardHeader.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import ListRow from '../components/staff-ui/ListRow.vue'
import FormField from '../components/staff-ui/FormField.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
const formatDate = useStaffDate()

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

const channelName = ref<HTMLInputElement>()
async function newChannel() {
  editing.value = null
  qr.value = ''
  name.value = website.value = error.value = notice.value = ''
  branch.value = department.value = null
  kind.value = 'qr'
  retention.value = 180
  await nextTick()
  channelName.value?.focus()
}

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

async function qrImage(channel: Channel) {
  const { default: QRCode } = await import('qrcode')
  return QRCode.toDataURL(channelLink(channel), { width: 320, margin: 3 })
}

async function downloadQr(channel: Channel) {
  try {
    const anchor = document.createElement('a')
    anchor.href = await qrImage(channel)
    anchor.download = 'feedback-qr.png'
    anchor.click()
  } catch {
    error.value = 'The QR image could not be generated.'
  }
}

async function copyLink(channel: Channel) {
  try {
    await navigator.clipboard.writeText(channelLink(channel))
    notice.value = 'Feedback link copied.'
  } catch {
    await select(channel)
    error.value = 'The link could not be copied. Copy it from the feedback form link below.'
  }
}

async function select(channel: Channel) {
  editing.value = { ...channel, active: Boolean(channel.active) }
  qr.value = ''
  if (channel.kind === 'qr') {
    try {
      const image = await qrImage(channel)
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
    <div>
      <h1>Feedback channels</h1>
      <p class="feedback-caption">Manage QR codes and website widgets for collecting feedback.</p>
    </div>
    <div class="button-row">
      <a class="secondary workspace-action" href="/feedback" target="_blank" rel="noopener">Open direct feedback form</a>
      <button v-if="branches.length" type="button" class="primary" :disabled="busy" @click="newChannel">New channel</button>
    </div>
  </header>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <div v-if="!data && !error" role="status"><span class="sr-only">Loading channels…</span><span class="staff-skeleton" aria-hidden="true"></span></div>
  <template v-if="data">
    <div class="channel-workspace">
      <Card aria-label="Channels">
        <CardHeader title="Channels">
          <template #actions>{{ data.channels.filter(channel => channel.active).length }} active</template>
        </CardHeader>
        <EmptyState v-if="!data.channels.length" title="No QR or widget channels are available." icon="qr" />
        <ul v-else class="staff-channel-list">
          <ListRow v-for="channel in data.channels" :key="channel.id" :selected="editing?.id === channel.id">
            <template #leading><span class="ui-icon-tile"><Icon :name="channel.kind === 'qr' ? 'qr' : 'inbox'" /></span></template>
            <button type="button" class="text-button" :disabled="busy" :aria-pressed="editing?.id === channel.id" @click="select(channel)">{{ channel.name }}</button>
            <small class="staff-record-meta">{{ channel.kind === 'qr' ? 'QR' : 'Widget' }} · {{ channel.retention_days }} days</small>
            <div class="ui-actions">
              <button v-if="channel.kind === 'qr'" type="button" class="secondary" :aria-label="'Download QR for ' + channel.name" @click="downloadQr(channel)">Download QR</button>
              <button type="button" class="secondary" :aria-label="'Copy link for ' + channel.name" @click="copyLink(channel)">Copy link</button>
            </div>
            <template #trailing><StatusBadge :label="channel.active ? 'Active' : 'Disabled'" :tone="channel.active ? 'success' : 'neutral'" /></template>
          </ListRow>
        </ul>
      </Card>
      <form v-if="editing || branches.length" class="panel task-form workspace-reveal" @submit.prevent="save">
        <h2>{{ editing?.name ?? 'Create channel' }}</h2>
        <template v-if="editing">
          <p v-if="editing.last_received_at && formatDate(editing.last_received_at)">Last feedback <time :datetime="editing.last_received_at">{{ formatDate(editing.last_received_at) }}</time></p>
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
          <label>Channel name <input ref="channelName" v-model="name" required maxlength="100"></label>
          <label>Source <select v-model="kind"><option value="qr">QR code</option><option value="widget">Website widget</option></select></label>
          <label>Branch
            <select v-model="branch" required @change="department = null"><option :value="null" disabled>Select a branch</option><option v-for="item in branches" :key="item.id" :value="item.id">{{ item.name }}</option></select>
          </label>
          <label>Department
            <select v-model="department"><option :value="null">Branch-wide</option><option v-for="item in departments" :key="item.id" :value="item.id">{{ item.name }}</option></select>
          </label>
          <label v-if="kind === 'widget'">Allowed website origin <input v-model="website" type="url" placeholder="https://example.com" required></label>
        </div>
        <FormField label="Retention days" hint="Feedback from this channel is removed after this period. Confirm the period with your privacy owner.">
          <template #default="{ control }">
            <input v-if="editing" v-model.number="editing.retention_days" v-bind="control" type="number" min="1" max="365" required>
            <input v-else v-model.number="retention" v-bind="control" type="number" min="1" max="365" required>
          </template>
        </FormField>
        <div class="ui-actions">
          <button type="button" class="secondary" :disabled="busy" @click="newChannel">Cancel</button>
          <button class="primary" :disabled="busy">{{ editing ? 'Save channel' : 'Create channel' }}</button>
        </div>
      </form>
    </div>
  </template>
</template>

<style scoped>
.channel-workspace { display: grid; gap: .875rem; align-items: start; }
.channel-workspace > * { min-width: 0; }
.channel-workspace form > .ui-actions { justify-content: flex-end; }
@media (min-width: 768px) and (max-width: 1023px) {
  .channel-workspace .task-fields { grid-template-columns: minmax(0, 1fr); }
}
@media (min-width: 768px) {
  .channel-workspace { grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); }
}
</style>
