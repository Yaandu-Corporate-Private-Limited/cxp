<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { api, errorMessage, useSession } from '../session'

type Hours = Record<string, { opens: string; closes: string }>
type Branch = { id: number; name: string; code: string; timezone: string; address: string | null; parent_id: number | null; active: boolean; hours: Hours | null; holidays: string[] | null }
type Department = { id: number; branch_id: number; name: string; code: string; parent_id: number | null; active: boolean; hours: Hours | null }
type Category = { id: number; branch_id: number; department_id: number; service: string; category: string }

const session = useSession()
const branches = ref<Branch[]>([])
const departments = ref<Department[]>([])
const categories = ref<Category[]>([])
const templates = ref<string[]>([])
const timezones = ref<string[]>([])
const canExport = ref(false)
const days = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' }
const branchId = ref<number | null>(null)
const view = ref<'list' | 'hierarchy'>('list')
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const editor = ref<'branch' | 'department' | 'category' | 'template' | null>(null)
const recordId = ref<number | null>(null)
const editorForm = ref<HTMLFormElement | null>(null)
const name = ref('')
const code = ref('')
const timezone = ref('UTC')
const address = ref('')
const parentId = ref<number | null>(null)
const active = ref(true)
const hours = ref<Hours>({})
const holidays = ref('')
const departmentId = ref<number | null>(null)
const service = ref('')
const category = ref('')
const template = ref('')
const manager = computed(() => !!session.staff?.canManageOrganisation)
const editableBranches = ref<number[]>([])
const branch = computed(() => branches.value.find(item => item.id === branchId.value))
const visibleDepartments = computed(() => departments.value.filter(item => item.branch_id === branchId.value))
const visibleCategories = computed(() => categories.value.filter(item => item.branch_id === branchId.value))
const mayEdit = computed(() => manager.value || editableBranches.value.includes(branchId.value ?? 0))

function hierarchy<T extends { id: number; parent_id: number | null }>(records: T[]) {
  const rows: { record: T; depth: number }[] = []
  const ids = new Set(records.map(record => record.id))
  function append(parent: number | null, depth: number) {
    for (const record of records) {
      const visibleParent = record.parent_id !== null && ids.has(record.parent_id) ? record.parent_id : null
      if (visibleParent === parent) {
        rows.push({ record, depth })
        append(record.id, depth + 1)
      }
    }
  }
  append(null, 0)
  return rows
}

const branchRows = computed(() => view.value === 'hierarchy' ? hierarchy(branches.value) : branches.value.map(record => ({ record, depth: 0 })))
const departmentRows = computed(() => view.value === 'hierarchy' ? hierarchy(visibleDepartments.value) : visibleDepartments.value.map(record => ({ record, depth: 0 })))

async function load() {
  const { data } = await api.get<{ branches: Branch[]; departments: Department[]; categories: Category[]; editable_branches: number[]; timezones: string[]; can_export: boolean }>('/api/v1/organisation/structure')
  branches.value = data.branches
  departments.value = data.departments
  categories.value = data.categories
  editableBranches.value = data.editable_branches
  timezones.value = data.timezones
  canExport.value = data.can_export
  if (!branches.value.some(item => item.id === branchId.value)) branchId.value = branches.value[0]?.id ?? null
}

onMounted(async () => {
  try {
    await load()
    if (manager.value) templates.value = (await api.get('/api/v1/organisation/templates')).data.templates
  } catch (failure) {
    error.value = errorMessage(failure, 'The organisation structure could not be loaded.')
  } finally {
    loading.value = false
  }
})

