<script lang="ts">
export type WorkflowNotice = {
  id: number; message: string; read_at: string | null; created_at: string; template: string; ticket_reference: string | null
  sla: { milestone: string; level: number } | null
  ticket: { title: string; status: string; department: string; assignee: string | null; pending_with: string | null; created_at: string } | null
  case: { reference: string; title: string; status: string; owner: string } | null
  feedback: { reference: string; status: string } | null
}
</script>

<script setup lang="ts">
import { shortReference, useStaffDate } from '../staff-display'
import { label } from '../casework/types'

defineProps<{ notice: WorkflowNotice }>()
const formatDate = useStaffDate()
</script>

<template>
  <div class="notice-summary">
    <strong v-if="notice.ticket">{{ notice.ticket.title }}</strong>
    <p>
      <span v-if="notice.sla" class="queue-status">{{ label(notice.sla.milestone) }} · {{ notice.sla.level ? 'Level ' + notice.sla.level : 'Reminder' }}</span>
      {{ notice.message }}
    </p>
    <small v-if="formatDate(notice.created_at)">Notice created <time :datetime="notice.created_at">{{ formatDate(notice.created_at) }}</time></small>
    <dl v-if="notice.ticket" class="notice-records">
      <div><dt>Ticket</dt><dd>{{ notice.ticket.department }} · {{ label(notice.ticket.status) }}<template v-if="notice.ticket_reference"><br><code :title="notice.ticket_reference">{{ shortReference('TKT', notice.ticket_reference) }}</code></template><template v-if="formatDate(notice.ticket.created_at)"><br>Created <time :datetime="notice.ticket.created_at">{{ formatDate(notice.ticket.created_at) }}</time></template></dd></div>
      <div><dt>Pending with</dt><dd>{{ notice.ticket.pending_with ?? 'Ticket resolved' }}</dd></div>
      <div v-if="notice.case"><dt>Case</dt><dd><RouterLink :to="{ path: '/casework', query: { case: notice.case.reference } }">{{ notice.case.title }}</RouterLink><br>{{ label(notice.case.status) }} · Owner {{ notice.case.owner }}</dd></div>
      <div v-if="notice.feedback"><dt>Feedback</dt><dd><RouterLink :to="{ path: '/feedback-inbox', query: { record: notice.feedback.reference } }" :title="notice.feedback.reference">{{ shortReference('FB', notice.feedback.reference) }}</RouterLink><br>{{ label(notice.feedback.status) }}</dd></div>
    </dl>
  </div>
</template>
