<script setup lang="ts">
import Button from '../components/staff-ui/Button.vue'
import FormField from '../components/staff-ui/FormField.vue'
import ActionDialog from '../components/ActionDialog.vue'
import { computed, nextTick, onMounted, ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'
import { api } from '../session'
import { priorityTone, shortReference } from '../staff-display'
import Avatar from '../components/staff-ui/Avatar.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import Stepper from '../components/staff-ui/Stepper.vue'
import FeedbackContext from './FeedbackContext.vue'
import ActivityList from './ActivityList.vue'
import TicketSlaPanel from './TicketSlaPanel.vue'
import TicketFields from './TicketFields.vue'
import { caseError, label, newTicket, type Activity, type Category, type Department, type Option, type TicketRow } from './types'

type Detail = TicketRow & {
  case_reference: string; category_id: number | null; mandatory: boolean; investigation: string | null; resolution_summary: string | null
  can_view_case: boolean; can_reject_assignment: boolean; can_work: boolean; can_assign: boolean; can_verify: boolean; can_manage_dependencies: boolean; evidence_enabled: boolean
  can_decide_routing: boolean; category: string | null; routing_decision: 'routed' | 'accepted' | 'rejected' | null
  feedback_context: { reference: string; rating: number | null; message: string } | null
  verification_evidence: string[]
  workflow: { name: string; version: number; status_path: string[] }; transitions: { status: string; reason_required: boolean }[]
  dependencies: { reference: string; title: string; status: string }[]; has_blockers: boolean; activity: Activity[]
}
type Attachment = { reference: string; name: string; bytes: number }
const props = defineProps<{ reference: string; departments: Department[]; categories: Category[]; showDeadlines?: boolean; startAssignment?: boolean; backTo: RouteLocationRaw; backLabel: string }>()
const emit = defineEmits<{ close: []; tickets: []; openCase: [reference: string]; openTicket: [reference: string]; updated: []; returned: [] }>()
const detail = ref<Detail>()
const ticketHeading = ref<HTMLHeadingElement>()
const sections = ['Work', 'Deadlines', 'Evidence', 'Activity'] as const
const commentField = ref<HTMLTextAreaElement>()
async function startNote() {
  section.value = 'Activity'
  await nextTick()
  commentField.value?.focus()
  commentField.value?.scrollIntoView({ block: 'center' })
}
const section = ref<(typeof sections)[number]>(props.showDeadlines ? 'Deadlines' : 'Work')
const attachments = ref<Attachment[]>([])
const candidates = ref<{ reference: string; title: string }[]>([])
const investigation = ref('')
const summary = ref('')
const verificationEvidence = ref<string[]>([])
const comment = ref('')
const reasons = ref<Record<string, string>>({})
const slaRevision = ref(0)
const dependency = ref('')
const destination = ref(newTicket())
const assignmentReason = ref('')
const rejectionReason = ref('')
const showRejection = ref(false)
const file = ref<File>()
const fileInput = ref<HTMLInputElement>()
const rule = ref({ strategy: 'workload', default_user_id: null as number | null, backup_user_id: null as number | null })
const staff = ref<Option[]>([])
const showAssignment = ref(false)
const showRule = ref(false)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const path = computed(() => '/api/v1/tickets/' + props.reference)
const allowedDepartments = computed(() => props.departments.filter(department => department.active && department.branch_id === detail.value?.branch_id))
const assignmentAllowed = computed(() => detail.value?.can_assign && assignable.value)
const primaryAction = computed(() => {
  const ticket = detail.value
  if (!ticket) return ''
  if (showAssignment.value) return 'save-assignment'
  if (ticket.routing_decision === 'routed' && ticket.can_decide_routing) return 'accept'
  if (assignmentAllowed.value && (!ticket.assignee || ticket.routing_decision === 'rejected')) return 'assign'
  const preferences: Record<string, string[]> = {
    open: ['acknowledged', 'in_progress'],
    acknowledged: ['in_progress'],
    in_progress: ['action_in_progress', 'pending_verification'],
    action_in_progress: ['pending_verification'],
    pending_verification: ['resolved'],
    resolved: ['in_progress'],
  }
  return preferences[ticket.status]?.find(status =>
    ticket.transitions.some(edge => edge.status === status) && (status !== 'resolved' || !ticket.has_blockers))
    ?? ticket.transitions.find(edge => edge.status !== 'resolved')?.status
    ?? (canEdit.value ? 'save-draft' : '')
})
const nextAction = computed(() => {
  const ticket = detail.value
  if (!ticket) return ''
  if (primaryAction.value === 'accept') return 'Confirm this ticket belongs with your team. Work can begin while routing is open.'
  if (primaryAction.value === 'assign' || primaryAction.value === 'save-assignment') return 'Assign this ticket to the staff member responsible for the next update.'
  if (ticket.has_blockers) return 'Required work is still pending on prerequisite tickets.'
  if (primaryAction.value === 'save-draft') return 'Record your investigation findings.'
  if (primaryAction.value === 'in_progress' && ['pending_verification', 'resolved'].includes(ticket.status)) return 'Return the ticket for further investigation if more work is needed.'
  if (primaryAction.value) return transitionLabel(primaryAction.value) + ' to move this ticket forward.'
  if (ticket.status === 'resolved') return 'The case owner can review the outcome.'
  if (ticket.status === 'pending_verification') return 'Waiting for verification.'
  if (!ticket.assignee) return 'Waiting for assignment.'
  return ticket.assignee + ' is responsible for the next update.'
})
const workflowSteps = computed(() => {
  const ticket = detail.value
  if (!ticket) return []
  const path = [...(ticket.workflow.status_path ?? [])]
  if (!path.includes(ticket.status)) path.push(ticket.status)
  const current = path.indexOf(ticket.status)
  return path.map((status, index) => ({
    id: status,
    label: label(status),
    state: index === current ? 'current' as const : index < current ? 'complete' as const : 'upcoming' as const,
  }))
})

function actionStyle(action: string) {
  return action === primaryAction.value ? 'primary' : 'secondary'
}

async function copyReference() {
  try {
    await navigator.clipboard.writeText(props.reference)
    notice.value = 'Ticket reference copied.'
  } catch {
    error.value = 'The ticket reference could not be copied.'
  }
}

const assignable = computed(() => detail.value && ['open', 'acknowledged', 'in_progress', 'action_in_progress'].includes(detail.value.status))
const canEdit = computed(() => detail.value?.can_work && assignable.value)

async function load(initial = false) {
  const [ticket, evidence] = await Promise.all([api.get<{ data: Detail }>(path.value), api.get<{ data: Attachment[] }>(path.value + '/attachments')])
  detail.value = ticket.data.data
  attachments.value = evidence.data.data
  investigation.value = detail.value.investigation ?? ''
  if (initial) {
    await nextTick()
    ticketHeading.value?.focus()
  }
  if (detail.value.can_manage_dependencies) {
    const result = await api.get('/api/v1/cases/' + detail.value.case_reference)
    candidates.value = result.data.data.tickets.filter((item: { reference: string }) => item.reference !== props.reference)
  }
}

onMounted(async () => {
  try {
    await load(true)
    if (props.startAssignment && detail.value?.can_assign && !detail.value.assignee && assignable.value) openAssignment()
  } catch (failure) {
    error.value = caseError(failure, 'This ticket could not be loaded.')
  } finally {
    loading.value = false
  }
})

async function perform(action: () => Promise<unknown>, message: string) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await action()
    await load()
    emit('updated')
    notice.value = message
  } catch (failure) {
    error.value = caseError(failure, 'The ticket could not be updated.')
  } finally {
    busy.value = false
  }
}

