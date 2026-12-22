<script setup lang="ts">
import ConfirmDialog from '../components/staff-ui/ConfirmDialog.vue'
import { useStaffDate } from '../staff-display'
import { isAxiosError } from 'axios'
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import StaffRoleOptions from '../components/StaffRoleOptions.vue'
import BulkStaffCreate from './BulkStaffCreate.vue'
import { api, errorMessage, useSession } from '../session'

const formatStaffDate = useStaffDate()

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
const roleNames = ref<Record<string, string>>({})
const editablePermissions = ref<Record<string, string[]>>({})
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
const directoryRoles = computed(() => {
  const labels = new Map<number, Set<string>>()
  for (const grant of grants.value) {
    if (grant.expires_at && new Date(grant.expires_at).getTime() <= Date.now()) continue
    const roles = labels.get(grant.user_id) ?? new Set<string>()
    roles.add(roleLabel(grant.role))
    labels.set(grant.user_id, roles)
  }
  return labels
})
function accessLabel(member: Member) {
  if (member.is_administrator) return 'Administrator'
  const labels = [...(directoryRoles.value.get(member.id) ?? [])]
  return labels.length > 1 ? `${labels[0]} +${labels.length - 1}` : labels[0] ?? 'No role assigned'
}
const currentGrants = computed(() => grants.value.filter(item => item.user_id === current.value?.id))

const builtInRoleLabels: Record<string, string> = {
  system_administrator: 'System administrator',
  organisation_administrator: 'Organisation administrator',
  executive_management: 'Organisation reporting viewer',
  branch_manager: 'Location administrator',
  customer_experience_manager: 'Feedback and case coordinator',
  quality_assurance_manager: 'Quality reviewer',
  department_head: 'Department manager',
  department_supervisor: 'Department supervisor',
  department_executive: 'Department staff',
  response_approver: 'Response approver',
  auditor: 'Location auditor',
}

function roleLabel(value: string) {
  return roleNames.value[value] ?? customRoles.value[value]?.name ?? builtInRoleLabels[value] ?? value.replaceAll('_', ' ').replace(/^./, first => first.toUpperCase())
}

const directoryPath = '/api/v1/staff/directory'
const total = ref(0)
const roleCounts = ref<Record<string, number>>({})
const delegates = ref<Pick<Member, 'id' | 'name'>[]>([])
let pendingDirectory: AbortController | undefined
let debounce: number | undefined

async function load(metadata = true) {
  window.clearTimeout(debounce)
  pendingDirectory?.abort()
  const controller = pendingDirectory = new AbortController()
  const signal = controller.signal
  const [staff, structure] = await Promise.all([
    api.post(directoryPath, {
      page: page.value, status: statusFilter.value, search: staffSearch.value.trim(),
      metadata, selected: current.value?.id ?? createdId.value,
    }, { signal }),
    metadata ? api.get('/api/v1/organisation/structure', { signal, params: { options: 'departments' } }) : undefined,
  ])
  if (signal.aborted) return
  total.value = staff.data.total
  members.value = staff.data.data
  grants.value = staff.data.grants
  if (createdId.value || current.value?.id === staff.data.selected?.id) current.value = staff.data.selected
  if (!structure) return
  roleCounts.value = staff.data.role_counts
  roles.value = staff.data.roles
  permissions.value = staff.data.permissions
  customRoles.value = staff.data.custom_roles
  roleNames.value = staff.data.role_names ?? {}
  editablePermissions.value = staff.data.editable_permissions ?? {}
  assignablePermissions.value = staff.data.assignable_permissions
  branches.value = structure.data.branches
  departments.value = structure.data.departments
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
    if (!error.value) notice.value = message
  } catch (failure) {
    error.value = errorMessage(failure, 'The changes could not be saved.')
  } finally {
    busy.value = false
  }
}

const password = ref('')
const passwordConfirmation = ref('')
const createdId = ref<number | null>(null)

async function createStaff() {
  createdId.value = null
  await perform(async () => {
    const { data } = await api.post<{ id: number }>('/api/v1/staff', {
      name: name.value, email: email.value, password: password.value, password_confirmation: passwordConfirmation.value,
      role: role.value, branch_id: branch.value, department_id: department.value,
    })
    createdId.value = data.id
    closeCreate()
  }, 'Staff account created.')
  const member = current.value?.id === createdId.value ? current.value : null
  createdId.value = null
  if (member) {
    staffSearch.value = ''
    statusFilter.value = ''
    selectMember(member)
  }
}

function assign() {
  return perform(async () => {
    await api.post('/api/v1/staff/' + current.value?.id + '/grants', {
      role: role.value, branch_id: branch.value, department_id: department.value,
    })
    role.value = ''
    branch.value = null
    department.value = null
    assigning.value = false
  }, 'Role granted.')
}

async function editRole(key = '') {
  workspace.value = 'roles'
  deletingRole.value = ''
  permissionSearch.value = ''
  permissionModule.value = ''
  if (key) selectedRole.value = key
  editingRole.value = key
  roleDraft.value = key
    ? { name: roleLabel(key), scope: roles.value[key]!, permissions: [...(permissions.value[key] ?? [])] }
    : { name: '', scope: 'department', permissions: [] }
  await nextTick()
  roleNameInput.value?.focus()
}

