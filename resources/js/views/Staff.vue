<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { api, errorMessage, useSession } from '../session'

type Member = { id: number; name: string; email: string; active: boolean; is_administrator: boolean; invitation_pending: boolean }
type Branch = { id: number; name: string }
type Department = { id: number; branch_id: number; name: string }
type Grant = { id: number; user_id: number; role: string; branch_id: number | null; department_id: number | null; expires_at: string | null; delegated_from_id: number | null }
const session = useSession()
const members = ref<Member[]>([])
const grants = ref<Grant[]>([])
const roles = ref<Record<string, string>>({})
const permissions = ref<Record<string, string[]>>({})
type CustomRole = { name: string; scope: string; permissions: string[] }
const customRoles = ref<Record<string, CustomRole>>({})
const assignablePermissions = ref<Record<string, string[]>>({})
const roleDraft = ref<CustomRole>()
const editingRole = ref('')
const branches = ref<Branch[]>([])
const departments = ref<Department[]>([])
const current = ref<Member | null>(null)
const name = ref('')
const email = ref('')
const role = ref('')
const branch = ref<number | null>(null)
const department = ref<number | null>(null)
const delegating = ref<Grant | null>(null)
const delegateId = ref<number | null>(null)
const expiresAt = ref('')
const loading = ref(true)
const busy = ref(false)
const confirming = ref<() => Promise<void>>()
const confirmation = ref('')
const error = ref('')
const notice = ref('')
const branchDepartments = computed(() => departments.value.filter(item => item.branch_id === branch.value))
const currentGrants = computed(() => grants.value.filter(item => item.user_id === current.value?.id))

function roleLabel(value: string) {
  return customRoles.value[value]?.name ?? value.replaceAll('_', ' ').replace(/^./, first => first.toUpperCase())
}

async function load() {
  const [staff, structure] = await Promise.all([api.get('/api/v1/staff'), api.get('/api/v1/organisation/structure')])
  members.value = staff.data.data
  roles.value = staff.data.roles
  permissions.value = staff.data.permissions
  grants.value = staff.data.grants
  customRoles.value = staff.data.custom_roles
  assignablePermissions.value = staff.data.assignable_permissions
  branches.value = structure.data.branches
  departments.value = structure.data.departments
  current.value = members.value.find(item => item.id === current.value?.id) ?? null
}

onMounted(async () => {
  try {
    await load()
  } catch (failure) {
    error.value = errorMessage(failure, 'Staff administration could not be loaded.')
  } finally {
    loading.value = false
  }
})

async function perform(action: () => Promise<void>, message: string) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await action()
    await load()
    notice.value = message
  } catch (failure) {
    error.value = errorMessage(failure, 'The changes could not be saved.')
  } finally {
    busy.value = false
  }
}

function invite() {
  return perform(async () => {
    await api.post('/api/v1/staff/invitations', { name: name.value, email: email.value })
    name.value = ''
    email.value = ''
  }, 'Invitation sent.')
}

function assign() {
  return perform(async () => {
    await api.post('/api/v1/staff/' + current.value?.id + '/grants', {
      role: role.value, branch_id: branch.value, department_id: department.value,
    })
    role.value = ''
    branch.value = null
    department.value = null
  }, 'Role granted.')
}

async function editRole(key = '') {
  workspace.value = 'roles'
  permissionSearch.value = ''
  permissionModule.value = ''
  if (key) selectedRole.value = key
  editingRole.value = key
  const existing = customRoles.value[key]
  roleDraft.value = existing
    ? { ...existing, permissions: [...existing.permissions] }
    : { name: '', scope: 'department', permissions: [] }
  await nextTick()
  roleNameInput.value?.focus()
}

function saveRole() {
  const draft = roleDraft.value
  if (!draft) return
  return perform(async () => {
    const fields = { name: draft.name, permissions: draft.permissions }
    if (editingRole.value) await api.put('/api/v1/staff/roles/' + editingRole.value, fields)
    else selectedRole.value = (await api.post('/api/v1/staff/roles', { ...fields, scope: draft.scope })).data.key
    roleDraft.value = undefined
  }, 'Custom role saved.')
}

function changeStatus(member: Member) {
  confirmation.value = member.active ? 'Deactivate this account and sign it out of all sessions?' : 'Reactivate this account?'
  confirming.value = () => perform(async () => {
    await api.put('/api/v1/staff/' + member.id + '/status', { active: !member.active })
  }, 'Staff status saved.')
}