function decideRouting(decision: 'accepted' | 'rejected') {
  return perform(() => api.put(path.value + '/routing-decision', { decision }), 'Routing decision saved.')
}

function transition(status: string) {
  return perform(async () => {
    await api.post(path.value + '/transition', { status, reason: reasons.value[status] || null, resolution_summary: summary.value || null, evidence: status === 'pending_verification' ? verificationEvidence.value : undefined })
    reasons.value = {}
    slaRevision.value++
    summary.value = ''
    verificationEvidence.value = []
  }, 'Ticket status updated.')
}

function transitionLabel(status: string) {
  if (status === 'in_progress') {
    return ['pending_verification', 'resolved'].includes(detail.value?.status ?? '') ? 'Return to investigation' : 'Start investigation'
  }
  return {
    acknowledged: 'Acknowledge ticket',
    action_in_progress: 'Start corrective action',
    pending_verification: 'Submit for verification',
    resolved: 'Verify resolution',
  }[status] ?? label(status)
}

function openAssignment() {
  if (!detail.value) return
  destination.value = { ...newTicket(), department_id: detail.value.department_id, category_id: detail.value.category_id }
  assignmentReason.value = ''
  showAssignment.value = !showAssignment.value
}

const assignmentBlocker = computed(() => {
  if (!assignmentReason.value.trim()) return 'Enter an assignment reason to save.'
  if (destination.value.assignment === 'manual' && !destination.value.assignee_id) return 'Select an eligible staff member.'
  return undefined
})