async function duplicateRole(key: string) {
  await editRole()
  const draft = roleDraft.value
  const scope = roles.value[key]
  if (!draft || !scope) return
  const allowed = assignablePermissions.value[scope] ?? []
  draft.name = roleLabel(key).slice(0, 75) + ' copy'
  draft.scope = scope
  draft.permissions = (permissions.value[key] ?? []).filter(permission => allowed.includes(permission))
}

function selectRole(key: string) {
  selectedRole.value = key
  deletingRole.value = ''
  permissionModule.value = ''
  permissionSearch.value = ''
}

function saveRole() {
  const draft = roleDraft.value
  if (!draft || busy.value || !draft.name.trim() || !draft.permissions.length) return
  return perform(async () => {
    const fields = { name: draft.name.trim(), permissions: draft.permissions }
    if (editingRole.value) await api.put('/api/v1/staff/roles/' + editingRole.value, fields)
    else selectedRole.value = (await api.post('/api/v1/staff/roles', { ...fields, scope: draft.scope })).data.key
    roleDraft.value = undefined
  }, editingRole.value && !customRoles.value[editingRole.value] ? 'Built-in role updated.' : 'Custom role saved.')
}

const bulkOpen = ref(false)
const deletingRole = ref('')
const activeRoleGrants = computed(() => roleCounts.value[activeRole.value] ?? 0)

async function openDelegation(grant: Grant) {
  const member = current.value
  try {
    const { data } = await api.post(directoryPath, { page: 1, delegates: true })
    if (current.value !== member) return
    delegates.value = data.data
    delegating.value = grant
  } catch (failure) {
    error.value = errorMessage(failure, 'Delegate choices could not be loaded.')
  }
}

async function bulkCreated(count: number) {
  bulkOpen.value = false
  staffSearch.value = ''
  statusFilter.value = ''
  page.value = 1
  await perform(async () => {}, `${count} staff ${count === 1 ? 'account' : 'accounts'} created.`)
}