function open(kind: 'branch' | 'department' | 'category' | 'template', record?: Branch | Department | Category) {
  editor.value = kind
  recordId.value = record?.id ?? null
  name.value = record && 'name' in record ? record.name : ''
  code.value = record && 'code' in record ? record.code : ''
  timezone.value = record && 'timezone' in record ? record.timezone : 'UTC'
  address.value = record && 'address' in record ? record.address ?? '' : ''
  parentId.value = record && 'parent_id' in record ? record.parent_id : null
  active.value = record && 'active' in record ? record.active : true
  hours.value = record && 'hours' in record && record.hours ? JSON.parse(JSON.stringify(record.hours)) as Hours : {}
  holidays.value = record && 'holidays' in record ? record.holidays?.join('\n') ?? '' : ''
  departmentId.value = record && 'department_id' in record ? record.department_id : null
  service.value = record && 'service' in record ? record.service : ''
  category.value = record && 'category' in record ? record.category : ''
  template.value = ''
  error.value = ''
  notice.value = ''
  void nextTick(() => editorForm.value?.querySelector<HTMLElement>('input, select')?.focus())
}

function selectBranch(id: number) {
  editor.value = null
  branchId.value = id
}

function toggleDay(day: string) {
  if (hours.value[day]) delete hours.value[day]
  else hours.value[day] = { opens: '09:00', closes: '17:00' }
}

