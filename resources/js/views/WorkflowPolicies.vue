<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import WorkflowDesigner from '../workflows/WorkflowDesigner.vue'
import { api } from '../session'
import { caseError, label, priorities } from '../casework/types'

type Permission = 'work' | 'manage' | 'verify'
type Edge = { permission: Permission; reason_required: boolean }
type Definition = { transitions: Record<string, Edge>; sla_minutes: Record<string, number>; reminder_minutes: number; escalation_minutes: number }
type Policy = { id: number; version: number; name: string; department_id: number | null; priority: string | null; definition: Definition }
type Draft = Definition & Pick<Policy, 'name' | 'department_id' | 'priority'>
type Catalogue = { policies: Policy[]; edges: Record<string, Permission>; milestones: Record<string, number> }
const catalogue = ref<Catalogue>()
const directory = ref<{ branches: { id: number; name: string }[]; departments: { id: number; branch_id: number; name: string; active: boolean }[] }>()
const draft = ref<Draft>()
const deadlines = ref(useRoute().query.setup === 'deadlines')
const policyId = ref<number>()
const policy = computed(() => {
  const policies = catalogue.value?.policies ?? []
  return policies.find(item => item.id === policyId.value)
    ?? policies.find(item => item.department_id === null && item.priority === null)
    ?? policies[0]
})

function duration(minutes: number) {
  return minutes >= 60 && minutes % 60 === 0 ? (minutes / 60) + ' h' : minutes + ' min'
}
const preview = ref<Policy>()
const error = ref('')
const notice = ref('')
const busy = ref(false)
const activeDepartments = computed(() => directory.value?.departments.filter(department => department.active) ?? [])

function departmentName(id: number | null) {
  if (id === null) return 'All departments'
  const department = directory.value?.departments.find(item => item.id === id)
  if (!department) return 'Department ' + id
  const branch = directory.value?.branches.find(item => item.id === department.branch_id)
  return branch ? branch.name + ' · ' + department.name : department.name
}

const draftHeading = ref<HTMLElement>()
const validated = ref(false)
watch(draft, () => { validated.value = false }, { deep: true })

async function copy(policy: Policy) {
  preview.value = undefined
  draft.value = {
    ...JSON.parse(JSON.stringify(policy.definition)),
    name: policy.name, department_id: policy.department_id, priority: policy.priority,
  }
  error.value = ''
  notice.value = ''
  await nextTick()
  draftHeading.value?.focus()
}

async function load() {
  catalogue.value = (await api.get<Catalogue>('/api/v1/workflow-policies')).data
}

onMounted(async () => {
  try {
    const [, structure] = await Promise.all([load(), api.get('/api/v1/organisation/structure', { params: { options: 'departments' } })])
    directory.value = structure.data
  } catch (failure) {
    error.value = caseError(failure, 'Workflow policies could not be loaded.')
  }
})

async function publish() {
  if (!draft.value) return
  error.value = ''
  notice.value = ''
  busy.value = true
  try {
    await api.post('/api/v1/workflow-policies', draft.value)
    draft.value = undefined
    await load()
    notice.value = 'Workflow version published.'
  } catch (failure) {
    error.value = caseError(failure, 'The workflow could not be published.')
  } finally {
    busy.value = false
  }
}

