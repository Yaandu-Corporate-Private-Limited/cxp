<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage, useSession } from '../session'

type Settings = { name: string; industry: string; timezone: string; locale: string }
type SettingsOptions = { industries: string[]; timezones: string[] }
type SettingsResponse = { data: Settings; options: SettingsOptions }
const session = useSession()
const route = useRoute()
const router = useRouter()
const settings = ref<Settings | null>(null)
const settingsOptions = ref<SettingsOptions | null>(null)
const page = computed(() => route.path)
const error = ref('')
const notice = ref('')
const loaded = ref(false)
const busy = ref(false)
const navigationOpen = ref(true)
const password = ref('')
const secret = ref('')
const code = ref('')
const recovery = ref<string[]>([])

onMounted(async () => {
  try {
    await session.load()
    if (page.value === '/settings' && session.staff?.canManageOrganisation) {
      const { data } = await api.get<SettingsResponse>('/api/v1/organisation/settings')
      settings.value = data.data
      settingsOptions.value = data.options
    }
  } catch (failure) {
    if ((failure as { response?: { status?: number } }).response?.status === 401) {
      await router.replace('/login')
    } else {
      error.value = 'The workspace could not be loaded. Refresh to try again.'
    }
  } finally {
    loaded.value = true
  }
})

async function perform(action: () => Promise<void>) {
  busy.value = true
  notice.value = ''
  error.value = ''
  try {
    await action()
  } catch (failure) {
    error.value = errorMessage(failure, 'The request could not be completed. Sign in again if your session has expired.')
  } finally {
    busy.value = false
  }
}

function saveSettings() {
  return perform(async () => {
    const { data } = await api.put<SettingsResponse>('/api/v1/organisation/settings', settings.value)
    settings.value = data.data
    settingsOptions.value = data.options
    notice.value = 'Organisation settings saved.'
  })
}

function enrol() {
  return perform(async () => {
    await api.post('/user/confirm-password', { password: password.value })
    password.value = ''
    await api.post('/user/two-factor-authentication')
    secret.value = (await api.get('/user/two-factor-secret-key')).data.secretKey
  })
}

function confirm() {
  return perform(async () => {
    await api.post('/user/confirmed-two-factor-authentication', { code: code.value })
    recovery.value = (await api.get('/user/two-factor-recovery-codes')).data
    secret.value = ''
    code.value = ''
    await session.load()
    notice.value = 'Save these recovery codes, then sign out and sign in again to verify this session.'
  })
}

function revoke() {
  return perform(async () => {
    await api.delete('/api/v1/staff/other-sessions')
    notice.value = 'Other staff sessions have been revoked.'
  })
}
</script>

<template>
  <a class="skip" href="#content">Skip to content</a>
  <div class="workspace" :class="{ 'navigation-collapsed': !navigationOpen }">
    <aside class="rail">
      <div class="rail-heading">
        <div v-if="navigationOpen" class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
        <button v-if="session.staff" class="nav-toggle secondary" type="button"
          :aria-expanded="navigationOpen" aria-controls="staff-navigation"
          :aria-label="navigationOpen ? 'Hide navigation' : 'Show navigation'"
          @click="navigationOpen = !navigationOpen">
          <span aria-hidden="true">☰</span>
        </button>
      </div>
      <nav v-if="session.staff" v-show="navigationOpen" id="staff-navigation" aria-label="Staff navigation">
        <RouterLink to="/" exact-active-class="selected">Workspace</RouterLink>
        <RouterLink to="/account" exact-active-class="selected">My account</RouterLink>
        <RouterLink v-if="session.staff.canManageOrganisation" to="/settings" exact-active-class="selected">Organisation settings</RouterLink>
      </nav>
    </aside>
    <div class="main-column">
      <header v-if="session.staff">
        <span>{{ session.staff.name }}</span>
        <button class="secondary" :disabled="busy" @click="perform(async () => { await session.signOut(); await router.push('/login') })">Sign out</button>
      </header>
      <main id="content" tabindex="-1">
        <p v-if="!loaded" role="status">Loading workspace…</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <template v-if="session.staff">
          <template v-if="page === '/settings'">
            <h1>Organisation settings</h1>
            <form v-if="settings && settingsOptions" class="panel" @submit.prevent="saveSettings">
              <label>Organisation name <input v-model="settings.name" maxlength="120" required></label>
              <label>Industry
                <select v-model="settings.industry" required>
                  <option v-for="industry in settingsOptions.industries" :key="industry" :value="industry">{{ industry }}</option>
                </select>
              </label>
              <label>Time zone
                <select v-model="settings.timezone" required>
                  <option v-for="timezone in settingsOptions.timezones" :key="timezone" :value="timezone">
                    {{ timezone === 'Asia/Kolkata' ? 'India Standard Time (Asia/Kolkata)' : timezone.replaceAll('_', ' ') }}
                  </option>
                </select>
              </label>
              <label>Default locale
                <select v-model="settings.locale"><option value="en">English</option><option value="ta">Tamil</option></select>
              </label>
              <button class="primary" :disabled="busy">Save settings</button>
            </form>
            <p v-else-if="!error">Sign in with administrator multi-factor authentication to manage this installation.</p>
          </template>
          <template v-else-if="page === '/account'">
            <h1>My account</h1>
            <section class="panel">
              <h2>Security</h2>
              <p>{{ session.staff.email }}</p>
              <form v-if="!session.staff.mfaEnabled && !secret" @submit.prevent="enrol">
                <label>Confirm your password <input v-model="password" type="password" autocomplete="current-password" required></label>
                <button class="primary" :disabled="busy">Set up an authenticator</button>
              </form>
              <form v-else-if="secret" @submit.prevent="confirm">
                <p>Add this key to your authenticator app.</p>
                <code>{{ secret }}</code>
                <label>Authenticator code <input v-model="code" inputmode="numeric" autocomplete="one-time-code" required></label>
                <button class="primary" :disabled="busy">Confirm authenticator</button>
              </form>
              <template v-else>
                <p>Authenticator enabled.</p>
                <button v-if="session.staff.canManageOrganisation" class="secondary" :disabled="busy" @click="revoke">Sign out other sessions</button>
              </template>
              <ul v-if="recovery.length" class="recovery" aria-label="Recovery codes"><li v-for="item in recovery" :key="item"><code>{{ item }}</code></li></ul>
            </section>
          </template>
          <template v-else>
            <h1>Staff workspace</h1>
            <section v-if="session.staff.administrator && !session.staff.mfaEnabled" class="panel">
              <h2>Secure your administrator account</h2>
              <p>Set up an authenticator before managing organisation settings.</p>
              <RouterLink to="/account">Set up multi-factor authentication</RouterLink>
            </section>
            <section v-else-if="session.staff.administrator && !session.staff.canManageOrganisation" class="panel">
              <h2>Verify your administrator session</h2>
              <p>Sign out and sign in with your authenticator to manage organisation settings.</p>
            </section>
            <section v-else-if="session.staff.canManageOrganisation" class="panel">
              <h2>Configure this installation</h2>
              <p>Set the organisation name, industry, time zone and default locale.</p>
              <RouterLink to="/settings">Open organisation settings</RouterLink>
            </section>
          </template>
        </template>
      </main>
    </div>
  </div>
</template>
