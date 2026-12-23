<script setup lang="ts">
import OrganisationTabs from '../components/OrganisationTabs.vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage, useSession } from '../session'

type Hours = Record<string, { opens: string; closes: string }>
type Branch = { id: number; name: string; code: string; timezone: string; address: string | null; parent_id: number | null; active: boolean; hours: Hours | null; holidays: string[] | null }
type Department = { id: number; branch_id: number; name: string; code: string; parent_id: number | null; active: boolean; hours: Hours | null }
type Category = { id: number; branch_id: number; department_id: number; service: string; category: string }

const session = useSession()
const branches = ref<Branch[]>([])
const departments = ref<Department[]>([])
const categories = ref<Category[]>([])
type TemplateItem = { name: string; categories: string[] }
const previews = ref<Record<string, TemplateItem[]>>({})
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
const editorDialog = ref<HTMLDialogElement | null>(null)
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

const route = useRoute()
const tab = ref<'departments' | 'categories'>(route.query.section === 'categories' ? 'categories' : 'departments')
watch(() => route.query.section, section => {
  tab.value = section === 'categories' ? 'categories' : 'departments'
})
const search = ref('')
const page = ref(1)
const pageSize = 8
const departmentNames = computed(() => new Map(visibleDepartments.value.map(item => [item.id, item.name])))
const departmentPaths = computed(() => {
  const byId = new Map(visibleDepartments.value.map(item => [item.id, item]))
  const paths = new Map<number, string>()
  for (const item of visibleDepartments.value) {
    const names = [item.name]
    let parent = item.parent_id
    while (parent && byId.has(parent) && names.length < byId.size) {
      const ancestor = byId.get(parent)!
      names.unshift(ancestor.name)
      parent = ancestor.parent_id
    }
    paths.set(item.id, names.join(' › '))
  }
  return paths
})
const query = computed(() => search.value.trim().toLocaleLowerCase())
const matchingDepartments = computed(() => departmentRows.value.filter(({ record }) =>
  [record.name, record.code].some(value => value.toLocaleLowerCase().includes(query.value))))
const matchingCategories = computed(() => visibleCategories.value.filter(item =>
  [item.service, item.category, departmentPaths.value.get(item.department_id) ?? ''].some(value => value.toLocaleLowerCase().includes(query.value))))
const tree = ref<HTMLElement>()
const selectedId = ref<number>()
const collapsed = ref(new Set<number>())
const treeRows = computed(() => {
  const visible = []
  let hiddenBelow = Infinity
  for (const row of departmentRows.value) {
    if (row.depth > hiddenBelow) continue
    visible.push(row)
    hiddenBelow = collapsed.value.has(row.record.id) ? row.depth : Infinity
  }
  return visible
})
const selected = computed(() => treeRows.value.find(row => row.record.id === selectedId.value)?.record ?? treeRows.value[0]?.record)
const parents = computed(() => new Set(visibleDepartments.value.map(item => item.parent_id)))
const showTree = computed(() => view.value === 'hierarchy' && tab.value === 'departments' && !query.value)
watch(branchId, () => {
  selectedId.value = undefined
  collapsed.value.clear()
})
function toggleNode(id: number) {
  if (collapsed.value.has(id)) collapsed.value.delete(id)
  else collapsed.value.add(id)
}
async function move(event: KeyboardEvent, index: number) {
  const rows = treeRows.value
  const { record } = rows[index]
  let target = index
  switch (event.key) {
    case 'ArrowDown': target++; break
    case 'ArrowUp': target--; break
    case 'Home': target = 0; break
    case 'End': target = rows.length - 1; break
    case 'ArrowLeft':
      if (parents.value.has(record.id) && !collapsed.value.has(record.id)) toggleNode(record.id)
      else target = rows.findIndex(row => row.record.id === record.parent_id)
      break
    case 'ArrowRight':
      if (collapsed.value.has(record.id)) toggleNode(record.id)
      else if (parents.value.has(record.id)) target++
      break
    default: return
  }
  event.preventDefault()
  if (!rows[target]) return
  selectedId.value = rows[target].record.id
  await nextTick()
  tree.value?.querySelector<HTMLElement>('[tabindex="0"]')?.focus()
}

