<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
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
  return value.replaceAll('_', ' ').replace(/^./, first => first.toUpperCase())
}

async function load() {
  const [staff, structure] = await Promise.all([api.get('/api/v1/staff'), api.get('/api/v1/organisation/structure')])
  members.value = staff.data.data
  roles.value = staff.data.roles
  permissions.value = staff.data.permissions
  grants.value = staff.data.grants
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
const staffSearch = ref('')
const visibleMembers = computed(() => members.value.filter(member => member.name.toLocaleLowerCase().includes(staffSearch.value.trim().toLocaleLowerCase())))
</script>

<template>
  <div class="queue-heading"><h1>Staff administration</h1><button type="button" class="primary" :aria-expanded="inviteOpen" @click="inviteOpen = !inviteOpen">Invite staff</button></div>
  <p v-if="loading" role="status">Loading staff…</p>
  <p v-if="error" role="alert" class="error">{{ error }}</p>
  <p v-if="notice" role="status">{{ notice }}</p>

  <div v-if="!loading" class="organisation-grid">
    <section class="panel">
      <h2>Staff directory</h2>
      <label>Search staff <input v-model="staffSearch" type="search"></label>
      <p v-if="!visibleMembers.length">No staff match your search.</p>
      <ul class="record-list">
        <li v-for="member in visibleMembers" :key="member.id">
          <button class="text-button" :aria-pressed="current?.id === member.id" @click="current = member; delegating = null">{{ member.name }}</button>
          <span>{{ member.invitation_pending ? 'Invitation pending' : member.active ? 'Active' : 'Inactive' }}</span>
        </li>
      </ul>
      <details>
        <summary>Role permissions</summary>
        <dl class="role-permissions">
          <template v-for="(scope, roleName) in roles" :key="roleName">
            <dt>{{ roleLabel(roleName) }} · {{ scope }}</dt>
            <dd>{{ permissions[roleName]?.join(', ') }}</dd>
          </template>
        </dl>
      </details>
    </section>
    <form v-if="inviteOpen" class="panel" @submit.prevent="invite">
      <h2>Invite staff</h2>
      <label>Name <input v-model="name" autocomplete="off" maxlength="255" required></label>
      <label>Work email <input v-model="email" autocomplete="off" type="email" maxlength="255" required></label>
      <button class="primary" :disabled="busy">Send invitation</button>
    </form>
  </div>

  <section v-if="current" class="panel structure-editor">
    <h2>{{ current.name }}</h2>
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
</template>
