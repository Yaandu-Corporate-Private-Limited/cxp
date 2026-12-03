<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { api } from '../session'
import { caseError, label, priorities, type Category, type Department, type Option, type TicketInput } from './types'

const model = defineModel<TicketInput>({ required: true })
const props = defineProps<{ departments: Department[]; categories: Category[]; transfer?: boolean }>()
const staff = ref<Option[]>([])
const error = ref('')
const categories = computed(() => props.categories.filter(category => category.department_id === model.value.department_id))

watch(() => [model.value.assignment, model.value.department_id] as const, async ([mode, department]) => {
  staff.value = []
  error.value = ''
  if (mode !== 'manual' || !department) return
  try {
    const { data } = await api.get('/api/v1/ticket-assignment/' + department)
    if (model.value.department_id === department && model.value.assignment === mode) staff.value = data.staff
  } catch (failure) {
    error.value = caseError(failure, 'Eligible staff could not be loaded.')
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
    <label v-if="model.assignment === 'manual'">Assignee
      <select v-model="model.assignee_id" required>
        <option :value="null" disabled>Select staff</option>
        <option v-for="member in staff" :key="member.id" :value="member.id">{{ member.name }}</option>
      </select>
    </label>
    <label v-if="!transfer" class="check-label"><input v-model="model.mandatory" type="checkbox"> Required for case closure</label>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
  </div>
</template>
