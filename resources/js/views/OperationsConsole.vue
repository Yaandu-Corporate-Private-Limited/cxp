<script setup lang="ts">
import OperationReviews, { type Policies } from '../components/OperationReviews.vue'
import OrganisationTabs from '../components/OrganisationTabs.vue'
import { useStaffDate } from '../staff-display'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'

const route = useRoute()
const focus = computed(() => {
  const section = route.query.section
  return section === 'ai' || section === 'audit' || section === 'retention' ? section : undefined
})
const titles = { ai: 'AI configuration', audit: 'Audit log', retention: 'Retention and consent' }
const formatStaffDate = useStaffDate()

type Status = {
  policies: Policies
  database: boolean
  queue: boolean
  worker: 'not_configured' | 'unavailable' | 'inactive' | 'paused' | 'running'
  edition: string
  release: string | null
  classification: { enabled: boolean; service_enabled: boolean; confidence_threshold: number }
}
type AuditRow = { id: number; actor_id: number; action: string; resource_id: string; occurred_at: string }
type AuditPage = { can_export: boolean; data: AuditRow[]; next_before: number | null }
type Retention = {
  policies: Policies
  preview: { cutoff: string; eligible: number; deferred_evidence: number; case_links_detached: number }
  runs: { id: number; cutoff: string; deleted: number; deferred: number; completed_at: string | null }[]
}

const status = ref<Status>()
const retention = ref<Retention>()
const audit = ref<AuditPage>()
const action = ref('')
const history = ref<number[]>([])
const activeAction = ref('')
const errors = ref<Record<string, string>>({})
const busy = ref<Record<string, boolean>>({})
const workerLabels = {
  not_configured: 'Not configured', unavailable: 'Unavailable', inactive: 'Inactive', paused: 'Paused', running: 'Running',
}

const auditLabels: Record<string, string> = {
  'feedback.contact.viewed': 'Feedback contact accessed',
  'report.exported': 'Report exported',
}

function auditLabel(code: string) {
  return auditLabels[code] ?? code.replace(/[._-]+/g, ' ').replace(/^./, character => character.toUpperCase())
}

async function load<T>(key: string, target: { value: T | undefined }, params?: object) {
  if (busy.value[key]) return
  busy.value[key] = true
  errors.value[key] = ''
  try {
    target.value = (await api.get<T>('/api/v1/operations/' + key, { params })).data
  } catch (failure) {
    if (key === 'status') target.value = undefined
    errors.value[key] = errorMessage(failure, 'Could not load this section.')
  } finally {
    busy.value[key] = false
  }
}

async function loadAudit(cursors: number[] = [], filter = activeAction.value) {
  if (busy.value.audit) return
  await load('audit', audit, { action: filter || undefined, before: cursors.at(-1) })
  if (!errors.value.audit) {
    history.value = cursors
    activeAction.value = filter
  }
}

async function exportAudit() {
  busy.value.export = true
  errors.value.audit = ''
  try {
    const { data } = await api.post('/api/v1/operations/audit/export', { action: activeAction.value || undefined }, { responseType: 'blob' })
    const link = document.createElement('a')
    link.href = URL.createObjectURL(data)
    link.download = 'audit.csv'
    link.click()
    setTimeout(() => URL.revokeObjectURL(link.href), 1000)
  } catch { errors.value.audit = 'Export failed. Check access and filter the log to 5,000 events or fewer.' }
  finally { busy.value.export = false }
}

function filterAudit() {
  return loadAudit([], action.value)
}

function refresh() {
  if (focus.value === 'ai') return load('status', status)
  if (focus.value === 'retention') return load('retention', retention)
  if (focus.value === 'audit') return loadAudit()
  return Promise.all([load('status', status), load('retention', retention), loadAudit()])
}

onMounted(refresh)
watch(focus, refresh)
</script>

