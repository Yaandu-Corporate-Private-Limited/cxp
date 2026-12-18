<script setup lang="ts">
import { ref } from 'vue'
import ActionDialog from '../components/ActionDialog.vue'
import ConfirmDialog from '../components/staff-ui/ConfirmDialog.vue'
import Avatar from '../components/staff-ui/Avatar.vue'
import BulkBar from '../components/staff-ui/BulkBar.vue'
import Button from '../components/staff-ui/Button.vue'
import Card from '../components/staff-ui/Card.vue'
import CardHeader from '../components/staff-ui/CardHeader.vue'
import DataTable from '../components/staff-ui/DataTable.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import FilterChip from '../components/staff-ui/FilterChip.vue'
import FormField from '../components/staff-ui/FormField.vue'
import KpiCard from '../components/staff-ui/KpiCard.vue'
import ListRow from '../components/staff-ui/ListRow.vue'
import Menu from '../components/staff-ui/Menu.vue'
import PageHeader from '../components/staff-ui/PageHeader.vue'
import Popover from '../components/staff-ui/Popover.vue'
import ProgressBar from '../components/staff-ui/ProgressBar.vue'
import Ring from '../components/staff-ui/Ring.vue'
import SegmentedTabs from '../components/staff-ui/SegmentedTabs.vue'
import SegmentBar from '../components/staff-ui/SegmentBar.vue'
import StatusBadge from '../components/staff-ui/StatusBadge.vue'
import Stepper from '../components/staff-ui/Stepper.vue'
import Timeline from '../components/staff-ui/Timeline.vue'

const overlay = ref<'drawer' | 'confirm' | 'form'>()
const reason = ref('')
const example = ref('empty')
const examples = [{ id: 'empty', label: 'Empty' }, { id: 'denied', label: 'No access' }]
const rows = [
  { id: '1', title: 'Review intake', status: 'Open' },
  { id: '2', title: 'Confirm assignment', status: 'Resolved' },
]
const columns = [{ key: 'title', label: 'Ticket' }, { key: 'status', label: 'Status' }]
const tabs = [
  { id: 'list', label: 'List', count: 2 }, { id: 'disabled', label: 'Disabled', disabled: true },
  { id: 'empty', label: 'Empty', count: 0 }, { id: 'loading', label: 'Loading' }, { id: 'error', label: 'Error' },
]
const activeTab = ref('list')
const selected = ref<string[]>([])
const filterVisible = ref(true)
const activeRole = ref('branch')
const roles = [
  { id: 'branch', label: 'Branch management' }, { id: 'disabled', label: 'Unavailable', disabled: true },
  { id: 'department', label: 'Department management' },
]
</script>