const total = computed(() => tab.value === 'departments' ? matchingDepartments.value.length : matchingCategories.value.length)
const pageCount = computed(() => Math.max(1, Math.ceil(total.value / pageSize)))
const offset = computed(() => (page.value - 1) * pageSize)
watch([search, tab, branchId, view], () => { page.value = 1 })
watch(pageCount, count => { page.value = Math.min(page.value, count) })
watch([tab, branchId], () => { search.value = '' })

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
    const [, templateResult] = await Promise.all([
      load(),
      manager.value ? api.get('/api/v1/organisation/templates').catch(() => null) : undefined,
    ])
    const requested = Number(route.query.branch)
    if (route.query.branch !== undefined) {
      if (branches.value.some(item => item.id === requested)) branchId.value = requested
      else {
        branchId.value = null
        error.value = 'The requested branch is unavailable. Select another branch.'
      }
    }
    if (templateResult) {
      templates.value = templateResult.data.templates
      previews.value = templateResult.data.previews ?? {}
    } else if (templateResult === null && !error.value) {
      error.value = 'Industry templates could not be loaded. Refresh to try again.'
    }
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
  void nextTick(() => {
    editorDialog.value?.showModal()
    editorDialog.value?.querySelector<HTMLElement>('input, select')?.focus()
  })
}

function closeEditor() {
  editorDialog.value?.close()
  editor.value = null
}

