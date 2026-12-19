<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Avatar from '../components/staff-ui/Avatar.vue'
import { api } from '../session'
import { caseError, label, priorities, type Category, type Department, type Option, type TicketInput } from './types'

const model = defineModel<TicketInput>({ required: true })
const props = defineProps<{ departments: Department[]; categories: Category[]; transfer?: boolean; cards?: boolean }>()
const staff = ref<Option[]>([])
const search = ref('')
const loading = ref(false)
const matches = computed(() => staff.value.filter(member =>
  member.name.toLowerCase().includes(search.value.trim().toLowerCase())))
const error = ref('')
const categories = computed(() => props.categories.filter(category => category.department_id === model.value.department_id))

watch(() => [model.value.assignment, model.value.department_id] as const, async ([mode, department], _, onCleanup) => {
  let current = true
  onCleanup(() => { current = false })
  search.value = ''
  loading.value = false
  staff.value = []
  error.value = ''
  if (mode !== 'manual' || !department) return
  loading.value = true
  try {
    const { data } = await api.get('/api/v1/ticket-assignment/' + department)
    if (current) staff.value = data.staff
  } catch (failure) {
    if (current) error.value = caseError(failure, 'Eligible staff could not be loaded.')
  } finally {
    if (current) loading.value = false
  }
}, { immediate: true })
</script>

<template>
  <div class="feedback-filters">
    <label v-if="!transfer">Ticket title <input v-model="model.title" maxlength="140" required></label>
    <label>Department
      <select v-model="model.department_id" required @change="model.category_id = null; model.assignee_id = null">
        <option :value="null" disabled>Select a department</option>
        <option v-for="department in departments" :key="department.id" :value="department.id">{{ department.name }}</option>
      </select>
    </label>
    <label>Category
      <select v-model="model.category_id"><option :value="null">Unclassified</option>
        <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.category }}</option>
      </select>
    </label>
    <label v-if="!transfer">Priority
      <select v-model="model.priority"><option v-for="priority in priorities" :key="priority" :value="priority">{{ label(priority) }}</option></select>
    </label>
    <label>Assignment
      <select v-model="model.assignment" @change="model.assignee_id = null">
        <option value="automatic">Automatic</option><option value="manual">Choose staff</option><option value="unassigned">Leave unassigned</option>
      </select>
    </label>
    <fieldset v-if="cards && model.assignment === 'manual'" class="staff-picker">
      <legend>Assignee</legend>
      <label>Search eligible staff
        <input v-model="search" type="search" autocomplete="off" @input="model.assignee_id = null">
      </label>
      <p v-if="loading" role="status">Loading eligible staff…</p>
      <p v-else-if="!matches.length && !error" role="status">{{ search ? 'No matching staff.' : 'No eligible staff in this department.' }}</p>
      <div v-else class="staff-options">
        <label v-for="member in matches" :key="member.id" class="staff-option">
          <Avatar :name="member.name" />
          <span>{{ member.name }}</span>
          <input v-model="model.assignee_id" type="radio" name="ticket-assignee" :value="member.id" required>
        </label>
      </div>
    </fieldset>
    <label v-else-if="model.assignment === 'manual'">Assignee
      <select v-model="model.assignee_id" required>
        <option :value="null" disabled>Select staff</option>
        <option v-for="member in staff" :key="member.id" :value="member.id">{{ member.name }}</option>
      </select>
    </label>
    <label v-if="!transfer" class="check-label"><input v-model="model.mandatory" type="checkbox"> Required for case closure</label>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
  </div>
</template>

<style scoped>
.staff-picker { border: 0; padding: 0; margin: 0; }
.staff-picker legend { font-weight: 600; margin-bottom: var(--space-2); }
.staff-options { max-height: clamp(7rem, 18dvh, 13rem); overflow: auto; margin-top: var(--space-2); border-radius: var(--staff-control-radius); }
.staff-options .staff-option { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); padding: var(--space-2); min-height: 48px; cursor: pointer; border: 1px solid var(--staff-border); }
.staff-option:has(:checked) { background: var(--staff-accent-soft); }
.staff-option:focus-within { outline: 2px solid var(--staff-accent); outline-offset: -2px; }
.staff-option input { width: 1rem; min-height: 1rem; accent-color: var(--staff-accent); }
</style>