<template>
  <header class="queue-heading">
    <div><h1>{{ focus ? titles[focus] : 'Operations' }}</h1><p v-if="!focus" class="staff-page-description">System health, retention and audit history.</p></div>
    <div class="button-row">
      <RouterLink v-if="!focus" class="secondary workspace-action" to="/notification-templates">Notification templates</RouterLink>
      <button type="button" class="secondary" :disabled="Object.values(busy).some(Boolean)" @click="refresh">Refresh operations</button>
    </div>
  </header>
  <OrganisationTabs />
  <div class="workspace-columns operations-layout" :class="{ 'single-operation': focus === 'audit' }">
  <template v-if="focus === 'ai'">
    <p v-if="errors.status" role="alert">{{ errors.status }}</p>
    <p v-else-if="!status" role="status">Loading classification settings…</p>
    <template v-else>
      <section class="ui-card">
        <h2>Classification engine</h2>
        <ul class="record-list">
          <li><strong>Classification mode</strong><span class="queue-status">{{ !status.classification.enabled ? 'Disabled' : status.classification.service_enabled ? 'Classifier service' : 'Local rules' }}</span></li>
          <li><strong>Feedback classification</strong><span>{{ status.classification.enabled ? 'Enabled' : 'Disabled' }}</span></li>
          <li><strong>Classifier service</strong><span>{{ status.classification.service_enabled ? 'Configured' : 'Disabled' }}</span></li>
        </ul>
        <p class="staff-record-meta">The deployment operator manages these settings.</p>
      </section>
      <aside class="ui-card">
        <h2>Safeguards</h2>
        <p>Review threshold <strong>{{ Number((status.classification.confidence_threshold * 100).toFixed(2)) }}%</strong></p>
        <OperationReviews v-if="status.policies?.available" :policies="status.policies" :threshold="status.classification.confidence_threshold" @refresh="refresh" />
        <p>Flags and fallback results always require review. Changes never publish a response.</p>
        <RouterLink to="/feedback-analysis">Open classification review →</RouterLink>
      </aside>
    </template>
  </template>
  <aside v-if="focus === 'retention'" class="ui-card">
    <h2>Consent and deletion</h2>
    <p>The public form collects consent before submission. QR and website channels accept retention periods of 1 to 365 days.</p>
    <p>Expired feedback linked to retained evidence is deferred. This preview does not delete records.</p>
    <p class="staff-record-meta">Deletion runs are managed by the deployment operator.</p>
  </aside>

  <section v-if="!focus" class="panel workspace-surface" aria-labelledby="operations-health">
    <h2 id="operations-health">System health</h2>
    <p v-if="errors.status" class="error" role="alert">{{ errors.status }}</p>
    <p v-if="busy.status" role="status">Checking system health…</p>
    <dl v-if="status" class="operations-metrics">
      <div><dt>Database</dt><dd :class="status.database ? 'ready' : 'unavailable'">{{ status.database ? 'Ready' : 'Unavailable' }}</dd></div>
      <div><dt>Queue connectivity</dt><dd :class="status.queue ? 'ready' : 'unavailable'">{{ status.queue ? 'Ready' : 'Unavailable' }}</dd></div>
      <div><dt>Horizon worker</dt><dd :class="{ ready: status.worker === 'running', unavailable: ['inactive', 'unavailable'].includes(status.worker) }">{{ workerLabels[status.worker] ?? 'Unknown' }}</dd></div>
      <div><dt>Product edition</dt><dd>{{ status.edition }}</dd></div>
      <div><dt>Release</dt><dd>{{ status.release || 'Unspecified' }}</dd></div>
      <div><dt>Feedback classification</dt><dd>{{ status.classification.enabled ? 'Enabled' : 'Disabled' }}</dd></div>
      <div><dt>Classifier service</dt><dd>{{ status.classification.service_enabled ? 'Enabled' : 'Disabled' }}</dd></div>
      <div><dt>Review confidence threshold</dt><dd>{{ Number((status.classification.confidence_threshold * 100).toFixed(2)) }}%</dd></div>
    </dl>
  </section>

  <section v-if="!focus || focus === 'retention'" class="panel workspace-surface" aria-labelledby="operations-retention">
    <h2 id="operations-retention">Feedback retention</h2>
    <p v-if="errors.retention" class="error" role="alert">{{ errors.retention }}</p>
    <p v-if="busy.retention" role="status">Checking retention…</p>
    <template v-if="retention">
      <p><span class="queue-status">Preview</span> as of {{ formatStaffDate(retention.preview.cutoff) }}</p>
      <dl class="operations-metrics">
        <div><dt>Eligible for purge</dt><dd>{{ retention.preview.eligible }}</dd></div>
        <div><dt>Deferred with evidence</dt><dd>{{ retention.preview.deferred_evidence }}</dd></div>
        <div><dt>Case links that would detach</dt><dd>{{ retention.preview.case_links_detached }}</dd></div>
      </dl>
      <OperationReviews v-if="focus === 'retention' && retention.policies?.available" :policies="retention.policies" @refresh="refresh" />
      <h3>Recent purge runs</h3>
      <p v-if="retention.runs.length === 0">No purge runs recorded.</p>
      <ul v-else class="operations-history">
        <li v-for="run in retention.runs" :key="run.id">
          <strong>{{ formatStaffDate(run.cutoff) }} cutoff</strong>
          <span>{{ run.deleted }} deleted · {{ run.deferred }} deferred · {{ run.completed_at ? 'Completed' : 'Completion unrecorded' }}</span>
        </li>
      </ul>
    </template>
  </section>

  <section v-if="!focus || focus === 'audit'" class="panel workspace-surface" aria-labelledby="operations-audit">
    <div class="section-heading"><h2 id="operations-audit">Audit history</h2><span v-if="audit" class="staff-record-meta">{{ audit.data.length }} events on this page</span></div>
    <form class="operations-filter" @submit.prevent="filterAudit">
      <label>Audit action
        <select v-model="action">
          <option value="">All actions</option>
          <option value="feedback.contact.viewed">Feedback contact access</option>
          <option value="report.exported">Report exports</option>
          <option value="organisation.settings.updated">Organisation settings</option>
          <option value="branch.template.applied">Branch templates</option>
        </select>
      </label>
      <button type="submit" class="secondary" :disabled="busy.audit">Apply audit filter</button>
      <button v-if="audit?.can_export" class="primary" type="button" :disabled="busy.export || busy.audit || action !== activeAction" @click="exportAudit">Export CSV</button>
    </form>
    <p v-if="errors.audit" class="error" role="alert">{{ errors.audit }}</p>
    <p v-if="busy.audit" role="status">Loading audit history…</p>
    <template v-if="audit">
      <p v-if="audit.data.length === 0">No audit events match this view.</p>
      <div v-else class="audit-table" tabindex="0" role="region" aria-label="Audit history records">
        <table>
          <thead><tr><th scope="col">Action</th><th scope="col">Date and time</th><th scope="col">Actor</th><th scope="col">Resource</th></tr></thead>
          <tbody>
            <tr v-for="event in audit.data" :key="event.id">
              <td><strong>{{ auditLabel(event.action) }}</strong><br><code class="staff-record-meta">{{ event.action }}</code></td>
              <td><time :datetime="event.occurred_at">{{ formatStaffDate(event.occurred_at) }}</time></td>
              <td>{{ event.actor_id == null ? 'System' : 'Staff #' + event.actor_id }}</td>
              <td>
                <RouterLink v-if="event.action === 'organisation.settings.updated' && String(event.resource_id) === '1'" to="/settings">Organisation settings</RouterLink>
                <RouterLink v-else-if="['branch.created', 'branch.updated', 'branch.template.applied'].includes(event.action) && /^[1-9][0-9]*$/.test(event.resource_id)" :to="{ path: '/organisation', query: { branch: event.resource_id } }">Branch #{{ event.resource_id }}</RouterLink>
                <span v-else>{{ event.resource_id == null ? '—' : 'Resource #' + event.resource_id }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="history.length || audit.next_before !== null" class="button-row">
        <button v-if="history.length" class="secondary" :disabled="busy.audit" @click="loadAudit(history.slice(0, -1))">Newer events</button>
        <span>Page {{ history.length + 1 }}</span>
        <button v-if="audit.next_before !== null" type="button" class="secondary" :disabled="busy.audit" @click="loadAudit([...history, audit.next_before])">
          Older events
        </button>
      </div>
    </template>
  </section>
  </div>
</template>

<style scoped>
[aria-labelledby="operations-audit"] { grid-column: 1 / -1; }
.operations-metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: .5rem; margin-top: .75rem; }
.operations-metrics > div { padding: .625rem; background: var(--surface-raised); border: 1px solid var(--border); border-radius: .5rem; overflow-wrap: anywhere; }
.operations-metrics dt { font-size: .875rem; }
.operations-metrics dd { font-weight: 650; margin: .25rem 0 0; }
@media (min-width: 75rem) {
  .operations-layout { grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); }
}
[aria-labelledby="operations-retention"] .operations-metrics {
  grid-template-columns: minmax(0, 1fr);
}
[aria-labelledby="operations-retention"] .operations-metrics > div {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: .5rem;
  background: transparent;
}
.operations-filter { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; }
.operations-history { list-style: none; padding: 0; }
.operations-history li { border-bottom: 1px solid var(--line, var(--staff-border)); padding: .75rem 0; overflow-wrap: anywhere; }
.operations-history span { display: block; margin-top: .25rem; }
.audit-table { overflow-x: auto; max-width: 100%; }
.audit-table table { width: 100%; text-align: start; }
.audit-table :is(th, td) { padding: .65rem; border-bottom: 1px solid var(--line); text-align: start; }

.operations-metrics .ready { color: var(--staff-success); }
.operations-metrics .unavailable { color: var(--staff-danger); }
.operations-metrics :is(.ready, .unavailable)::before { content: '●'; margin-inline-end: .4rem; font-size: .7em; }
.audit-table table { border-collapse: collapse; min-width: 36rem; }
.audit-table th { background: var(--staff-canvas); }
.audit-table td { vertical-align: top; overflow-wrap: anywhere; }
.operations-layout.single-operation { grid-template-columns: minmax(0, 1fr); }
.operations-layout > :is(section, aside) { min-width: 0; }
.operations-layout .record-list li { display: flex; justify-content: space-between; gap: .5rem; flex-wrap: wrap; }
.operations-filter { margin-block: .875rem; }
.audit-table { max-height: 62vh; margin-block: .75rem; }
.audit-table th { position: sticky; top: 0; }
.audit-table td { font-size: .875rem; }
</style>