function deleteRole() {
  const key = deletingRole.value
  if (!key) return
  return perform(async () => {
    try {
      await api.delete('/api/v1/staff/roles/' + key)
    } catch (failure) {
      if (isAxiosError(failure) && failure.response?.status === 409) {
        await load()
        error.value = 'Revoke active grants for this role before deleting it.'
        deletingRole.value = ''
        return
      }
      throw failure
    }
    deletingRole.value = ''
    selectedRole.value = ''
  }, customRoles.value[key] ? 'Custom role deleted.' : 'Built-in role retired.')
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
const createOpen = ref(false)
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
const pageCount = computed(() => Math.max(1, Math.ceil(total.value / pageSize)))
const pageMembers = members
function scheduleDirectory(delay: number) {
  window.clearTimeout(debounce)
  pendingDirectory?.abort()
  debounce = window.setTimeout(async () => {
    try { await load(false) } catch (failure) {
      if (!isAxiosError(failure) || failure.code !== 'ERR_CANCELED') error.value = errorMessage(failure, 'Directory could not be loaded.')
    }
  }, delay)
}
watch([staffSearch, statusFilter], () => {
  page.value = 1
  if (busy.value) return
  scheduleDirectory(250)
})
watch(page, () => { if (!busy.value) scheduleDirectory(0) })
onUnmounted(() => {
  window.clearTimeout(debounce)
  pendingDirectory?.abort()
})
watch(pageCount, count => { page.value = Math.min(page.value, count) })

const activeRole = computed(() => roles.value[selectedRole.value] ? selectedRole.value : Object.keys(customRoles.value)[0] ?? Object.keys(roles.value)[0])
const roleGroups = computed(() => {
  const keys = Object.keys(roles.value)
  return [
    { label: 'Custom roles', keys: keys.filter(key => Boolean(customRoles.value[key])) },
    { label: 'Built-in roles', keys: keys.filter(key => !customRoles.value[key]) },
  ]
})
const permissionPool = computed(() => roleDraft.value
  ? (editingRole.value ? editablePermissions.value[editingRole.value] : assignablePermissions.value[roleDraft.value.scope]) ?? []
  : permissions.value[activeRole.value] ?? [])
const permissionModules = computed(() => {
  const keys = new Set(permissionPool.value.map(permission => permission.split('.')[0]))
  if (roleDraft.value?.scope === 'department') keys.add('case')
  return [...keys].sort()
})
const actions = ['View', 'Create', 'Edit', 'Assign', 'Approve', 'Export', 'Configure', 'Other']
const actionGroups: Record<string, string> = {
  view: 'View', read: 'View', create: 'Create', edit: 'Edit', update: 'Edit', manage: 'Configure',
  assign: 'Assign', approve: 'Approve', verify: 'Approve', export: 'Export', configure: 'Configure',
}
const permissionMatrix = computed(() => permissionModules.value.map(module => ({
  module,
  cells: actions.map(group => permissionPool.value.filter(permission => {
    const [owner, action = ''] = permission.split('.')
    return owner === module && (actionGroups[action.split('_')[0]!] ?? 'Other') === group
  })),
})))
const filteredPermissions = computed(() => {
  const search = permissionSearch.value.trim().toLocaleLowerCase()
  return permissionPool.value.filter(permission => {
    const [module] = permission.split('.')
    return (!permissionModule.value || module === permissionModule.value)
      && (permission + ' ' + permissionLabel(permission)).toLocaleLowerCase().includes(search)
  })
})

const editorGroups = computed(() => permissionModules.value.map(key => ({
  key,
  title: modules[key] ?? key,
  permissions: filteredPermissions.value.filter(permission => permission.startsWith(key + '.')),
  unavailable: key === 'case' && roleDraft.value?.scope === 'department',
})).filter(group => group.permissions.length || (group.unavailable
  && (!permissionModule.value || permissionModule.value === 'case')
  && 'cases case.view case.manage'.includes(permissionSearch.value.trim().toLowerCase()))))

function changeScope() {
  if (!roleDraft.value || editingRole.value) return
  roleDraft.value.permissions = []
  permissionSearch.value = ''
  permissionModule.value = ''
  error.value = ''
}

function permissionLabel(permission: string) {
  const [module, ...action] = permission.split('.')
  return (modules[module] ?? module) + ' · ' + action.join(' ').replaceAll('_', ' ')
}

const profileDraft = ref<{ name: string; email: string }>()
const assigning = ref(false)
function canEdit(member: Member) {
  return !member.is_administrator && !member.invitation_pending && member.email !== session.staff?.email
}
function canReset(member: Member) {
  return session.staff?.administrator && member.active && canEdit(member)
}
const canEditCurrent = computed(() => current.value !== null && canEdit(current.value))
const resetDraft = ref<{ password: string; password_confirmation: string }>()
const firstEditField = ref<HTMLInputElement>()
const firstResetField = ref<HTMLInputElement>()

async function openProfileAction(member: Member, action: 'edit' | 'reset') {
  selectMember(member)
  if (action === 'edit') profileDraft.value = { name: member.name, email: member.email }
  else resetDraft.value = { password: '', password_confirmation: '' }
  await nextTick()
  const field = action === 'edit' ? firstEditField : firstResetField
  field.value?.focus()
}

function resetStaffPassword() {
  if (!current.value || !resetDraft.value) return
  const id = current.value.id
  return perform(async () => {
    await api.put('/api/v1/staff/' + id + '/password', resetDraft.value)
    resetDraft.value = undefined
    await focusDetail()
  }, 'Staff password reset. Share the new password privately.')
}

const directoryHeading = ref<HTMLElement>()

function saveProfile() {
  if (!current.value || !profileDraft.value) return
  const id = current.value.id
  const fields = profileDraft.value
  return perform(async () => {
    await api.put('/api/v1/staff/' + id, fields)
    profileDraft.value = undefined
    await focusDetail()
  }, 'Staff profile updated.')
}

async function backToDirectory() {
  showStaff()
  await nextTick()
  directoryHeading.value?.focus()
}

function showStaff() {
  current.value = null
  resetDraft.value = undefined
  confirming.value = undefined
  profileDraft.value = undefined
  workspace.value = 'staff'
  roleDraft.value = undefined
}

const detailHeading = ref<HTMLElement>()
const createButton = ref<HTMLButtonElement>()
async function focusDetail() {
  await nextTick()
  detailHeading.value?.focus()
}

function closeCreate() {
  createOpen.value = false
  password.value = ''
  passwordConfirmation.value = ''
}

async function cancelCreate() {
  closeCreate()
  error.value = ''
  await nextTick()
  createButton.value?.focus()
}

function openCreate(member?: Member) {
  name.value = member?.name ?? ''
  email.value = member?.email ?? ''
  role.value = ''
  branch.value = null
  department.value = null
  error.value = ''
  notice.value = ''
  closeCreate()
  current.value = null
  createOpen.value = true
  void focusDetail()
}

function selectMember(member: Member) {
  current.value = member
  resetDraft.value = undefined
  assigning.value = false
  profileDraft.value = undefined
  closeCreate()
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
    <div v-if="roleDraft"><h1>{{ editingRole ? 'Edit role' : 'Custom role' }}</h1><p class="staff-page-description">Choose what this role can do and where it applies.</p></div>
    <div v-else><h1>Staff administration</h1><p class="staff-page-description">Manage people, access and status.</p></div>
    <div v-if="workspace === 'staff' && !createOpen && !bulkOpen && !current" class="button-row">
      <button type="button" class="secondary" :disabled="loading" @click="bulkOpen = true; error = ''; notice = ''">Bulk create staff</button>
      <button ref="createButton" type="button" class="primary" @click="openCreate()">Create staff</button>
    </div>
    <div v-else-if="roleDraft" class="button-row">
      <button type="button" class="secondary" :disabled="busy" @click="roleDraft = undefined; error = ''">Cancel</button>
      <button form="role-editor" class="primary" :disabled="busy || !roleDraft.name.trim() || !roleDraft.permissions.length">Save role</button>
    </div>
    <button v-else-if="workspace === 'roles' && session.staff?.administrator" type="button" class="primary" @click="editRole()">Create role</button>
  </header>
  <nav v-if="!createOpen && !bulkOpen && !roleDraft" class="staff-tabs" aria-label="Staff administration views">
    <button type="button" :aria-pressed="workspace === 'staff'" @click="showStaff">Directory</button>
    <button type="button" :aria-pressed="workspace === 'roles'" @click="workspace = 'roles'; current = null; resetDraft = undefined; closeCreate()">Roles and permissions</button>
  </nav>
  <p v-if="loading" role="status">Loading staff…</p>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

    <BulkStaffCreate v-if="bulkOpen" :roles="roles" :branches="branches" :departments="departments" :role-label="roleLabel" :custom-roles="customRoles"
      @close="bulkOpen = false" @created="bulkCreated" />
    <form v-else-if="createOpen" class="staff-surface staff-create workspace-reveal" @submit.prevent="createStaff">
      <div class="staff-create-heading">
        <h2 ref="detailHeading" tabindex="-1">Create staff account</h2>
        <p>Set sign-in credentials and choose what this person can access.</p>
      </div>
      <fieldset class="staff-create-fields">
        <legend>Account details</legend>
        <label>Name <input v-model="name" autocomplete="off" maxlength="255" required></label>
        <label>Work email <input v-model="email" autocomplete="off" type="email" maxlength="255" required></label>
        <label>Initial password <input v-model="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <label>Confirm initial password <input v-model="passwordConfirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        <p class="staff-meta">Share the initial password privately. Staff can change it after sign-in.</p>
      </fieldset>
      <fieldset class="staff-create-fields">
        <legend>Role and scope</legend>
        <label>Role
          <select v-model="role" required @change="branch = null; department = null">
            <option value="" disabled>Select a role</option>
            <StaffRoleOptions :roles="roles" :custom-roles="customRoles" :role-label="roleLabel" />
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
      </fieldset>
      <div class="staff-create-actions">
        <button type="button" class="secondary" :disabled="busy" @click="cancelCreate">Cancel</button>
        <button class="primary" :disabled="busy">{{ busy ? 'Creating account…' : 'Create account' }}</button>
      </div>
    </form>

  <div v-else-if="!loading && workspace === 'staff'" class="staff-workspace" :class="{ managing: current }">
    <section class="staff-surface directory-list workspace-reveal" aria-labelledby="staff-directory">
      <div class="staff-toolbar">
        <div><h2 id="staff-directory" ref="directoryHeading" tabindex="-1">Staff directory</h2><span class="staff-meta">{{ total }} {{ total === 1 ? 'person' : 'people' }}</span></div>
        <label><span class="sr-only">Search staff</span><input v-model="staffSearch" :disabled="busy" maxlength="254" type="search" placeholder="Name or email"></label>
        <label><span class="sr-only">Filter by staff status</span><select v-model="statusFilter" :disabled="busy"><option value="">All statuses</option><option>Active</option><option>Invited</option><option>Inactive</option></select></label>
      </div>
      <p v-if="!total" class="staff-empty">No staff match these filters.</p>
      <div v-else class="ui-table-scroll directory-scroll" role="region" tabindex="0" aria-label="Staff access and status">
        <table class="staff-table">
          <thead><tr><th scope="col">Staff member</th><th scope="col">Access</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
          <tbody>
            <tr v-for="member in pageMembers" :class="{ 'staff-selected': current?.id === member.id }" :key="member.id">
              <td>
                <button class="staff-member" type="button" :aria-label="member.name" @click="selectMember(member)">
                  <span class="directory-avatar" aria-hidden="true">{{ member.name.trim().charAt(0).toUpperCase() }}</span>
                  <span><strong>{{ member.name }}</strong><small>{{ member.email }}</small></span>
                </button>
              </td>
              <td>{{ accessLabel(member) }}</td>
              <td><span class="queue-status" :class="'staff-status-' + memberStatus(member).toLowerCase()">{{ memberStatus(member) }}</span></td>
              <td class="staff-row-action"><div class="button-row">
                <button v-if="canEdit(member)" class="text-button" type="button" :aria-label="'Edit ' + member.name" @click="openProfileAction(member, 'edit')">Edit</button>
                <button v-if="canReset(member)" class="text-button" type="button" :aria-label="'Reset password for ' + member.name" @click="openProfileAction(member, 'reset')">Reset password</button>
                <button class="secondary" type="button" :aria-label="'Manage ' + member.name" @click="selectMember(member)">Manage</button>
              </div></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="pageCount > 1" class="staff-pagination" aria-label="Staff directory pages">
        <span>Page {{ page }} of {{ pageCount }}</span>
        <button type="button" class="secondary" :disabled="busy || page === 1" @click="page--">Previous</button>
        <button type="button" class="secondary" :disabled="busy || page === pageCount" @click="page++">Next</button>
      </div>
    </section>
    <section v-if="current" class="staff-surface staff-detail workspace-reveal" aria-labelledby="staff-profile-heading">
      <button type="button" class="text-button staff-back" @click="backToDirectory">← Back to directory</button>
      <header class="staff-profile-header">
        <div class="staff-member">
          <span class="directory-avatar" aria-hidden="true">{{ current.name.trim().charAt(0).toUpperCase() }}</span>
          <div><h2 id="staff-profile-heading" ref="detailHeading" tabindex="-1">{{ current.name }}</h2><span>{{ current.email }}</span></div>
        </div>
        <span class="queue-status" :class="'staff-status-' + memberStatus(current).toLowerCase()">{{ memberStatus(current) }}</span>
        <div class="button-row">
          <template v-if="canEditCurrent">
            <button type="button" class="secondary" :disabled="busy" @click="openProfileAction(current, 'edit')">Edit profile</button>
            <button v-if="canReset(current)" type="button" class="secondary" :disabled="busy" @click="openProfileAction(current, 'reset')">Reset password</button>
            <button type="button" class="secondary" :disabled="busy" @click="changeStatus(current)">{{ current.active ? 'Deactivate account' : 'Reactivate account' }}</button>
          </template>
          <button v-else-if="current.invitation_pending" class="secondary" type="button" :disabled="busy" @click="openCreate(current)">Set up pending account</button>
        </div>
      </header>
      <p v-if="!canEditCurrent" class="staff-meta">
        {{ current.is_administrator ? 'Installation administrator accounts are protected from status changes.'
          : current.invitation_pending ? 'Complete account setup before changing its status.'
          : 'You cannot deactivate your own account.' }}
      </p>
      <form v-if="profileDraft" class="staff-profile-form workspace-reveal" @submit.prevent="saveProfile">
        <h3>Edit account details</h3>
        <div class="role-fields">
          <label>Name <input ref="firstEditField" v-model="profileDraft.name" autocomplete="off" maxlength="255" required></label>
          <label>Work email <input v-model="profileDraft.email" type="email" autocomplete="off" maxlength="255" required></label>
        </div>
        <p v-if="profileDraft.email.trim().toLowerCase() !== current.email" class="staff-meta">Changing the sign-in email signs this person out and invalidates existing password reset links.</p>
        <div class="button-row">
          <button class="primary" :disabled="busy">Save profile</button>
          <button type="button" class="secondary" :disabled="busy" @click="profileDraft = undefined">Cancel edit</button>
        </div>
      </form>
      <form v-if="resetDraft" class="staff-profile-form workspace-reveal" @submit.prevent="resetStaffPassword">
        <h3>Reset password for {{ current.name }}</h3>
        <p class="staff-meta">This signs the staff member out. Share the new password privately.</p>
        <div class="role-fields">
          <label>New password <input ref="firstResetField" v-model="resetDraft.password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
          <label>Confirm new password <input v-model="resetDraft.password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
        </div>
        <div class="button-row">
          <button class="primary" :disabled="busy">Save new password</button>
          <button type="button" class="secondary" :disabled="busy" @click="resetDraft = undefined; focusDetail()">Cancel reset</button>
        </div>
      </form>
      <div v-if="confirming" class="staff-profile-form workspace-reveal" role="group" aria-label="Confirm staff action">
        <p>{{ confirmation }}</p>
        <div class="button-row">
          <button class="primary" type="button" @click="confirmAction">Confirm</button>
          <button class="secondary" type="button" @click="confirming = undefined">Cancel</button>
        </div>
      </div>
      <div class="section-heading staff-grants-heading">
        <h3>Role grants</h3>
        <button v-if="!current.is_administrator && !assigning" type="button" class="secondary" @click="assigning = true; delegating = null">Assign role</button>
      </div>
    <p v-if="current.is_administrator">Installation administrator access.</p>
    <p v-else-if="!currentGrants.length">No role grants assigned.</p>
    <ul class="record-list">
      <li v-for="grant in currentGrants" :key="grant.id">
        <span>
          {{ roleLabel(grant.role) }}
          · {{ branches.find(item => item.id === grant.branch_id)?.name ?? 'Installation' }}
          <template v-if="grant.department_id"> · {{ departments.find(item => item.id === grant.department_id)?.name }}</template>
          <template v-if="grant.expires_at"> · Expires {{ formatStaffDate(grant.expires_at) }}</template>
        </span>
        <div class="button-row">
          <button v-if="grant.branch_id && !grant.delegated_from_id && (!grant.expires_at || new Date(grant.expires_at) > new Date())" class="text-button" type="button" @click="openDelegation(grant)">Delegate</button>
          <button class="text-button" type="button" :disabled="busy" @click="revoke(grant)">Revoke</button>
        </div>
      </li>
    </ul>

    <form v-if="delegating" @submit.prevent="assignDelegate">
      <h3>Temporary delegation</h3>
      <label>Delegate to
        <select v-model="delegateId" required>
          <option :value="null" disabled>Select an active staff member</option>
          <option v-for="member in delegates.filter(item => item.id !== current?.id)" :key="member.id" :value="member.id">{{ member.name }}</option>
        </select>
      </label>
      <label>Expires at <input v-model="expiresAt" type="datetime-local" required></label>
      <div class="button-row">
        <button class="primary" :disabled="busy">Grant delegation</button>
        <button class="secondary" type="button" @click="delegating = null">Cancel</button>
      </div>
    </form>

    <form v-else-if="assigning && !current.is_administrator" class="staff-profile-form workspace-reveal" @submit.prevent="assign">
      <h3>Assign role</h3>
      <label>Role
        <select v-model="role" required @change="branch = null; department = null">
          <option value="" disabled>Select a role</option>
          <StaffRoleOptions :roles="roles" :custom-roles="customRoles" :role-label="roleLabel" />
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
      <div class="button-row"><button class="primary" :disabled="busy">Grant role</button><button type="button" class="secondary" @click="assigning = false">Cancel assignment</button></div>
    </form>

  </section>
  </div>

  <section v-if="!loading && workspace === 'roles'" class="staff-surface role-workspace" aria-labelledby="custom-roles">
    <header :class="roleDraft ? 'sr-only' : 'staff-toolbar'">
      <div><h2 id="custom-roles">Roles and permissions</h2><span class="staff-meta">{{ Object.keys(roles).length }} roles</span></div>
    </header>
    <form v-if="roleDraft" id="role-editor" class="role-body" :inert="busy" @submit.prevent="saveRole">
      <div class="role-fields">
        <label>Role name <input ref="roleNameInput" v-model="roleDraft.name" placeholder="Role name" maxlength="80" required></label>
        <label>Role scope
          <select v-model="roleDraft.scope" :disabled="Boolean(editingRole)" @change="changeScope">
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
        <p v-if="!editorGroups.length" class="staff-meta">No permissions match these filters.</p>
        <div v-else class="role-matrix-scroll editable-matrix" tabindex="0" role="region" aria-label="Editable permissions">
          <div class="permission-row permission-head" aria-hidden="true">
            <span>Area</span><span>{{ scopes[roleDraft.scope] }} permissions</span>
          </div>
          <div v-for="group in editorGroups" :key="group.key" class="permission-row" role="group" :aria-label="group.title">
            <strong>{{ group.title }}</strong>
            <span v-if="group.unavailable" class="staff-meta">Not available at department scope</span>
            <div v-else class="permission-options">
              <label v-for="permission in group.permissions" :key="permission" class="check-label">
                <input v-model="roleDraft.permissions" type="checkbox" :value="permission" :aria-label="permissionLabel(permission)">
                {{ permission.split('.').slice(1).join(' ').replaceAll('_', ' ') }}
              </label>
            </div>
          </div>
        </div>
        <p v-if="roleDraft.scope === 'department'" class="role-guidance">Case permissions require branch or organisation scope.</p>
        <p v-if="!editingRole" class="staff-meta">Changing scope clears all selected permissions.</p>
      </fieldset>
    </form>
    <div v-else-if="activeRole" class="role-browser">
      <nav aria-label="Roles" class="role-picker">
        <section v-for="group in roleGroups" :key="group.label" class="role-picker-group" :aria-label="group.label">
          <h3>{{ group.label }} <span class="staff-meta">{{ group.keys.length }}</span></h3>
          <p v-if="!group.keys.length" class="staff-meta">Create a role or duplicate a built-in role to get started.</p>
          <button v-for="key in group.keys" :key="key" type="button" :aria-pressed="activeRole === key" @click="selectRole(key)">
            {{ roleLabel(key) }}
          </button>
        </section>
      </nav>
      <div class="role-body">
        <div class="role-summary">
          <div>
            <p class="role-kind">{{ customRoles[activeRole] ? 'Custom role' : activeRole === 'system_administrator' ? 'Built-in role · Protected' : 'Built-in role' }}</p>
            <h3>{{ roleLabel(activeRole) }}</h3>
            <p class="staff-meta">{{ scopes[roles[activeRole]] }} scope · {{ permissionPool.length }} {{ permissionPool.length === 1 ? 'permission' : 'permissions' }}</p>
          </div>
          <div v-if="session.staff?.administrator" class="button-row">
            <template v-if="activeRole !== 'system_administrator'">
              <button type="button" class="secondary" :disabled="busy" @click="editRole(activeRole)">Edit {{ roleLabel(activeRole) }}</button>
              <button type="button" class="secondary role-delete" :disabled="busy || activeRoleGrants > 0"
                :aria-describedby="activeRoleGrants ? 'role-deletion-blocker' : undefined" @click="deletingRole = activeRole">{{ customRoles[activeRole] ? 'Delete role' : 'Retire role' }}</button>
            </template>
            <button v-if="!customRoles[activeRole]" type="button" class="secondary" @click="duplicateRole(activeRole)">Duplicate as custom role</button>
          </div>
        </div>
        <p v-if="activeRole === 'system_administrator'" class="role-guidance">System administrator is protected. You can duplicate its assignable permissions to create a custom role.</p>
        <p v-else-if="!session.staff?.administrator" class="role-guidance">An installation administrator can edit or delete this role.</p>
        <p v-else-if="activeRoleGrants" id="role-deletion-blocker" class="role-guidance">
          Revoke this role’s {{ activeRoleGrants }} active {{ activeRoleGrants === 1 ? 'grant' : 'grants' }} in the staff directory before removing it. To move an assignment, grant the replacement role first.
        </p>
        <ConfirmDialog v-if="deletingRole === activeRole" title="Confirm role change" :error="error" :busy="busy"
          :confirm-label="customRoles[activeRole] ? 'Confirm deletion' : 'Confirm retirement'"
          :blocked-reason="activeRoleGrants > 0 ? 'Revoke active grants before removing the role.' : undefined"
          @dismiss="deletingRole = ''" @confirm="deleteRole">
          <div role="group" aria-label="Confirm role deletion">
            <strong>{{ customRoles[activeRole] ? 'Delete' : 'Retire' }} {{ roleLabel(activeRole) }}?</strong>
            <p>This permanently removes the role from the list of available roles.</p>
          </div>
        </ConfirmDialog>
      <div class="role-matrix-scroll" role="region" tabindex="0" aria-label="Permission matrix scroll area">
        <table aria-label="Permissions for selected role">
          <thead><tr><th scope="col">Module</th><th v-for="action in actions" :key="action" scope="col">{{ action }}</th></tr></thead>
          <tbody>
            <tr v-for="row in permissionMatrix" :key="row.module">
              <th scope="row">{{ modules[row.module] ?? row.module }}</th>
              <td v-for="(cell, index) in row.cells" :key="actions[index]">
                <span v-if="!cell.length">—</span>
                <span v-for="permission in cell" :key="permission" class="role-matrix-permission">{{ permission.split('.').slice(1).join(' ').replaceAll('_', ' ') }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.staff-create { max-width: 53rem; margin-inline: auto; gap: 0; box-shadow: var(--card-shadow); }
.staff-create-heading, .staff-create-fields, .staff-create-actions { padding: 1rem clamp(1rem, 3vw, 1.5rem); }
.staff-create-heading { background: var(--surface-raised); border-radius: .875rem .875rem 0 0; }
.staff-create-heading h2 { font-size: 1.25rem; }
.staff-create-heading p, .staff-create-fields p { margin: .25rem 0 0; color: var(--muted); }
.staff-create-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; margin: 0; min-width: 0; }
.staff-create-fields legend { float: left; grid-column: 1 / -1; padding: 0; font-weight: 720; width: 100%; }
.staff-create-fields p, .staff-create-fields label:only-of-type { grid-column: 1 / -1; }
.staff-create-fields + .staff-create-fields, .staff-create-actions { border-top: 1px solid var(--border); }
.staff-create-actions { display: flex; justify-content: flex-end; gap: .625rem; }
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
.staff-table tbody tr:focus-within { background: var(--accent-soft); }
.role-picker button { min-height: 2.75rem; overflow-wrap: anywhere; }
.staff-table { width: 100%; text-align: start; border-collapse: collapse; }
.staff-table th, .staff-table td { text-align: start; padding: .55rem 1rem; border-bottom: 1px solid var(--border); }
.staff-table th { background: var(--staff-canvas); color: var(--muted); font-size: .8125rem; }
.staff-table tr:last-child td { border-bottom: 0; }
.staff-member { display: flex; gap: .65rem; align-items: center; text-align: start; overflow-wrap: anywhere; }
.staff-member:hover strong { color: var(--accent); text-decoration: underline; }
.staff-member small { display: block; color: var(--muted); }
.directory-avatar { display: grid; place-items: center; flex: 0 0 2rem; height: 2rem; border-radius: .5rem; background: var(--accent-soft); color: var(--accent); font-weight: 700; }
.staff-status-active { background: var(--accent-soft); color: var(--accent-hover); }
.staff-status-invited { background: var(--staff-warning-soft); color: var(--staff-warning-text); }
.staff-pagination { display: flex; align-items: center; justify-content: flex-end; gap: .5rem; border-top: 1px solid var(--border); padding: .625rem 1rem; }
.staff-empty, .staff-detail, .role-body { padding: 1rem; }
.role-body { display: grid; align-content: start; gap: .75rem; }
.role-body p { margin: .25rem 0 0; }
.role-fields, .role-filters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .625rem; }
.role-fieldset { min-width: 0; }
.role-filters { margin-block: .5rem; }
.role-browser { display: grid; grid-template-columns: minmax(10rem, 14rem) minmax(0, 1fr); }
.role-picker { display: grid; align-content: start; border-inline-end: 1px solid var(--border); }
.role-picker-group h3 { display: flex; justify-content: space-between; gap: .5rem; padding: .65rem .7rem; background: var(--surface-raised); margin: 0; font-size: .875rem; }
.role-picker-group > p { padding: .5rem .7rem; margin: 0; }
.role-picker-group button { width: 100%; }
.role-summary { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: .75rem; }
.role-summary h3 { margin: .25rem 0; overflow-wrap: anywhere; }
.role-body .role-kind { display: inline-block; padding: .15rem .5rem; border-radius: .375rem; background: var(--accent-soft); color: var(--accent-hover); font-size: .75rem; font-weight: 650; }
.role-body .role-guidance { padding: .5rem .75rem; font-size: .875rem; border-radius: .5rem; background: var(--surface-raised); }
.role-delete { color: var(--staff-danger); }
.role-picker button { text-align: start; padding: .7rem; border: 0; border-radius: 0; border-block-end: 1px solid var(--border); }
.role-picker button[aria-pressed="true"] { background: var(--accent-soft); color: var(--accent-hover); }
.role-matrix-scroll { overflow: auto; }
.role-matrix-scroll table { width: 100%; border-collapse: collapse; }
.role-matrix-scroll :is(th, td) { padding: .625rem; border-block-end: 1px solid var(--border); text-align: start; }
.role-matrix-permission { display: block; }
@media (max-width: 48rem) {
  .role-browser { grid-template-columns: minmax(0, 1fr); }
  .role-picker { border-inline-end: 0; border-block-end: 1px solid var(--border); grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
.staff-detail { display: grid; gap: .875rem; }
.staff-back { justify-self: start; }
.staff-profile-header { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
.staff-profile-header .button-row { margin-inline-start: auto; }
.staff-profile-header h2 { margin: 0; }
.staff-profile-form { margin: 0; border: 1px solid var(--border); padding: .875rem; border-radius: .625rem; background: var(--surface-raised); }
.staff-profile-form p { margin: 0; }
.staff-grants-heading { padding-top: .875rem; border-top: 1px solid var(--border); }
.staff-row-action { width: 1%; white-space: nowrap; }
.staff-row-action .button-row { flex-wrap: nowrap; justify-content: flex-end; }
@media (prefers-reduced-motion: no-preference) {
  .staff-table tbody tr, .staff-tabs button { transition: background-color 150ms ease, color 150ms ease; }
}
.staff-table tbody tr:hover, .staff-table tbody tr:focus-within { background: var(--surface-raised); }
@media (max-width: 560px) {
  .staff-toolbar > div { flex-basis: 100%; }
  .staff-toolbar label { flex: 1 1 8rem; }
  .staff-table th, .staff-table td { padding-inline: .5rem; }
  .staff-member { gap: .375rem; }
  .staff-row-action .button-row { align-items: flex-end; flex-direction: column; gap: .3rem; }
  .staff-profile-header .button-row { margin-inline-start: 0; flex-basis: 100%; }
  .directory-avatar { display: none; }
  .role-fields, .staff-create-fields { grid-template-columns: 1fr; }
}

.staff-workspace > section { min-width: 0; overflow-wrap: anywhere; }
.managing .directory-list { display: none; }
.staff-table .staff-selected { background: var(--accent-soft); }
.role-matrix-scroll { max-height: 55vh; isolation: isolate; }
.role-matrix-scroll th { position: sticky; background: var(--staff-canvas); z-index: 1; }
.role-matrix-scroll thead th { top: 0; }
.role-matrix-scroll th:first-child { inset-inline-start: 0; }
.role-matrix-scroll thead th:first-child { z-index: 2; }
@media (min-width: 76rem) {
  .managing { grid-template-columns: minmax(0, 1.8fr) minmax(21rem, 1fr); }
  .managing .directory-list { display: block; overflow-x: auto; }
  .managing .staff-table :is(th, td) { padding: .5rem; }
  .managing .staff-row-action .text-button { display: none; }
  .managing .staff-profile-header .button-row { margin-inline-start: 0; }
  .managing .staff-detail .role-fields { grid-template-columns: 1fr; }
}
#role-editor .role-fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
#role-editor :is(.role-fields, .role-filters) > label { min-width: 0; }
#role-editor :is(input, select) { max-width: 100%; }
.editable-matrix { border: 1px solid var(--staff-border); border-radius: .6rem; scroll-padding-top: 3rem; }
.permission-row { display: grid; grid-template-columns: minmax(8rem, 21%) minmax(0, 1fr); gap: .75rem; align-items: center; padding: .375rem .875rem; }
.permission-row + .permission-row { border-top: 1px solid var(--staff-border); }
.permission-head { position: sticky; top: 0; z-index: 1; background: var(--staff-table-heading); color: var(--staff-muted); font-size: .75rem; font-weight: 650; text-transform: uppercase; letter-spacing: .04em; padding-block: .65rem; }
.permission-options { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 9rem), 1fr)); gap: .25rem .625rem; }
.permission-options .check-label { min-height: 2.5rem; font-weight: 450; overflow-wrap: anywhere; }
.permission-options input { accent-color: var(--staff-accent); flex-shrink: 0; }
@media (max-width: 620px) {
  #role-editor .role-filters, .permission-row { grid-template-columns: minmax(0, 1fr); gap: .375rem; }
  .permission-head span:first-child { display: none; }
  .permission-options { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .permission-row { padding-block: .625rem; }
}
</style>
