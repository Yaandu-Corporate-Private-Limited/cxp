<script setup lang="ts">
import { isAxiosError } from 'axios'
import { nextTick, onMounted, ref } from 'vue'
import StaffRoleOptions from '../components/StaffRoleOptions.vue'
import { api, errorMessage } from '../session'

type Branch = { id: number; name: string }
type Department = Branch & { branch_id: number }
defineProps<{
  roles: Record<string, string>
  customRoles: Record<string, unknown>
  branches: Branch[]
  departments: Department[]
  roleLabel: (role: string) => string
}>()
const emit = defineEmits<{ close: []; created: [count: number] }>()
let nextId = 0
const emptyRow = (name = '', email = '') => ({
  id: nextId++, name, email, password: '', password_confirmation: '',
  role: '', branch_id: null as number | null, department_id: null as number | null,
})
const rows = ref([emptyRow()])
const paste = ref('')
const busy = ref(false)
const errors = ref<string[]>([])
const heading = ref<HTMLElement>()
const pastePanel = ref<HTMLDetailsElement>()
const errorSummary = ref<HTMLElement>()
onMounted(() => heading.value?.focus())

function addPastedRows() {
  errors.value = []
  const entries = paste.value.split(/\r?\n/).filter(line => line.trim()).map(line => line.split('\t').map(value => value.trim()))
  if (!entries.length || entries.some(parts => parts.length !== 2 || parts.some(value => !value))) {
    errors.value = ['Paste two spreadsheet columns, name and work email, with one person per line.']
    return
  }
  const current = rows.value.filter(row => row.name || row.email || row.role || row.password || row.password_confirmation)
  if (current.length + entries.length > 50) {
    errors.value = ['A batch can contain up to 50 accounts.']
    return
  }
  rows.value = [...current, ...entries.map(([name, email]) => emptyRow(name, email))]
  paste.value = ''
  if (pastePanel.value) pastePanel.value.open = false
  heading.value?.focus()
}

async function create() {
  busy.value = true
  errors.value = []
  try {
    const accounts = rows.value.map(({ id, ...account }) => account)
    const { data } = await api.post<{ count: number }>('/api/v1/staff/bulk', { accounts })
    emit('created', data.count)
  } catch (failure) {
    if (isAxiosError(failure) && failure.response?.status === 422 && failure.response.data?.errors) {
      const validation: Record<string, string[]> = failure.response.data.errors
      errors.value = Object.entries(validation).flatMap(([field, messages]) => {
        const match = /^accounts\.(\d+)\./.exec(field)
        return messages.map(message => match ? `Account ${Number(match[1]) + 1} · ${message.replace(field, field.split('.').at(-1)!.replaceAll('_', ' '))}` : message)
      })
    } else {
      errors.value = [errorMessage(failure, 'The batch could not be created.')]
    }
    await nextTick()
    errorSummary.value?.focus()
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="staff-surface bulk-staff" @submit.prevent="create">
    <div class="section-heading">
      <h2 ref="heading" tabindex="-1">Bulk create staff</h2>
      <span>{{ rows.length }} / 50 accounts</span>
    </div>
    <p>Enter each person’s role, scope, and initial password. Share passwords privately.</p>
    <div v-if="errors.length" ref="errorSummary" tabindex="-1" class="error" role="alert">
      <ul><li v-for="(error, index) in errors" :key="index">{{ error }}</li></ul>
    </div>
    <details ref="pastePanel">
      <summary>Paste names and emails</summary>
      <label>Names and work emails
        <textarea v-model="paste" rows="3" :disabled="busy" placeholder="Paste two columns from a spreadsheet, without the headers"></textarea>
      </label>
      <button class="secondary" type="button" :disabled="busy || !paste.trim()" @click="addPastedRows">Add pasted rows</button>
    </details>
    <fieldset v-for="(row, index) in rows" :key="row.id" class="bulk-staff-row" :disabled="busy">
      <legend>Account {{ index + 1 }}</legend>
      <label>Name<input v-model="row.name" required maxlength="255"></label>
      <label>Work email<input v-model="row.email" type="email" required maxlength="255"></label>
      <label>Role<select v-model="row.role" required @change="row.branch_id = null; row.department_id = null">
        <option value="" disabled>Select a role</option>
        <StaffRoleOptions :roles="roles" :custom-roles="customRoles" :role-label="roleLabel" />
      </select></label>
      <label v-if="row.role && roles[row.role] !== 'installation'">Branch
        <select v-model="row.branch_id" required @change="row.department_id = null">
          <option :value="null" disabled>Select a branch</option>
          <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
        </select>
      </label>
      <label v-if="roles[row.role] === 'department'">Department
        <select v-model="row.department_id" required>
          <option :value="null" disabled>Select a department</option>
          <option v-for="department in departments.filter(item => item.branch_id === row.branch_id)" :key="department.id" :value="department.id">{{ department.name }}</option>
        </select>
      </label>
      <label>Initial password<input v-model="row.password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
      <label>Confirm initial password<input v-model="row.password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
      <button v-if="rows.length > 1" type="button" class="text-button" :aria-label="'Remove account ' + (index + 1)" @click="rows.splice(index, 1)">Remove</button>
    </fieldset>
    <div class="button-row">
      <button v-if="rows.length > 1 && rows[0].role" class="secondary" type="button" :disabled="busy"
        @click="rows.slice(1).forEach(row => { row.role = rows[0].role; row.branch_id = rows[0].branch_id; row.department_id = rows[0].department_id })">Use first account’s role for all</button>
      <button class="secondary" type="button" :disabled="busy || rows.length >= 50" @click="rows.push(emptyRow())">Add another account</button>
      <button class="secondary" type="button" :disabled="busy" @click="emit('close')">Cancel</button>
      <button class="primary" :disabled="busy">{{ busy ? 'Creating accounts…' : 'Create accounts' }}</button>
    </div>
  </form>
</template>

<style scoped>
.bulk-staff { border: 1px solid var(--border); background: var(--surface); border-radius: .875rem; display: grid; gap: 1rem; padding: clamp(1rem, 3vw, 1.5rem); }
.bulk-staff p { margin: 0; }
.bulk-staff-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: .75rem; min-inline-size: 0; border: 1px solid var(--border); border-radius: .625rem; padding: .75rem; }
.bulk-staff-row legend { padding-inline: .25rem; font-weight: 650; }
.bulk-staff-row button { justify-self: start; align-self: end; }
</style>