function assign() {
  if (assignmentBlocker.value || busy.value) return
  return perform(async () => {
    const { department_id, category_id, assignment, assignee_id } = destination.value
    await api.put(path.value + '/assignment', { department_id, category_id, assignment, assignee_id, reason: assignmentReason.value })
    showAssignment.value = false
  }, 'Assignment updated.')
}

async function editRule() {
  if (!detail.value) return
  if (showRule.value) { showRule.value = false; return }
  error.value = ''
  try {
    const { data } = await api.get('/api/v1/ticket-assignment/' + detail.value.department_id)
    staff.value = data.staff
    rule.value = {
      strategy: data.rule?.strategy ?? 'workload',
      default_user_id: data.rule?.default_user_id ?? null,
      backup_user_id: data.rule?.backup_user_id ?? null,
    }
    showRule.value = true
  } catch (failure) {
    error.value = caseError(failure, 'The assignment rule could not be loaded.')
  }
}

async function rejectAssignment() {
  busy.value = true
  error.value = ''
  try {
    await api.post(path.value + '/assignment/reject', { reason: rejectionReason.value })
    emit('returned')
  } catch (failure) {
    error.value = caseError(failure, 'The assignment could not be returned.')
  } finally {
    busy.value = false
  }
}

function addComment() {
  return perform(async () => {
    await api.post(path.value + '/comments', { comment: comment.value })
    comment.value = ''
  }, 'Comment added.')
}

function upload() {
  if (!file.value) return
  const data = new FormData()
  data.append('file', file.value)
  return perform(async () => {
    await api.post(path.value + '/attachments', data)
    file.value = undefined
    if (fileInput.value) fileInput.value.value = ''
  }, 'Scanned evidence attached.')
}

async function download(reference: string) {
  error.value = ''
  try {
    const { data } = await api.get<{ url: string }>(path.value + '/attachments/' + reference + '/link')
    window.location.assign(data.url)
  } catch (failure) {
    error.value = caseError(failure, 'This attachment could not be downloaded.')
  }
}
</script>