function revoke(grant: Grant) {
  confirmation.value = 'Revoke this role grant? Temporary delegations based on it will lose access.'
  confirming.value = () => perform(async () => {
    await api.delete('/api/v1/staff/grants/' + grant.id)
  }, 'Role revoked.')
}

function assignDelegate() {
  return perform(async () => {
    await api.post('/api/v1/staff/grants/' + delegating.value?.id + '/delegations', {
      user_id: delegateId.value, expires_at: new Date(expiresAt.value).toISOString(),
    })
    delegating.value = null
    delegateId.value = null
    expiresAt.value = ''
  }, 'Temporary delegation granted.')
}

async function confirmAction() {
  const action = confirming.value
  confirming.value = undefined
  if (action) await action()
}
const inviteOpen = ref(false)
const workspace = ref<'staff' | 'roles'>('staff')
const staffSearch = ref('')
const statusFilter = ref('')
const page = ref(1)
const pageSize = 10
const roleNameInput = ref<HTMLInputElement>()
const selectedRole = ref('')
const permissionSearch = ref('')
const permissionModule = ref('')
const scopes: Record<string, string> = { installation: 'Organisation', branch: 'Branch', department: 'Department' }
const modules: Record<string, string> = {
  branch: 'Branches', capa: 'Improvement plans', case: 'Cases', department: 'Departments',
  feedback: 'Feedback', organisation: 'Organisation', recognition: 'Recognition',
  report: 'Reports', response: 'Responses', sla: 'Service deadlines', structure: 'Organisation structure', ticket: 'Tickets',
}
const memberStatus = (member: Member) => member.invitation_pending ? 'Invited' : member.active ? 'Active' : 'Inactive'
const visibleMembers = computed(() => {
  const search = staffSearch.value.trim().toLocaleLowerCase()
  return members.value.filter(member => (!statusFilter.value || memberStatus(member) === statusFilter.value)
    && (member.name + ' ' + member.email).toLocaleLowerCase().includes(search))
})
const pageCount = computed(() => Math.max(1, Math.ceil(visibleMembers.value.length / pageSize)))
const pageMembers = computed(() => visibleMembers.value.slice((page.value - 1) * pageSize, page.value * pageSize))
watch([staffSearch, statusFilter], () => { page.value = 1 })
watch(pageCount, count => { page.value = Math.min(page.value, count) })

const activeRole = computed(() => roles.value[selectedRole.value] ? selectedRole.value : Object.keys(roles.value)[0])
const permissionPool = computed(() => roleDraft.value
  ? assignablePermissions.value[roleDraft.value.scope] ?? []
  : permissions.value[activeRole.value] ?? [])
const permissionModules = computed(() => [...new Set(permissionPool.value.map(permission => permission.split('.')[0]))])
const filteredPermissions = computed(() => {
  const search = permissionSearch.value.trim().toLocaleLowerCase()
  return permissionPool.value.filter(permission => {
    const [module] = permission.split('.')
    return (!permissionModule.value || module === permissionModule.value)
      && (permission + ' ' + permissionLabel(permission)).toLocaleLowerCase().includes(search)
  })
})

function permissionLabel(permission: string) {
  const [module, ...action] = permission.split('.')
  return (modules[module] ?? module) + ' · ' + action.join(' ').replaceAll('_', ' ')
}

function showStaff() {
  workspace.value = 'staff'
  roleDraft.value = undefined
}

const detailHeading = ref<HTMLElement>()
async function focusDetail() {
  await nextTick()
  detailHeading.value?.focus()
}

function toggleInvite() {
  inviteOpen.value = !inviteOpen.value
  current.value = null
  if (inviteOpen.value) void focusDetail()
}

function selectMember(member: Member) {
  current.value = member
  inviteOpen.value = false
  delegating.value = null
  confirming.value = undefined
  role.value = ''
  branch.value = null
  department.value = null
  void focusDetail()
}

</script>