async function download() {
  try {
    const response = await api.get<Blob>('/api/v1/organisation/structure/export', { responseType: 'blob' })
    const url = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = url
    link.download = 'organisation-structure.csv'
    link.click()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (failure) {
    error.value = errorMessage(failure, 'The structure could not be downloaded.')
  }
}

async function save() {
  busy.value = true
  error.value = ''
  try {
    const basic = {
      name: name.value, code: code.value, parent_id: parentId.value, active: active.value,
      hours: Object.keys(hours.value).length ? hours.value : null,
    }
    let path: string
    let payload: object
    switch (editor.value) {
      case 'branch':
        path = '/api/v1/branches'
        payload = { ...basic, timezone: timezone.value, address: address.value || null, holidays: holidays.value.split(/[\n,]/).map(value => value.trim()).filter(Boolean) }
        break
      case 'department':
        path = '/api/v1/branches/' + branchId.value + '/departments'
        payload = basic
        break
      case 'category':
        path = '/api/v1/branches/' + branchId.value + '/categories'
        payload = { department_id: departmentId.value, service: service.value, category: category.value }
        break
      case 'template':
        path = '/api/v1/branches/' + branchId.value + '/template'
        payload = { template: template.value }
        break
      default: return
    }
    if (recordId.value === null) await api.post(path, payload)
    else await api.put(path + '/' + recordId.value, payload)
    editor.value = null
    await load()
    notice.value = 'Organisation structure saved.'
  } catch (failure) {
    error.value = errorMessage(failure, 'The changes could not be saved.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <h1>Organisation structure</h1>
  <p v-if="loading" role="status">Loading organisation structure…</p>
  <p v-if="error && !editor" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <p v-if="canExport"><button class="text-button" type="button" @click="download">Download branch and department list</button></p>
  <form v-if="editor" ref="editorForm" class="panel structure-editor before-structure" @submit.prevent="save">
    <h2>{{ editor === 'template' ? 'Apply industry template' : (recordId === null ? 'Add ' : 'Edit ') + editor }}</h2>
    <p v-if="error" role="alert" class="error">{{ error }}</p>
    <template v-if="editor === 'branch' || editor === 'department'">
      <label>Name <input v-model="name" maxlength="120" required></label>
      <label>Code <input v-model="code" maxlength="32" pattern="[a-zA-Z0-9_\-]+" required></label>
      <label v-if="editor === 'department' || manager">Parent
        <select v-model="parentId">
          <option :value="null">No parent</option>
          <option v-for="item in (editor === 'branch' ? branches : visibleDepartments).filter(item => item.id !== recordId)" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <template v-if="editor === 'branch'">
        <label>Time zone
          <select v-model="timezone" required>
            <option v-for="zone in Array.from(new Set([timezone, ...timezones]))" :key="zone" :value="zone">{{ zone === 'Asia/Kolkata' ? 'India Standard Time (Asia/Kolkata)' : zone }}</option>
          </select>
        </label>
        <label>Address <input v-model="address" maxlength="500"></label>
        <label>Holidays <textarea v-model="holidays" placeholder="YYYY-MM-DD, one date per line" rows="3"></textarea></label>
      </template>
      <label v-if="editor === 'department' || manager" class="check-label"><input v-model="active" type="checkbox"> Active</label>
      <fieldset>
        <legend>Business hours</legend>
        <div v-for="(label, day) in days" :key="day" class="hours-row">
          <label class="check-label"><input type="checkbox" :checked="!!hours[day]" @change="toggleDay(day)"> {{ label }}</label>
          <template v-if="hours[day]">
            <label>Opens <input v-model="hours[day].opens" type="time" required></label>
            <label>Closes <input v-model="hours[day].closes" type="time" required></label>
          </template>
        </div>
      </fieldset>
    </template>
    <template v-else-if="editor === 'category'">
      <label>Service <input v-model="service" maxlength="120" required></label>
      <label>Category <input v-model="category" maxlength="120" required></label>
      <label>Department
        <select v-model="departmentId" required>
          <option disabled :value="null">Select a department</option>
          <option v-for="item in visibleDepartments" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
    </template>
    <label v-else>Industry template
      <select v-model="template" required>
        <option disabled value="">Select a template</option>
        <option v-for="item in templates" :key="item">{{ item }}</option>
      </select>
    </label>
    <div class="button-row">
      <button class="primary" :disabled="busy">{{ editor === 'template' ? 'Apply template' : 'Save' }}</button>
      <button type="button" class="secondary" :disabled="busy" @click="editor = null">Cancel</button>
    </div>
  </form>

  <div v-if="!loading" class="organisation-grid">
    <section class="panel">
      <div class="section-heading">
        <h2>Branches</h2>
        <button v-if="manager" class="secondary" @click="open('branch')">Add branch</button>
      </div>
      <label>Display
        <select v-model="view"><option value="list">List</option><option value="hierarchy">Hierarchy</option></select>
      </label>
      <p v-if="!branches.length">No branches are available.</p>
      <ul class="record-list">
        <li v-for="{ record, depth } in branchRows" :key="record.id" :style="{ paddingInlineStart: Math.min(depth, 6) + 'rem' }">
          <button type="button" class="text-button" :aria-pressed="record.id === branchId" @click="selectBranch(record.id)">{{ record.name }}</button>
          <span v-if="!record.active">Inactive</span>
        </li>
      </ul>
    </section>

    <section v-if="branch" class="panel">
      <div class="section-heading">
        <h2>{{ branch.name }}</h2>
        <button v-if="mayEdit" class="secondary" @click="open('branch', branch)">Edit branch</button>
      </div>
      <p>{{ branch.code }} · {{ branch.timezone }}</p>
      <p v-if="branch.address">{{ branch.address }}</p>
      <div class="section-heading">
        <h3>Departments</h3>
        <button v-if="mayEdit" class="secondary" @click="open('department')">Add department</button>
      </div>
      <p v-if="!departmentRows.length">No departments are available.</p>
      <ul class="record-list">
        <li v-for="{ record, depth } in departmentRows" :key="record.id" :style="{ paddingInlineStart: Math.min(depth, 6) + 'rem' }">
          <span>{{ record.name }}<template v-if="!record.active"> · Inactive</template></span>
          <button v-if="mayEdit" class="text-button" @click="open('department', record)">Edit<span class="sr-only"> department {{ record.name }}</span></button>
        </li>
      </ul>
      <div class="section-heading">
        <h3>Service categories</h3>
        <button v-if="mayEdit && visibleDepartments.length" class="secondary" @click="open('category')">Add category</button>
      </div>
      <p v-if="!visibleCategories.length">No service categories are available.</p>
      <ul class="record-list">
        <li v-for="item in visibleCategories" :key="item.id">
          <span>{{ item.service }} · {{ item.category }}</span>
          <button v-if="mayEdit" class="text-button" @click="open('category', item)">Edit<span class="sr-only"> category {{ item.category }}</span></button>
        </li>
      </ul>
      <button v-if="manager && templates.length" class="secondary" @click="open('template')">Apply industry template</button>
    </section>
  </div>
</template>