<template>
  <section class="panel feedback-detail structure-editor ticket-page" :class="{ 'ticket-working': section === 'Work' }" aria-labelledby="ticket-heading">
    <header class="ticket-header">
      <div class="ticket-links">
        <nav class="staff-ticket-breadcrumb" aria-label="Ticket breadcrumb">
          <RouterLink :to="{ path: '/casework', query: { view: 'tickets' } }" @click="emit('tickets')">Tickets</RouterLink>
          <span aria-hidden="true">/</span>
          <code aria-current="page" :title="reference">{{ shortReference('TKT', reference) }}</code>
          <button v-if="detail" type="button" class="text-button" @click="copyReference">Copy ticket reference</button>
        </nav>
        <div class="ui-actions">
          <button v-if="detail?.can_view_case" type="button" class="text-button" @click="emit('openCase', detail.case_reference)">Open parent case</button>
          <span v-else-if="detail">Parent case {{ shortReference('CASE', detail.case_reference) }}</span>
          <RouterLink :to="backTo" @click="emit('close')">← {{ backLabel }}</RouterLink>
        </div>
      </div>
      <div class="ticket-title">
        <h1 id="ticket-heading" ref="ticketHeading" tabindex="-1">{{ detail?.title ?? 'Departmental ticket' }}</h1>
        <template v-if="detail">
          <StatusBadge :label="label(detail.status)" :tone="detail.status === 'resolved' ? 'success' : 'accent'" />
          <StatusBadge :label="label(detail.priority) + ' priority'" :tone="priorityTone(detail.priority)" />
        </template>
      </div>
      <div v-if="detail" class="staff-ticket-meta">
        <span>{{ detail.department }}<template v-if="detail.category"> · {{ detail.category }}</template></span>
        <span>{{ detail.mandatory ? 'Required for case closure' : 'Optional ticket' }}</span>
        <span class="mobile-ticket-owner">Owner · {{ detail.assignee ?? 'Unassigned' }}</span>
      </div>
    </header>
    <p v-if="loading" role="status">Loading ticket…</p>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <template v-if="detail">
      <section class="ui-card staff-casework-stack" aria-label="Ticket workflow">
        <h3>{{ detail.workflow.name }}</h3>
        <Stepper label="Workflow progress" :steps="workflowSteps" />
      </section>
      <details v-if="detail.feedback_context" class="feedback-translation" open>
        <summary>Read customer feedback</summary>
        <FeedbackContext :feedback="detail.feedback_context" />
      </details>
      <nav class="view-switch case-sections" aria-label="Ticket sections">
        <button v-for="item in sections" :key="item" type="button" :aria-pressed="section === item" @click="section = item">{{ item }}</button>
      </nav>
      <div class="staff-ticket-layout" :class="{ 'staff-ticket-layout--work': section !== 'Deadlines' }">
      <div v-show="section === 'Work'" class="staff-casework-stack staff-ticket-work">
      <section class="case-progress staff-casework-stack" aria-label="Next Step">
        <h3>Next Step</h3>
        <p v-if="detail.routing_decision" class="form-help">
          {{ detail.routing_decision === 'routed' ? 'Automatically routed' : detail.routing_decision === 'accepted' ? 'Routing accepted' : 'Routing rejected' }}
        </p>
        <p>{{ nextAction }}</p>
        <button v-if="detail.can_work" class="mobile-note" :class="primaryAction ? 'secondary' : 'primary'" type="button" @click="startNote">Add note</button>
        <div v-if="assignmentAllowed || (detail.routing_decision && detail.can_decide_routing)" class="button-row" aria-label="Routing and assignment" role="group">
          <button v-if="detail.routing_decision && detail.can_decide_routing && detail.routing_decision !== 'accepted'"
            :class="actionStyle('accept')" :disabled="busy" @click="decideRouting('accepted')">Accept ticket</button>
          <button v-if="detail.routing_decision && detail.can_decide_routing && detail.routing_decision !== 'rejected'"
            class="secondary" :disabled="busy" @click="decideRouting('rejected')">Reject ticket</button>
          <button v-if="assignmentAllowed" :class="actionStyle('assign')" :aria-expanded="showAssignment" @click="openAssignment">
            {{ showAssignment ? 'Cancel assignment' : detail.assignee ? 'Change assignment' : 'Assign ticket' }}
          </button>

        </div>
        <div v-if="canEdit || detail.transitions.length" class="button-row staff-ticket-work-actions" aria-label="Investigation and status actions" role="group">
          <button v-if="canEdit" type="submit" form="ticket-draft" :class="actionStyle('save-draft')" :disabled="busy">Save draft</button>
          <button v-for="edge in detail.transitions" :key="edge.status" type="submit" :form="'ticket-transition-' + edge.status"
            :class="actionStyle(edge.status)" :disabled="busy || (edge.status === 'resolved' && detail.has_blockers)">{{ transitionLabel(edge.status) }}</button>
        </div>
        <ActionDialog v-if="showAssignment" :title="detail.assignee ? 'Reassign ticket' : 'Assign ticket'" :drawer="!detail.assignee" :busy="busy" :error="error" @dismiss="showAssignment = false">
        <div class="assignment-context">
          <strong>{{ detail.title }}</strong>
          <p>{{ shortReference('TKT', reference) }} · {{ detail.department }}</p>
          <p>Current assignee · {{ detail.assignee ?? 'Unassigned' }}</p>
        </div>
        <form id="ticket-assignment" class="structure-editor" @submit.prevent="assign">
          <TicketFields v-model="destination" :departments="allowedDepartments" :categories="categories" transfer :cards="!detail.assignee" />
          <FormField label="Assignment reason" required>
            <template #default="{ control }"><textarea v-bind="control" v-model="assignmentReason" maxlength="1000" rows="2"></textarea></template>
          </FormField>
          <div class="button-row">
            <Button variant="secondary" :disabled="busy" @click="showAssignment = false">Cancel assignment</Button>
            <Button type="submit" :loading="busy" :disabled-reason="assignmentBlocker">Save assignment</Button>
          </div>
        </form>
        </ActionDialog>
      </section>
      <p v-if="detail.has_blockers" class="error">This ticket has unresolved prerequisites.</p>

      <div class="button-row">
        <button v-if="detail.can_reject_assignment" class="secondary" @click="showRejection = !showRejection">Return assignment</button>
        <button v-if="detail.can_assign" class="secondary" @click="editRule">Department assignment rule</button>
      </div>
      <form v-if="showRejection" class="structure-editor" @submit.prevent="rejectAssignment">
        <label>Reason for returning assignment <textarea v-model="rejectionReason" maxlength="1000" rows="2" required></textarea></label>
        <button class="secondary" :disabled="busy">Confirm return</button>
      </form>
      <form v-if="showRule" class="feedback-filters structure-editor" @submit.prevent="perform(() => api.put('/api/v1/ticket-assignment/' + detail!.department_id, rule), 'Assignment rule saved.')">
        <label>Strategy<select v-model="rule.strategy"><option value="workload">Least workload</option><option value="round_robin">Round robin</option></select></label>
        <label>Default staff<select v-model="rule.default_user_id"><option :value="null">None</option><option v-for="member in staff" :key="member.id" :value="member.id">{{ member.name }}</option></select></label>
        <label>Backup staff<select v-model="rule.backup_user_id"><option :value="null">None</option><option v-for="member in staff" :key="member.id" :value="member.id">{{ member.name }}</option></select></label>
        <button class="secondary" :disabled="busy">Save assignment rule</button>
      </form>

      <form v-if="canEdit" id="ticket-draft" class="structure-editor" @submit.prevent="perform(() => api.put(path + '/investigation', { investigation }), 'Investigation saved.')">
        <label>Investigation findings <textarea v-model="investigation" :disabled="busy" rows="4" maxlength="6000" required></textarea></label>
      </form>
      <p v-else-if="detail.investigation" class="feedback-message">{{ detail.investigation }}</p>
      <p v-if="detail.resolution_summary" class="feedback-message">Resolution summary {{ detail.resolution_summary }}</p>
      <form v-for="edge in detail.transitions" v-show="edge.reason_required || edge.status === 'pending_verification'" :id="'ticket-transition-' + edge.status" :key="edge.status" class="structure-editor" @submit.prevent="transition(edge.status)">
        <template v-if="edge.status === 'pending_verification'">
          <label>Resolution action summary <textarea v-model="summary" rows="3" maxlength="4000" required></textarea></label>
          <p v-if="['high', 'urgent'].includes(detail.priority)" class="form-help">Select scanned evidence to support release of a customer response.</p>
          <fieldset v-if="attachments.length" class="structure-editor">
            <legend>Supporting evidence for verification</legend>
            <label v-for="item in attachments" :key="item.reference" class="check-label">
              <input v-model="verificationEvidence" type="checkbox" :value="item.reference"> {{ item.name }}
            </label>
          </fieldset>
        </template>
        <label v-if="edge.reason_required">
          {{ transitionLabel(edge.status) === 'Return to investigation' ? 'Reason for returning to investigation' : 'Reason to ' + transitionLabel(edge.status).toLowerCase() }}
          <textarea v-model="reasons[edge.status]" maxlength="1000" rows="2" required></textarea>
        </label>
      </form>

      </div>

      <aside class="staff-casework-stack staff-ticket-rail" aria-label="Ticket coordination">
        <TicketSlaPanel :path="path" :workflow="detail.workflow" :revision="slaRevision" :compact="section !== 'Deadlines'" />
        <section v-show="section !== 'Deadlines'" class="ui-card staff-casework-stack" aria-label="People">
          <h3>People</h3>
          <div class="staff-assignment"><Avatar :name="detail.assignee" /> <span>Assignee {{ detail.assignee ?? 'Unassigned' }}</span></div>
        </section>
        <div v-show="section === 'Work'">
      <section class="ui-card staff-casework-stack" v-if="detail.dependencies.length || (detail.can_manage_dependencies && candidates.length && detail.status !== 'resolved')">
      <h3>Prerequisite tickets</h3>
      <ul class="record-list">
        <li v-for="item in detail.dependencies" :key="item.reference"><button class="text-button" @click="emit('openTicket', item.reference)">{{ item.title }}</button><span>{{ label(item.status) }}</span>
          <button v-if="detail.can_manage_dependencies && detail.status !== 'resolved'" class="text-button" :disabled="busy"
            @click="perform(() => api.delete(path + '/dependencies/' + item.reference), 'Dependency removed.')">Remove prerequisite</button></li>
      </ul>
      <form v-if="detail.can_manage_dependencies && detail.status !== 'resolved' && candidates.length" class="feedback-filters" @submit.prevent="perform(() => api.post(path + '/dependencies', { depends_on: dependency }), 'Dependency saved.')">
        <label>Require another ticket
          <select v-model="dependency" required><option value="" disabled>Select a ticket</option><option v-for="item in candidates" :key="item.reference" :value="item.reference">{{ item.title }}</option></select>
        </label>
        <button class="secondary" :disabled="busy">Add dependency</button>
      </form>

      </section>
        </div>
      </aside>

      <section v-show="section === 'Evidence'" class="ui-card staff-ticket-tab">
      <h3>Evidence</h3>
      <EmptyState v-if="!attachments.length" title="No attachments." icon="folder" />
      <ul v-if="attachments.length" class="record-list ticket-evidence"><li v-for="item in attachments" :key="item.reference"><button class="text-button" @click="download(item.reference)">{{ item.name }}</button><span>{{ Math.ceil(item.bytes / 1024) }} KB<template v-if="detail.verification_evidence.includes(item.reference)"> · Included in latest verification</template></span></li></ul>
      <form v-if="detail.can_work && detail.evidence_enabled" class="structure-editor" @submit.prevent="upload">
        <label>Evidence file <input ref="fileInput" type="file" accept=".pdf,.png,.jpg,.jpeg,.txt" required @change="file = ($event.target as HTMLInputElement).files?.[0]"></label>
        <button class="primary" :disabled="busy">Scan and attach</button>
      </form>
      <div v-else-if="detail.can_work && !detail.evidence_enabled" class="staff-casework-stack">
        <p id="ticket-scanner-help" class="form-help">Evidence uploads require an enabled scanner.</p>
        <button type="button" class="secondary" aria-describedby="ticket-scanner-help" disabled>Upload</button>
      </div>

      </section>
      <section v-show="section === 'Activity'" class="ui-card staff-ticket-tab">
      <form v-if="detail.can_work" class="structure-editor" @submit.prevent="addComment">
        <label>Internal comment <textarea ref="commentField" v-model="comment" rows="3" maxlength="3000" required></textarea></label>
        <button class="primary" :disabled="busy">Add comment</button>
      </form>
      <ActivityList :items="detail.activity" />
      </section>
      </div>
    </template>
  </section>
</template>