<template>
  <main class="workspace staff-shell staff-ui-gallery">
    <div class="gallery-content">
      <PageHeader title="Staff UI gallery" description="Synthetic component examples for development." />
      <Card class="gallery-stack">
        <CardHeader title="Actions and status" />
        <div class="ui-actions">
          <Button icon="plus">Primary</Button><Button variant="secondary">Secondary</Button>
          <Button variant="danger">Danger</Button><Button variant="ghost">Ghost</Button>
          <Button icon="search" icon-label="Open search" variant="ghost" />
          <Button loading>Saving</Button>
          <Button disabled-reason="Choose a ticket before assigning it.">Disabled action</Button>
        </div>
        <div class="ui-actions">
          <StatusBadge label="Breached" tone="danger" /><StatusBadge label="Due soon" tone="warning" />
          <StatusBadge label="Resolved" tone="success" /><StatusBadge label="In progress" tone="accent" />
          <StatusBadge label="Open" /><Avatar name="Synthetic Reviewer" /><Avatar />
          <FilterChip label="Priority" value="High" />
          <FilterChip v-if="filterVisible" label="Status" value="Open" removable @remove="filterVisible = false" />
        </div>
      </Card>

      <Card class="gallery-stack">
        <CardHeader title="Selection and table states" description="Select visible rows with the keyboard or pointer.">
          <template #actions>
            <Popover label="Filters">
              <template #default="{ close }">
                <FormField label="Search tickets"><template #default="{ control }"><input type="search" v-bind="control"></template></FormField>
                <Button variant="secondary" @click="close(true)">Done</Button>
              </template>
            </Popover>
            <Menu label="Dashboard role" :items="roles" :selected="activeRole" @select="activeRole = $event" />
          </template>
        </CardHeader>
        <SegmentedTabs v-model="activeTab" label="Table state" :tabs="tabs">
          <template #default="{ tab }">
            <DataTable v-model:selected="selected" label="Example tickets" :rows="tab.id === 'list' ? rows : []" :columns="columns"
              :row-key="row => row.id" :row-label="row => row.title" selectable :loading="tab.id === 'loading'"
              :error="tab.id === 'error' ? 'Tickets could not be loaded.' : undefined">
              <template #cell="{ row, column }">{{ column.key === 'title' ? row.title : row.status }}</template>
              <template #empty><EmptyState title="No tickets" description="Tickets appear when they are assigned." icon="ticket" /></template>
            </DataTable>
          </template>
        </SegmentedTabs>
        <BulkBar :count="selected.length"><Button variant="secondary" @click="selected = []">Clear selection</Button></BulkBar>
      </Card>

      <div class="gallery-grid">
        <KpiCard title="Tickets resolved" :value="6" icon="check" tone="success">
          <template #bar><ProgressBar label="Resolution progress" :value="6" :max="8" tone="success" /></template>
          <template #footer>6 of 8 tickets</template>
          <template #action><Button variant="ghost" icon="arrow">View tickets</Button></template>
        </KpiCard>
        <KpiCard title="Example feedback" :value="8" icon="inbox">
          <template #bar><SegmentBar label="Feedback by priority" :segments="[{ label: 'High', tone: 'warning', value: 2 }, { label: 'Normal', tone: 'neutral', value: 6 }]" /></template>
          <template #footer>2 high · 6 normal</template>
        </KpiCard>
        <Card class="gallery-stack"><CardHeader title="Tickets on time" /><Ring label="Tickets on time" :value="75" tone="success" /></Card>
      </div>

      <Card class="gallery-stack">
        <CardHeader title="List, workflow and activity" />
        <ul>
          <ListRow selected><template #leading><Avatar /></template>Review intake<template #trailing><StatusBadge label="Open" /></template></ListRow>
          <ListRow>Confirm assignment</ListRow>
        </ul>
        <Stepper label="Example workflow" :steps="[{ id: 'a', label: 'Received', state: 'complete' }, { id: 'b', label: 'Review', state: 'current' }, { id: 'c', label: 'Resolved', state: 'upcoming' }]" />
        <Timeline label="Example activity" :items="[{ id: 'a', title: 'Feedback received', datetime: '2026-12-07T22:40:00Z', time: '7 Dec, 10:40 pm', tone: 'success' }, { id: 'b', title: 'Awaiting assignment', detail: 'Visible to the branch team.', tone: 'warning' }]" />
      </Card>
      <Card class="gallery-stack">
        <CardHeader title="Dialogs and feedback" />
        <div class="ui-actions">
          <Button @click="overlay = 'drawer'">Assign ticket</Button>
          <Button variant="secondary" @click="overlay = 'form'">Pause deadline</Button>
          <Button variant="danger" @click="overlay = 'confirm'">Revoke connection</Button>
        </div>
        <ActionDialog v-if="overlay === 'drawer' || overlay === 'form'" :drawer="overlay === 'drawer'"
          :title="overlay === 'drawer' ? 'Assign ticket' : 'Pause deadline'" @dismiss="overlay = undefined">
          <form @submit.prevent="overlay = undefined">
            <FormField :label="overlay === 'drawer' ? 'Eligible staff' : 'Deadline'" required>
              <template #default="{ control }">
                <select v-bind="control"><option>{{ overlay === 'drawer' ? 'Branch reviewer' : 'Investigation' }}</option></select>
              </template>
            </FormField>
            <FormField label="Reason" required>
              <template #default="{ control }"><textarea v-bind="control" v-model="reason" rows="3"></textarea></template>
            </FormField>
            <div class="button-row">
              <Button variant="secondary" @click="overlay = undefined">Cancel</Button>
              <Button type="submit" :disabled-reason="reason.trim() ? undefined : 'Enter a reason to continue.'">Save</Button>
            </div>
          </form>
        </ActionDialog>
        <ConfirmDialog v-if="overlay === 'confirm'" title="Revoke connection" confirm-label="Confirm revocation"
          @dismiss="overlay = undefined" @confirm="overlay = undefined">
          <p>Revocation permanently stops this connection.</p>
        </ConfirmDialog>
        <SegmentedTabs v-model="example" label="Access examples" :tabs="examples" variant="underline">
          <EmptyState v-if="example === 'denied'" denied icon="lock" title="You do not have access"
            description="Ask an administrator to check your role.">
            <template #actions><Button variant="secondary" @click="example = 'empty'">Back to workspace</Button></template>
          </EmptyState>
          <EmptyState v-else icon="inbox" title="Nothing to triage" description="New feedback will appear here." />
        </SegmentedTabs>
      </Card>
      <Card class="gallery-stack">
        <CardHeader title="Form feedback" />
        <FormField label="Case title" hint="Use an issue summary.">
          <template #default="{ control }"><input v-bind="control" value="Review intake"></template>
        </FormField>
        <FormField label="Resolution" hint="Describe the action taken." error="Enter a resolution.">
          <template #default="{ control }"><textarea v-bind="control"></textarea></template>
        </FormField>
      </Card>
    </div>
  </main>
</template>

<style scoped>
.workspace.staff-ui-gallery { display: block; padding: clamp(14px, 3vw, var(--staff-page-padding)); background: var(--staff-canvas); }
.gallery-content, .gallery-stack { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.gallery-content { max-width: var(--staff-content-width); margin-inline: auto; }
.gallery-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 225px), 1fr)); gap: 12px; }
</style>
