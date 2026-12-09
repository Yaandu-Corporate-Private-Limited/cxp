<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../session'
import WorkflowNoticeSummary, { type WorkflowNotice } from './WorkflowNoticeSummary.vue'
import { label } from '../casework/types'

type Work = { reference: string; title: string; priority: string; status: string; department?: string }

const queues = [
  { key: 'tickets', title: 'My tickets', params: { mine: 1, active: 1 }, query: { view: 'tickets', mine: '1', active: '1' }, empty: 'No active tickets assigned to you.' },
  { key: 'cases', title: 'My cases', params: { mine: 1, status: 'open' }, query: { view: 'cases', mine: '1', status: 'open' }, empty: 'No open cases owned by you.' },
] as const
const records = ref<Partial<Record<'tickets' | 'cases', Work[]>>>({})
const unavailable = ref<string[]>([])
const notices = ref<WorkflowNotice[]>()
const alerts = computed(() => (notices.value ?? []).filter(item => !item.read_at)
  .sort((first, second) => (second.sla?.level ?? 0) - (first.sla?.level ?? 0)).slice(0, 4))

function ticketAction(status: string) {
  return ({
    open: 'Open ticket',
    acknowledged: 'Start investigation',
    in_progress: 'Continue investigation',
    action_in_progress: 'Continue corrective action',
    pending_verification: 'Check verification',
  } as Record<string, string>)[status] ?? 'Open ticket'
}

onMounted(async () => {
  await Promise.all([
    ...queues.map(async queue => {
      try {
        const { data } = await api.get<{ data: Work[] }>('/api/v1/' + queue.key, { params: queue.params })
        records.value[queue.key] = data.data.slice(0, 4)
      } catch {
        unavailable.value.push(queue.key)
      }
    }),
    api.get<{ data: WorkflowNotice[] }>('/api/v1/workflow-notices')
      .then(({ data }) => { notices.value = data.data })
      .catch(() => { unavailable.value.push('notices') }),
  ])
})
</script>

<template>
  <section class="panel workday-panel" aria-labelledby="workday-alerts">
    <div class="section-heading">
      <h2 id="workday-alerts">Escalations and updates</h2>
      <RouterLink to="/workflow-notices">All workflow notices</RouterLink>
    </div>
    <p v-if="unavailable.includes('notices')">Notices could not be loaded.</p>
    <p v-else-if="!notices" role="status">Loading notices…</p>
    <p v-else-if="!alerts.length">You’re up to date on recent notices.</p>
    <ul v-else class="record-list">
      <li v-for="item in alerts" :key="item.id" class="notice-row">
        <WorkflowNoticeSummary :notice="item" />
        <RouterLink v-if="item.ticket_reference" :to="{ path: '/casework', query: { ticket: item.ticket_reference, section: item.template.startsWith('sla_') ? 'deadlines' : undefined } }">
          {{ item.template.startsWith('sla_') ? 'Open deadlines' : 'Open ticket' }}
        </RouterLink>
        <RouterLink v-else to="/workflow-notices">Read notice</RouterLink>
      </li>
    </ul>
  </section>
  <div class="workday-queues">
    <section v-for="queue in queues" :key="queue.key" class="panel workday-panel" :aria-labelledby="'daily-' + queue.key">
      <div class="section-heading">
        <h2 :id="'daily-' + queue.key">{{ queue.title }}</h2>
        <RouterLink :to="{ path: '/casework', query: queue.query }">View {{ queue.title.toLowerCase() }}</RouterLink>
      </div>
      <p v-if="unavailable.includes(queue.key)">This queue could not be loaded.</p>
      <p v-else-if="!records[queue.key]" role="status">Loading {{ queue.key }}…</p>
      <p v-else-if="!records[queue.key]?.length">{{ queue.empty }}</p>
      <ul v-else class="record-list">
        <li v-for="item in records[queue.key]" :key="item.reference">
          <RouterLink :to="{ path: '/casework', query: queue.key === 'cases' ? { case: item.reference } : { ticket: item.reference } }">
            <strong>{{ item.title }}</strong>
            <small>{{ queue.key === 'tickets' ? ticketAction(item.status) : 'Check follow-up' }}</small>
          </RouterLink>
          <span>{{ item.department ? item.department + ' · ' : '' }}{{ label(item.priority) }} priority</span>
        </li>
      </ul>
    </section>
  </div>
</template>