function selectBranch(id: number) {
  editor.value = null
  error.value = ''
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
    closeEditor()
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
  <header class="queue-heading">
    <h1>{{ tab === 'categories' ? 'Categories and taxonomy' : 'Organisation structure' }}</h1>
    <div class="button-row">
      <button v-if="canExport" class="secondary" type="button" aria-label="Download branch and department list" @click="download">Export CSV</button>
      <button v-if="manager" class="primary" type="button" @click="open('branch')">Add branch</button>
    </div>
  </header>
  <p v-if="loading" role="status">Loading organisation structure…</p>
  <OrganisationTabs v-if="manager" />
  <p v-if="error && !editor" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <dialog v-if="editor" ref="editorDialog" class="structure-dialog" aria-labelledby="structure-editor-title" @cancel.prevent="!busy && closeEditor()">
  <form class="structure-editor-form" @submit.prevent="save">
    <h2 id="structure-editor-title">{{ editor === 'template' ? 'Apply industry template' : (recordId === null ? 'Add ' : 'Edit ') + editor }}</h2>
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
    <section v-if="editor === 'template' && previews[template]" class="template-preview" tabindex="0" aria-label="Template preview">
      <h3>{{ template }} · {{ branch?.name }}</h3>
      <p>Existing departments are kept. Missing departments and categories will be added.</p>
      <ul>
        <li v-for="item in previews[template]" :key="item.name"><strong>{{ item.name }}</strong> {{ item.categories.join(', ') }}</li>
      </ul>
    </section>
    <div class="button-row">
      <button class="primary" :disabled="busy">{{ editor === 'template' ? 'Apply template' : 'Save' }}</button>
      <button type="button" class="secondary" :disabled="busy" @click="closeEditor">Cancel</button>
    </div>
  </form>
  </dialog>

  <section v-if="!loading" class="panel workspace-surface structure-workspace" aria-label="Branches and services">
    <div v-if="branches.length" class="structure-context">
      <label>Branch
        <select :value="branchId" @change="selectBranch(Number(($event.target as HTMLSelectElement).value))">
          <option v-if="branchId === null" disabled value="">Choose a branch</option>
          <option v-for="item in branches" :key="item.id" :value="item.id">{{ item.name }}{{ item.active ? '' : ' (inactive)' }}</option>
        </select>
      </label>
      <label>Display
        <select v-model="view"><option value="list">List</option><option value="hierarchy">Hierarchy</option></select>
      </label>
      <div v-if="branch" class="structure-branch-meta">
        <strong>{{ branch.code }}</strong>
        <span>{{ branch.timezone }}<template v-if="branch.address"> · {{ branch.address }}</template></span>
      </div>
      <div v-if="branch" class="button-row">
        <button v-if="mayEdit" class="secondary" @click="open('branch', branch)">Edit branch</button>
        <button v-if="manager && templates.length" class="secondary" @click="open('template')">Apply industry template</button>
      </div>
    </div>
    <p v-else class="structure-empty">No branches are available.</p>
    <details v-if="view === 'hierarchy' && branches.length > 1" class="structure-tree">
      <summary>Branch hierarchy</summary>
      <ul class="record-list">
        <li v-for="{ record, depth } in branchRows" :key="record.id" :style="{ paddingInlineStart: Math.min(depth, 4) + 'rem' }">
          <button type="button" class="text-button" :aria-pressed="record.id === branchId" @click="selectBranch(record.id)">{{ record.name }}</button>
          <span v-if="!record.active">Inactive</span>
        </li>
      </ul>
    </details>
    <template v-if="branch">
      <nav class="workspace-segments" aria-label="Branch records">
        <button type="button" :aria-pressed="tab === 'departments'" @click="tab = 'departments'">Departments <span>{{ visibleDepartments.length }}</span></button>
        <button type="button" :aria-pressed="tab === 'categories'" @click="tab = 'categories'">Service categories <span>{{ visibleCategories.length }}</span></button>
      </nav>
      <div :key="tab" class="workspace-reveal">
        <div class="structure-toolbar">
          <label><span class="sr-only">Search {{ tab === 'departments' ? 'departments' : 'service categories' }}</span>
            <input v-model="search" type="search" :placeholder="tab === 'departments' ? 'Find a department' : 'Find a category'">
          </label>
          <button v-if="tab === 'departments' && mayEdit" class="primary" @click="open('department')">Add department</button>
          <button v-if="tab === 'categories' && mayEdit && visibleDepartments.length" class="primary" @click="open('category')">Add category</button>
        </div>
        <p v-if="!total" class="structure-empty">{{ search.trim() ? 'No records match your search.' : tab === 'departments' ? 'No departments are available.' : 'No service categories are available.' }}</p>
        <div v-else-if="showTree && selected" class="department-layout">
          <div ref="tree" role="tree" aria-label="Departments" class="department-tree">
            <button v-for="({record, depth}, index) in treeRows" :key="record.id" type="button" role="treeitem"
              :aria-level="depth + 1" :aria-selected="selected.id === record.id"
              :aria-expanded="parents.has(record.id) ? !collapsed.has(record.id) : undefined"
              :tabindex="selected.id === record.id ? 0 : -1" :style="{ paddingInlineStart: .75 + Math.min(depth, 5) + 'rem' }"
              @keydown="move($event, index)" @click="selectedId = record.id; parents.has(record.id) && toggleNode(record.id)">
              <span aria-hidden="true">{{ parents.has(record.id) ? (collapsed.has(record.id) ? '▸' : '▾') : '·' }}</span>
              {{ record.name }} <small>{{ record.code }}</small>
            </button>
          </div>
          <aside class="department-detail" aria-label="Department details">
            <div class="section-heading"><h2>{{ selected.name }}</h2><span class="queue-status" :class="{ 'structure-active': selected.active }">{{ selected.active ? 'Active' : 'Inactive' }}</span></div>
            <p>{{ branch.name }} · {{ selected.code }}</p>
            <strong>Working hours · {{ branch.timezone }}</strong>
            <p v-if="!selected.hours">No department override.</p>
            <dl v-if="selected.hours || branch.hours">
              <template v-for="(slot, day) in selected.hours || branch.hours" :key="day">
                <dt>{{ days[day as keyof typeof days] }}</dt><dd>{{ slot.opens }}–{{ slot.closes }}</dd>
              </template>
            </dl>
            <p v-else>No branch hours specified.</p>
            <button v-if="mayEdit" class="secondary" @click="open('department', selected)">Edit department<span class="sr-only"> {{ selected.name }}</span></button>
          </aside>
        </div>
        <div v-else-if="tab === 'departments'" class="ui-table-scroll directory-scroll" role="region" tabindex="0" aria-label="Departments">
          <table class="workspace-table">
            <caption class="sr-only">Departments</caption>
            <thead><tr><th scope="col">Department</th><th scope="col">Status</th><th v-if="mayEdit" scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
              <tr v-for="{ record, depth } in matchingDepartments.slice(offset, offset + pageSize)" :key="record.id">
                <td><div :style="{ paddingInlineStart: Math.min(depth, 3) * .5 + 'rem' }"><strong>{{ record.name }}</strong><small>{{ record.code }}</small></div></td>
                <td><span class="queue-status" :class="{ 'structure-active': record.active }">{{ record.active ? 'Active' : 'Inactive' }}</span></td>
                <td v-if="mayEdit"><button class="text-button" @click="open('department', record)">Edit<span class="sr-only"> department {{ record.name }}</span></button></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="ui-table-scroll directory-scroll" role="region" tabindex="0" aria-label="Service categories">
          <table class="workspace-table taxonomy">
            <caption class="sr-only">Service categories</caption>
            <thead><tr><th scope="col">Category</th><th scope="col">Department and service</th><th v-if="mayEdit" scope="col"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
              <tr v-for="item in matchingCategories.slice(offset, offset + pageSize)" :key="item.id">
                <td><strong>{{ item.category }}</strong></td>
                <td>{{ departmentPaths.get(item.department_id) ?? '—' }}<small v-if="departmentNames.get(item.department_id) !== item.service">{{ item.service }}</small></td>
                <td v-if="mayEdit"><button class="text-button" @click="open('category', item)">Edit<span class="sr-only"> category {{ item.category }}</span></button></td>
              </tr>
            </tbody>
          </table>
        </div>
        <footer v-if="total && !showTree" class="structure-pagination">
          <span aria-live="polite">{{ offset + 1 }}–{{ Math.min(offset + pageSize, total) }} of {{ total }}</span>
          <div v-if="pageCount > 1" class="button-row">
            <button type="button" class="secondary" :disabled="page === 1" @click="page--">Previous</button>
            <button type="button" class="secondary" :disabled="page === pageCount" @click="page++">Next</button>
          </div>
        </footer>
      </div>
    </template>
  </section>
</template>

<style scoped>
.structure-dialog {
  width: min(36rem, calc(100% - 1.5rem));
  max-height: min(90dvh, 48rem);
  margin: auto;
  border: 1px solid var(--border);
  border-radius: .875rem;
  background: var(--surface);
  color: inherit;
  box-shadow: var(--staff-dialog-shadow);
}
.structure-dialog::backdrop { background: var(--staff-scrim); }
.structure-editor-form { padding: 1rem; }
.structure-editor-form .button-row {
  position: sticky;
  bottom: 0;
  padding-block: .625rem;
  background: var(--surface);
  border-top: 1px solid var(--border);
}
@media (prefers-reduced-motion: no-preference) {
  .structure-dialog[open] { animation: workspace-appear 170ms var(--motion-ease) both; }
}
.structure-context, .structure-toolbar, .structure-pagination {
  display: flex;
  align-items: end;
  flex-wrap: wrap;
  gap: .625rem;
  padding: .75rem 1rem;
}
.structure-context { align-items: end; background: var(--surface-raised); border-radius: inherit; }
.structure-context label:first-child { flex: 1 1 11rem; max-width: 22rem; }
.structure-context label select { width: 100%; }
.structure-branch-meta { flex: 1 1 9rem; align-self: center; overflow-wrap: anywhere; }
.structure-branch-meta span { display: block; color: var(--muted); font-size: .8125rem; }
.structure-toolbar, .structure-pagination { justify-content: space-between; align-items: center; }
.structure-toolbar input { width: 100%; }
.structure-pagination { border-top: 1px solid var(--border); color: var(--muted); font-size: .8125rem; }
.structure-pagination .secondary { min-height: 2.25rem; }
.structure-tree, .structure-empty { padding: .75rem 1rem; }
.structure-tree summary { cursor: pointer; }
.structure-active { background: var(--accent-soft); color: var(--accent-hover); }
@media (max-width: 480px) {
  .workspace-segments button { padding-inline: .45rem; gap: .25rem; font-size: .8125rem; }
  .structure-context .button-row { width: 100%; }
  .structure-context label:first-child { max-width: none; }
  .structure-toolbar label { flex: 1 1 8rem; }
}
.department-layout { display: grid; gap: 1rem; padding: 1rem; align-items: start; }
.department-tree, .department-detail, .template-preview { min-width: 0; border: 1px solid var(--staff-border); border-radius: .625rem; overflow-wrap: anywhere; }
.department-tree { overflow-y: auto; max-height: 55vh; padding: .25rem; }
.department-tree button { display: flex; align-items: center; gap: .625rem; width: 100%; min-height: 44px; text-align: start; padding: .5rem; background: transparent; color: inherit; }
.department-tree button[aria-selected=true] { color: var(--staff-accent); background: var(--staff-accent-soft); font-weight: 650; }
.department-tree small { margin-inline-start: auto; color: var(--staff-muted); }
.department-detail, .template-preview { padding: 1rem; }
.department-detail dl { display: grid; grid-template-columns: 1fr auto; gap: .5rem; }
.department-detail dd { margin: 0; }
.template-preview { max-height: 15rem; overflow-y: auto; }
.taxonomy th:first-child { width: 40%; }
@media (min-width: 63rem) {
  .department-layout { grid-template-columns: minmax(0, 2fr) minmax(16rem, 1fr); }
}
</style>