<template>
  <header class="queue-heading staff-page-heading">
    <h1>Staff administration</h1>
    <button v-if="workspace === 'staff'" type="button" class="primary" :aria-expanded="inviteOpen"
      @click="toggleInvite">Invite staff</button>
    <button v-else-if="session.staff?.administrator" type="button" class="primary" @click="editRole()">Create role</button>
  </header>
  <nav class="staff-tabs" aria-label="Staff administration views">
    <button type="button" :aria-pressed="workspace === 'staff'" @click="showStaff">Directory</button>
    <button type="button" :aria-pressed="workspace === 'roles'" @click="workspace = 'roles'">Roles and permissions</button>
  </nav>
  <p v-if="loading" role="status">Loading staff…</p>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <div v-if="!loading && workspace === 'staff'" class="staff-workspace" :class="{ 'has-detail': inviteOpen || current }">
    <section class="staff-surface" aria-labelledby="staff-directory">
      <div class="staff-toolbar">
        <div><h2 id="staff-directory">Staff directory</h2><span class="staff-meta">{{ visibleMembers.length }} {{ visibleMembers.length === 1 ? 'person' : 'people' }}</span></div>
        <label><span class="sr-only">Search staff</span><input v-model="staffSearch" type="search" placeholder="Name or email"></label>
        <label><span class="sr-only">Filter by staff status</span><select v-model="statusFilter"><option value="">All statuses</option><option>Active</option><option>Invited</option><option>Inactive</option></select></label>
      </div>
      <p v-if="!visibleMembers.length" class="staff-empty">No staff match these filters.</p>
      <table v-else class="staff-table">
        <thead><tr><th scope="col">Staff member</th><th scope="col">Access</th><th scope="col">Status</th></tr></thead>
        <tbody>
          <tr v-for="member in pageMembers" :key="member.id" :class="{ 'staff-selected': current?.id === member.id }">
            <td>
              <button class="staff-member" type="button" :aria-label="member.name" :aria-pressed="current?.id === member.id" @click="selectMember(member)">
                <span class="directory-avatar" aria-hidden="true">{{ member.name.trim().charAt(0).toUpperCase() }}</span>
                <span><strong>{{ member.name }}</strong><small>{{ member.email }}</small></span>
              </button>
            </td>
            <td>{{ member.is_administrator ? 'Administrator' : 'Staff' }}</td>
            <td><span class="queue-status" :class="'staff-status-' + memberStatus(member).toLowerCase()">{{ memberStatus(member) }}</span></td>
          </tr>
        </tbody>
      </table>
      <div v-if="pageCount > 1" class="staff-pagination" aria-label="Staff directory pages">
        <span>Page {{ page }} of {{ pageCount }}</span>
        <button type="button" class="secondary" :disabled="page === 1" @click="page--">Previous</button>
        <button type="button" class="secondary" :disabled="page === pageCount" @click="page++">Next</button>
      </div>
    </section>
    <form v-if="inviteOpen" class="staff-surface staff-detail" @submit.prevent="invite">
      <div class="section-heading"><h2 ref="detailHeading" tabindex="-1">Invite staff</h2><button type="button" class="text-button" @click="inviteOpen = false">Close</button></div>
      <label>Name <input v-model="name" autocomplete="off" maxlength="255" required></label>
      <label>Work email <input v-model="email" autocomplete="off" type="email" maxlength="255" required></label>
      <button class="primary" :disabled="busy">Send invitation</button>
    </form>

    <section v-if="current" class="staff-surface staff-detail">
      <div class="section-heading"><h2 ref="detailHeading" tabindex="-1">{{ current.name }}</h2><button type="button" class="text-button" @click="current = null">Close</button></div>
    <p>{{ current.email }}</p>
    <button v-if="!current.invitation_pending && !current.is_administrator && current.email !== session.staff?.email" type="button" class="secondary" :disabled="busy" @click="changeStatus(current)">
      {{ current.active ? 'Deactivate account' : 'Activate account' }}
    </button>
    <button v-else-if="current.invitation_pending" class="secondary" type="button" :disabled="busy"
      @click="name = current.name; email = current.email; invite()">Resend invitation</button>
    <h3>Role grants</h3>
    <p v-if="current.is_administrator">Installation administrator access.</p>
    <p v-else-if="!currentGrants.length">No role grants assigned.</p>
    <ul class="record-list">
      <li v-for="grant in currentGrants" :key="grant.id">
        <span>
          {{ roleLabel(grant.role) }}
          · {{ branches.find(item => item.id === grant.branch_id)?.name ?? 'Installation' }}
          <template v-if="grant.department_id"> · {{ departments.find(item => item.id === grant.department_id)?.name }}</template>
          <template v-if="grant.expires_at"> · Expires {{ new Date(grant.expires_at).toLocaleString() }}</template>
        </span>
        <div class="button-row">
          <button v-if="grant.branch_id && !grant.delegated_from_id && (!grant.expires_at || new Date(grant.expires_at) > new Date())" class="text-button" type="button" @click="delegating = grant">Delegate</button>
          <button class="text-button" type="button" :disabled="busy" @click="revoke(grant)">Revoke</button>
        </div>
      </li>
    </ul>

    <form v-if="delegating" @submit.prevent="assignDelegate">
      <h3>Temporary delegation</h3>
      <label>Delegate to
        <select v-model="delegateId" required>
          <option :value="null" disabled>Select an active staff member</option>
          <option v-for="member in visibleMembers.filter(item => item.active && item.id !== current?.id)" :key="member.id" :value="member.id">{{ member.name }}</option>
        </select>
      </label>
      <label>Expires at <input v-model="expiresAt" type="datetime-local" required></label>
      <div class="button-row">
        <button class="primary" :disabled="busy">Grant delegation</button>
        <button class="secondary" type="button" @click="delegating = null">Cancel</button>
      </div>
    </form>

    <form v-else-if="!current.is_administrator" @submit.prevent="assign">
      <h3>Assign role</h3>
      <label>Role
        <select v-model="role" required @change="branch = null; department = null">
          <option value="" disabled>Select a role</option>
          <option v-for="(_, value) in roles" :key="value" :value="value">{{ roleLabel(value) }}</option>
        </select>
      </label>
      <label v-if="role && roles[role] !== 'installation'">Branch
        <select v-model="branch" required @change="department = null">
          <option :value="null" disabled>Select a branch</option>
          <option v-for="item in branches" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <label v-if="roles[role] === 'department'">Department
        <select v-model="department" required>
          <option :value="null" disabled>Select a department</option>
          <option v-for="item in branchDepartments" :key="item.id" :value="item.id">{{ item.name }}</option>
        </select>
      </label>
      <button class="primary" :disabled="busy">Grant role</button>
    </form>

    <div v-if="confirming" class="structure-editor">
      <p>{{ confirmation }}</p>
      <div class="button-row">
        <button class="primary" type="button" @click="confirmAction">Confirm</button>
        <button class="secondary" type="button" @click="confirming = undefined">Cancel</button>
      </div>
    </div>
  </section>
  </div>

  <section v-if="!loading && workspace === 'roles'" class="staff-surface role-workspace" aria-labelledby="custom-roles">
    <header class="staff-toolbar">
      <div><h2 id="custom-roles">Roles and permissions</h2><span class="staff-meta">{{ Object.keys(roles).length }} roles</span></div>
      <label v-if="activeRole && !roleDraft">
        <span class="sr-only">Choose a role</span>
        <select :value="activeRole" @change="selectedRole = ($event.target as HTMLSelectElement).value; permissionModule = ''; permissionSearch = ''">
          <optgroup label="Custom roles" v-if="Object.keys(customRoles).length">
            <option v-for="(definition, key) in customRoles" :key="key" :value="key">{{ definition.name }}</option>
          </optgroup>
          <optgroup label="Built-in roles">
            <template v-for="(_, key) in roles" :key="key"><option v-if="!customRoles[key]" :value="key">{{ roleLabel(key) }}</option></template>
          </optgroup>
        </select>
      </label>
    </header>
    <form v-if="roleDraft" class="role-body" @submit.prevent="saveRole">
      <div class="role-fields">
        <label>Role name <input ref="roleNameInput" v-model="roleDraft.name" maxlength="80" required></label>
        <label>Role scope
          <select v-model="roleDraft.scope" :disabled="Boolean(editingRole)" @change="roleDraft.permissions = []; permissionModule = ''; permissionSearch = ''">
            <option value="installation">Entire organisation</option><option value="branch">One branch</option><option value="department">One department</option>
          </select>
        </label>
      </div>
      <p v-if="editingRole" class="staff-meta">Changes apply to staff already assigned this role.</p>
      <fieldset class="role-fieldset">
        <legend>Permissions <span class="staff-meta">· {{ roleDraft.permissions.length }} selected</span></legend>
        <div class="role-filters">
          <label><span class="sr-only">Search permissions</span><input v-model="permissionSearch" type="search" placeholder="Search"></label>
          <label><span class="sr-only">Filter permission module</span><select v-model="permissionModule"><option value="">All modules</option><option v-for="module in permissionModules" :key="module" :value="module">{{ modules[module] ?? module }}</option></select></label>
        </div>
        <p v-if="!filteredPermissions.length" class="staff-meta">No permissions match these filters.</p>
        <div v-else class="role-permission-options">
          <label v-for="permission in filteredPermissions" :key="permission" class="check-label">
            <input v-model="roleDraft.permissions" type="checkbox" :value="permission">
            {{ permissionLabel(permission) }}
          </label>
        </div>
      </fieldset>
      <div class="button-row role-actions">
        <button class="primary" :disabled="busy || !roleDraft.permissions.length">Save role</button>
        <button type="button" class="secondary" @click="roleDraft = undefined; permissionSearch = ''; permissionModule = ''">Cancel</button>
      </div>
    </form>
    <div v-else-if="activeRole" class="role-body">
      <div class="section-heading">
        <div><h3>{{ roleLabel(activeRole) }}</h3><p class="staff-meta">{{ scopes[roles[activeRole]] }} scope · {{ permissionPool.length }} permissions</p></div>
        <button v-if="customRoles[activeRole] && session.staff?.administrator" type="button" class="secondary" @click="editRole(activeRole)">Edit {{ roleLabel(activeRole) }}</button>
      </div>
      <ul class="role-permission-options role-readonly" tabindex="0" aria-label="Permissions for selected role">
        <li v-for="permission in permissionPool" :key="permission">{{ permissionLabel(permission) }}</li>
      </ul>
    </div>
  </section>