async function validateDraft() {
  if (!draft.value) return
  error.value = ''
  notice.value = ''
  busy.value = true
  try {
    validated.value = false
    const submitted = JSON.stringify(draft.value)
    await api.post('/api/v1/workflow-policies/validate', draft.value)
    validated.value = submitted === JSON.stringify(draft.value)
  } catch (failure) {
    error.value = caseError(failure, 'The workflow could not be validated.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="queue-heading">
    <div><h1>{{ deadlines ? 'Deadlines (SLA)' : 'Workflow policies' }}</h1><p class="staff-page-description">See how deadlines escalate and which policy each ticket follows.</p></div>
  </header>
  <nav class="configuration-tabs" aria-label="Policy views">
    <button :aria-pressed="!deadlines" @click="deadlines = false">Workflow policies</button>
    <button :aria-pressed="deadlines" @click="deadlines = true">Deadlines (SLA)</button>
  </nav>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>
  <p v-if="!catalogue && !error" role="status">Loading workflow policies…</p>
  <template v-if="catalogue">
    <section v-if="deadlines && !draft" class="ui-card deadline-catalogue">
      <h2>Service-level deadlines</h2>
      <p v-if="!policy">No policies published.</p>
      <template v-else>
        <div class="policy-options" role="group" aria-label="Published deadline policies">
          <button v-for="item in catalogue.policies" :key="item.id" class="secondary" type="button"
            :aria-pressed="item.id === policy.id" @click="policyId = item.id">
            {{ item.name }} · v{{ item.version }}
          </button>
        </div>
        <header class="section-heading">
          <div>
            <strong>{{ policy.name }} · Version {{ policy.version }}</strong>
            <p>{{ departmentName(policy.department_id) }} · {{ policy.priority ? label(policy.priority) : 'All priorities' }}</p>
          </div>
          <button class="secondary" :disabled="busy" @click="copy(policy)">Copy as draft</button>
        </header>
        <div class="target-scroll" role="region" aria-label="Published SLA targets" tabindex="0">
          <table class="sla-table">
            <thead><tr><th scope="col">Milestone</th><th scope="col">Working time</th><th scope="col">Reminder before due</th><th scope="col">Escalation interval</th></tr></thead>
            <tbody><tr v-for="(minutes, milestone) in policy.definition.sla_minutes" :key="milestone">
              <th scope="row">{{ label(milestone) }}</th><td>{{ duration(minutes) }}</td>
              <td>{{ duration(policy.definition.reminder_minutes) }}</td><td>{{ duration(policy.definition.escalation_minutes) }}</td>
            </tr></tbody>
          </table>
        </div>
        <div class="target-notes">
          <p><strong>Business calendar</strong>Deadlines use the branch’s working hours and time zone.</p>
          <p><strong>Policy versions</strong>Publishing a draft affects new tickets. Existing tickets keep their assigned version.</p>
        </div>
      </template>
    </section>
    <section v-if="!deadlines" class="panel structure-editor workflow-panel" aria-labelledby="escalation-matrix">
      <h2 id="escalation-matrix">Escalation matrix</h2>
      <dl class="escalation-matrix">
        <div><dt>Reminder</dt><dd>The ticket assignee and case owner are notified before the deadline.</dd></div>
        <div><dt>Level 1</dt><dd>At the deadline, notify staff with Level 1 access, such as the department lead.</dd></div>
        <div><dt>Level 2</dt><dd>One escalation interval later, notify staff with Level 2 access, such as the branch lead.</dd></div>
        <div><dt>Level 3</dt><dd>After another interval, notify staff with Level 3 access, such as quality or experience leads.</dd></div>
        <div><dt>Level 4</dt><dd>After another interval, notify staff with Level 4 access, such as executive oversight.</dd></div>
      </dl>
      <p>For each level, the case owner is the fallback when no eligible recipient is configured. Assign escalation permissions in Roles and permissions. The version pinned to the ticket controls the timing.</p>
    </section>
    <section v-if="!deadlines" class="panel structure-editor workflow-panel" aria-labelledby="published-policies">
      <h2 id="published-policies">Published versions</h2>
      <p>New tickets use the most specific published policy. Existing tickets keep their assigned version.</p>
      <ul class="record-list">
        <li v-for="policy in catalogue.policies" :key="policy.id">
          <strong>{{ policy.name }} · Version {{ policy.version }}</strong>
          <span>{{ departmentName(policy.department_id) }} · {{ policy.priority ? label(policy.priority) : 'All priorities' }}</span>
          <div class="button-row">
            <button class="secondary" :disabled="busy" @click="preview = policy">Preview workflow</button>
            <button class="secondary" :disabled="busy" @click="copy(policy)">Copy as draft</button>
          </div>
        </li>
      </ul>
    </section>
    <section v-if="preview && !deadlines" class="panel structure-editor workflow-panel" aria-label="Published workflow preview">
      <div class="section-heading"><h2>{{ preview.name }} · Version {{ preview.version }}</h2><button class="secondary" @click="preview = undefined">Close preview</button></div>
      <p>Reminder {{ preview.definition.reminder_minutes }} minutes before the deadline. Subsequent escalation levels are spaced {{ preview.definition.escalation_minutes }} business minutes apart.</p>
      <WorkflowDesigner :key="preview.id" :model-value="preview.definition.transitions" :edges="catalogue.edges" readonly />
    </section>
    <form v-if="draft" class="panel structure-editor workflow-panel" @submit.prevent="publish">
      <h2 ref="draftHeading" tabindex="-1">Workflow draft</h2>
      <p role="status">{{ validated ? 'Workflow draft is valid. It has not been published.' : 'Validate the draft to check the workflow before publication.' }}</p>
      <label>Policy name <input v-model="draft.name" maxlength="120" required></label>
      <label>Department
        <select v-model="draft.department_id">
          <option :value="null">All departments</option>
          <option v-for="department in activeDepartments" :key="department.id" :value="department.id">{{ departmentName(department.id) }}</option>
        </select>
      </label>
      <label>Priority
        <select v-model="draft.priority">
          <option :value="null">All priorities</option>
          <option v-for="priority in priorities" :key="priority" :value="priority">{{ label(priority) }}</option>
        </select>
      </label>
      <fieldset class="structure-editor">
        <legend>Ticket transitions</legend>
        <WorkflowDesigner v-model="draft.transitions" :edges="catalogue.edges" :disabled="busy" />
      </fieldset>
      <fieldset class="structure-editor">
        <legend>Service-level deadlines in working minutes</legend>
        <label v-for="(_, milestone) in catalogue.milestones" :key="milestone">
          {{ label(milestone) }} <input v-model.number="draft.sla_minutes[milestone]" type="number" min="1" max="10080" required>
        </label>
        <label>Reminder lead time <input v-model.number="draft.reminder_minutes" type="number" min="0" max="10080" required></label>
        <label>Escalation interval <input v-model.number="draft.escalation_minutes" type="number" min="1" max="10080" required></label>
      </fieldset>
      <div class="button-row">
        <button class="primary" :disabled="busy">Publish workflow version</button>
        <button class="secondary" type="button" :disabled="busy" @click="validateDraft">Validate draft</button>
        <button class="secondary" type="button" :disabled="busy" @click="draft = undefined">Discard draft</button>
      </div>
    </form>
  </template>
</template>

<style scoped>
.escalation-matrix { display: grid; gap: .625rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); }
.escalation-matrix > div {
  display: grid;
  align-content: start;
  gap: .4rem;
  padding: .75rem;
  border: 1px solid var(--line);
  border-radius: .625rem;
}
.workflow-panel { max-width: none; }

.escalation-matrix > div { border-block-start: .2rem solid var(--staff-danger); }
.escalation-matrix > div:first-child { border-block-start-color: var(--staff-warning); }
.escalation-matrix dt { color: var(--staff-danger); font-weight: 650; }
.escalation-matrix > div:first-child dt { color: var(--staff-warning-text); }
.escalation-matrix dd { margin: 0; font-size: .875rem; }
@media (min-width: 70rem) {
  .escalation-matrix { grid-template-columns: repeat(5, minmax(0, 1fr)); }
}
.deadline-catalogue { min-width: 0; }
.policy-options { display: flex; flex-wrap: wrap; gap: .4rem; margin-block: 1rem; }
.policy-options .secondary { font-size: .8125rem; white-space: normal; overflow-wrap: anywhere; }
.policy-options [aria-pressed=true] { background: var(--staff-accent-soft); color: var(--staff-accent); border-color: currentColor; }
.target-scroll { overflow-x: auto; }
.target-scroll table th:first-child { width: 32%; }
.target-scroll table { width: 100%; min-width: 33rem; border-collapse: collapse; }
.target-scroll :is(th, td) { padding: .625rem; text-align: start; border-bottom: 1px solid var(--staff-border); }
.target-scroll thead th { font-size: .8125rem; color: var(--staff-muted); background: var(--staff-canvas); }
.target-scroll tbody th { font-weight: 550; position: sticky; inset-inline-start: 0; background: var(--staff-surface); }
.target-notes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .875rem; margin-top: 1rem; }
.target-notes p { padding: .875rem; margin: 0; background: var(--staff-canvas); border-radius: .625rem; }
.target-notes strong { display: block; margin-bottom: .25rem; }
</style>