</template>

<style scoped>
.staff-page-heading { margin-bottom: .625rem; }
.staff-tabs { display: flex; gap: .25rem; border-bottom: 1px solid var(--border); margin-bottom: 1rem; }
.staff-tabs button { padding: .65rem .875rem; color: var(--muted); border-bottom: 2px solid transparent; font-weight: 650; }
.staff-tabs button[aria-pressed="true"] { border-color: var(--accent); color: var(--accent); }
.staff-workspace { display: grid; gap: 1rem; align-items: start; }
.staff-surface { min-width: 0; border: 1px solid var(--border); background: var(--surface); border-radius: .875rem; }
.staff-toolbar { display: flex; align-items: center; gap: .625rem; padding: .875rem 1rem; border-bottom: 1px solid var(--border); flex-wrap: wrap; }
.staff-toolbar > div { margin-inline-end: auto; }
.staff-meta { color: var(--muted); font-size: .8125rem; }
.staff-toolbar input { width: min(100%, 16rem); }
.staff-table { width: 100%; text-align: start; border-collapse: collapse; }
.staff-table th, .staff-table td { text-align: start; padding: .55rem 1rem; border-bottom: 1px solid var(--border); }
.staff-table th { background: #f3f7f5; color: var(--muted); font-size: .8125rem; }
.staff-table tr:last-child td { border-bottom: 0; }
.staff-selected { background: var(--accent-soft); }
.staff-member { display: flex; gap: .65rem; align-items: center; text-align: start; overflow-wrap: anywhere; }
.staff-member:hover strong { color: var(--accent); text-decoration: underline; }
.staff-member small { display: block; color: var(--muted); }
.directory-avatar { display: grid; place-items: center; flex: 0 0 2rem; height: 2rem; border-radius: .5rem; background: var(--accent-soft); color: var(--accent); font-weight: 700; }
.staff-status-active { background: var(--accent-soft); color: var(--accent-hover); }
.staff-status-invited { background: #fff5e5; color: #704719; }
.staff-pagination { display: flex; align-items: center; justify-content: flex-end; gap: .5rem; border-top: 1px solid var(--border); padding: .625rem 1rem; }
.staff-empty, .staff-detail, .role-body { padding: 1rem; }
.role-body { display: grid; gap: .75rem; }
.role-body p { margin: .25rem 0 0; }
.role-fields, .role-filters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .625rem; }
.role-fieldset { min-width: 0; }
.role-filters { margin-block: .5rem; }
.role-permission-options { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .35rem .75rem; padding: 0; max-block-size: 16rem; overflow-y: auto; }
.role-permission-options > * { margin: 0; padding: .375rem; overflow-wrap: anywhere; }
.role-readonly li { background: #f3f7f5; border-radius: .375rem; font-size: .875rem; }
.role-actions { border-top: 1px solid var(--border); padding-top: .75rem; }
@media (min-width: 1050px) {
  .staff-workspace.has-detail { grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); }
}
@media (max-width: 1049px) {
  .staff-detail { order: -1; }
}
@media (max-width: 560px) {
  .staff-toolbar > div { flex-basis: 100%; }
  .staff-toolbar label { flex: 1 1 8rem; }
  .staff-table th, .staff-table td { padding-inline: .5rem; }
  .staff-table th:nth-child(2), .staff-table td:nth-child(2) { display: none; }
  .staff-member { gap: .375rem; }
  .directory-avatar { display: none; }
  .role-fields { grid-template-columns: 1fr; }
}
</style>
