<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage, useSession } from '../session'
import DailyWork from '../components/DailyWork.vue'
import WorkspaceIcon from '../components/WorkspaceIcon.vue'
import WorkspaceSubmenu from '../components/WorkspaceSubmenu.vue'
import Organisation from './Organisation.vue'
import Staff from './Staff.vue'
import FeedbackInbox from './FeedbackInbox.vue'
import FeedbackChannels from './FeedbackChannels.vue'
import FeedbackAnalysis from './FeedbackAnalysis.vue'
import Reports from './Reports.vue'
import RoleDashboards from './RoleDashboards.vue'
import ReportBuilder from './ReportBuilder.vue'
import IntegrationConnections from './IntegrationConnections.vue'
import OperationsConsole from './OperationsConsole.vue'
import SetupWizard from './SetupWizard.vue'
import NotificationTemplates from './NotificationTemplates.vue'
import ManagementAssistant from './ManagementAssistant.vue'
import ScheduledReports from './ScheduledReports.vue'
import Recognition from './Recognition.vue'
import ImprovementPlans from './ImprovementPlans.vue'
import Casework from './Casework.vue'
import WorkflowPolicies from './WorkflowPolicies.vue'
import WorkflowNotices from './WorkflowNotices.vue'

type Settings = { name: string; industry: string; timezone: string; locale: string; display_name: string | null; accent_colour: string | null; address: string | null; website: string | null; contact_email: string | null; contact_phone: string | null; font: string | null; logo: string | null }
type SettingsOptions = { industries: string[]; timezones: string[] }
type SettingsResponse = { data: Settings; options: SettingsOptions }
type WorkdayPerformance = {
  filters: { from: string; to: string }
  metrics: { key: string; label: string; count: number }[]
}
const session = useSession()
const route = useRoute()
const router = useRouter()
const settings = ref<Settings | null>(null)
const settingsOptions = ref<SettingsOptions | null>(null)
const theme = computed(() => {
  const brand = session.staff?.branding
  const fonts = { system: 'system-ui, sans-serif', serif: 'Georgia, serif', montserrat: undefined }
  const font = fonts[brand?.font as keyof typeof fonts]
  const hex = brand?.accent_colour
  if (!hex || !/^#[0-9a-f]{6}$/i.test(hex)) return { fontFamily: font }
  const channels = hex.slice(1).match(/../g)!.map(value => parseInt(value, 16) / 255)
  const luminance = channels.map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
  const dark = luminance[0]! * 0.2126 + luminance[1]! * 0.7152 + luminance[2]! * 0.0722 > 0.183
  const accent = dark ? `color-mix(in srgb, ${hex} 43%, black)` : hex
  return { fontFamily: font, '--accent': accent, '--accent-hover': `color-mix(in srgb, ${accent} 85%, black)`, '--accent-soft': `color-mix(in srgb, ${hex} 12%, white)` }
})
const initials = computed(() => session.staff?.name.trim().split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase())
const performance = ref<WorkdayPerformance>()
const performanceKeys = ['tickets_overdue', 'feedback_critical', 'cases_reopened']
const performanceMetrics = computed(() => {
  const metrics = performance.value?.metrics ?? []
  const attention = metrics.filter(metric => performanceKeys.includes(metric.key) && metric.count > 0)
  return [...attention, ...metrics.filter(metric => !attention.includes(metric))].slice(0, 2)
})
const today = new Intl.DateTimeFormat(undefined, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date())
const page = computed(() => route.path)
const systemPages = ['/workflow-policies', '/operations', '/notification-templates', '/integration-connections']
const ticketsSelected = computed(() => route.query.view === 'tickets' || route.query.view === 'kanban' || typeof route.query.ticket === 'string')
const systemNavigationActive = computed(() => systemPages.includes(page.value))
const error = ref('')
const notice = ref('')
const loaded = ref(false)
const busy = ref(false)
const mainContent = ref<HTMLElement>()
const navigationOpen = ref(window.matchMedia('(min-width: 801px)').matches)
watch(() => route.fullPath, () => {
  if (navigationOpen.value && window.matchMedia('(max-width: 800px)').matches) {
    navigationOpen.value = false
    mainContent.value?.focus({ preventScroll: true })
  }
})
const password = ref('')
const secret = ref('')
const code = ref('')
const recovery = ref<string[]>([])

onMounted(async () => {
  try {
    await session.load()
    if (session.staff?.verified && session.staff.canViewReports && page.value === '/') {
      void api.get<WorkdayPerformance>('/api/v1/role-dashboards')
        .then(({ data }) => { performance.value = data })
        .catch(() => { performance.value = undefined })
    }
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

function selectLogo(event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || !settings.value) return
  input.value = ''
  if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 262144) {
    error.value = 'Choose a PNG, JPEG or WebP up to 256 KB.'
    return
  }
  const reader = new FileReader()
  reader.onload = () => {
    if (settings.value && typeof reader.result === 'string') settings.value.logo = reader.result
    error.value = ''
  }
  reader.onerror = () => { error.value = 'The logo could not be read.' }
  reader.readAsDataURL(file)
}

function saveSettings() {
  return perform(async () => {
    const { data } = await api.put<SettingsResponse>('/api/v1/organisation/settings', settings.value)
    settings.value = data.data
    settingsOptions.value = data.options
    await session.load()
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

function savePreferences() {
  return perform(async () => {
    if (!session.staff) return
    await api.put('/api/v1/staff/preferences', {
      preferred_locale: session.staff.preferred_locale,
      email_notifications: session.staff.email_notifications,
    })
    notice.value = 'Preferences saved.'
  })
}

const changePasswordOpen = ref(false)
const passwordChange = ref({ current_password: '', password: '', password_confirmation: '' })

function changePassword() {
  return perform(async () => {
    await api.put('/api/v1/staff/password', passwordChange.value)
    passwordChange.value = { current_password: '', password: '', password_confirmation: '' }
    session.staff = null
    await router.replace({ path: '/login', query: { password: 'changed' } })
  })
}

function revoke() {
  return perform(async () => {
    await api.delete('/api/v1/staff/other-sessions')
    notice.value = 'Your other sessions have been revoked.'
  })
}
</script>

<template>
  <a class="skip" href="#content" @click.prevent="mainContent?.focus()">Skip to content</a>
  <div class="workspace" :style="theme" :class="{ 'navigation-collapsed': !navigationOpen }">
    <aside class="rail">
      <div class="rail-heading">
        <div class="brand">
          <img v-if="session.staff?.branding?.logo" class="organisation-logo" :src="session.staff.branding.logo" alt="">
          <span v-else class="mark" aria-hidden="true">Y</span>
          <span class="brand-name">{{ session.staff?.branding?.display_name ?? 'Yaandu CX' }}</span>
        </div>
        <button v-if="session.staff" class="nav-toggle secondary" type="button"
          :aria-expanded="navigationOpen" aria-controls="staff-navigation"
          :aria-label="navigationOpen ? 'Hide navigation menu' : 'Show navigation menu'"
          @click="navigationOpen = !navigationOpen">
          <span class="menu-icon" aria-hidden="true"></span>
          <span class="mobile-menu-label" aria-hidden="true">Menu</span>
        </button>
      </div>
      <nav v-if="session.staff" v-show="navigationOpen" id="staff-navigation" aria-label="Staff navigation">
        <div class="nav-group">
          <RouterLink to="/" exact-active-class="selected"><WorkspaceIcon name="home" /><span>Workspace</span></RouterLink>
        </div>
        <div v-if="session.staff.verified" class="nav-group">
          <p class="nav-heading">Daily work</p>
          <WorkspaceSubmenu label="Feedback" icon="inbox" :active="['/feedback-inbox', '/feedback-analysis', '/feedback-channels'].includes(page)">
            <RouterLink to="/feedback-inbox" exact-active-class="selected">Feedback inbox</RouterLink>
            <RouterLink to="/feedback-analysis" exact-active-class="selected">AI classification review</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/feedback-channels" exact-active-class="selected">Feedback channels</RouterLink>
          </WorkspaceSubmenu>
          <WorkspaceSubmenu label="Casework" icon="case" :active="page === '/casework'">
            <RouterLink :to="{ path: '/casework', query: { view: 'cases' } }" custom v-slot="{ href, navigate }">
              <a :href="href" :class="{ selected: page === '/casework' && !ticketsSelected }"
                :aria-current="page === '/casework' && !ticketsSelected ? 'page' : undefined" @click="navigate">Cases</a>
            </RouterLink>
            <RouterLink :to="{ path: '/casework', query: { view: 'tickets' } }" custom v-slot="{ href, navigate }">
              <a :href="href" :class="{ selected: page === '/casework' && ticketsSelected }"
                :aria-current="page === '/casework' && ticketsSelected ? 'page' : undefined" @click="navigate">Tickets</a>
            </RouterLink>
          </WorkspaceSubmenu>
          <RouterLink to="/workflow-notices" exact-active-class="selected"><WorkspaceIcon name="bell" /><span>Workflow notices</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canViewReports || session.staff.canViewCapa" class="nav-group">
          <p class="nav-heading">Insights and improvement</p>
          <WorkspaceSubmenu v-if="session.staff.canViewReports" label="Reporting" icon="chart" :active="['/reports', '/dashboards', '/report-builder', '/scheduled-reports'].includes(page)">
            <RouterLink to="/reports" exact-active-class="selected">Reports and actions</RouterLink>
            <RouterLink to="/dashboards" exact-active-class="selected">Role dashboards</RouterLink>
            <RouterLink v-if="session.staff.features.report_builder" to="/report-builder" exact-active-class="selected">Report builder</RouterLink>
            <RouterLink v-if="session.staff.features.scheduled_reports" to="/scheduled-reports" exact-active-class="selected">Scheduled reports</RouterLink>
          </WorkspaceSubmenu>
          <RouterLink v-if="session.staff.canViewCapa" to="/improvement" exact-active-class="selected"><WorkspaceIcon name="improve" /><span>Improvement plans</span></RouterLink>
          <RouterLink v-if="session.staff.verified" to="/recognition" exact-active-class="selected"><WorkspaceIcon name="award" /><span>Recognition</span></RouterLink>
          <RouterLink v-if="session.staff.canViewReports && session.staff.features.management_assistant" to="/management-assistant" exact-active-class="selected"><WorkspaceIcon name="assistant" /><span>Management assistant</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canManageOrganisation" class="nav-group">
          <p class="nav-heading">Administration</p>
          <RouterLink v-if="session.staff.canManageOrganisation" to="/staff" exact-active-class="selected"><WorkspaceIcon name="staff" /><span>Staff</span></RouterLink>
          <WorkspaceSubmenu label="Organisation" icon="building" :active="['/organisation', '/settings', '/setup'].includes(page)">
            <RouterLink v-if="session.staff.verified" to="/organisation" exact-active-class="selected">Organisation structure</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/settings" exact-active-class="selected">Organisation settings</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/setup" exact-active-class="selected">Guided setup</RouterLink>
          </WorkspaceSubmenu>
        </div>
        <details v-if="session.staff.canManageOrganisation" class="nav-group nav-disclosure" :open="systemNavigationActive">
          <summary class="nav-heading">System settings</summary>
          <div class="nav-disclosure-links">
            <RouterLink to="/workflow-policies" exact-active-class="selected"><WorkspaceIcon name="workflow" /><span>Workflow policies</span></RouterLink>
            <RouterLink to="/operations" exact-active-class="selected"><WorkspaceIcon name="operations" /><span>Operations</span></RouterLink>
            <RouterLink v-if="session.staff.features.managed_connections" to="/integration-connections" exact-active-class="selected"><WorkspaceIcon name="connection" /><span>Integration connections</span></RouterLink>
            <RouterLink to="/notification-templates" exact-active-class="selected"><WorkspaceIcon name="bell" /><span>Notification templates</span></RouterLink>
          </div>
        </details>
      </nav>
    </aside>
    <div class="main-column">
      <header v-if="session.staff" class="workspace-header">
        <span class="workspace-brand">Staff console</span>
        <details class="account-menu">
          <summary aria-label="Account menu"><span class="staff-avatar" aria-hidden="true">{{ initials }}</span><span class="account-name">{{ session.staff.name }}</span></summary>
          <div class="account-menu-items">
            <RouterLink to="/account">My account</RouterLink>
            <button type="button" :disabled="busy" @click="perform(async () => { await session.signOut(); await router.push('/login') })">Sign out</button>
          </div>
        </details>
      </header>
      <main id="content" ref="mainContent" tabindex="-1">
        <p v-if="!loaded" role="status">Loading workspace…</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <template v-if="session.staff">
          <p v-if="session.staff.canManageOrganisation && page !== '/setup' && typeof route.query.setup === 'string'">
            <RouterLink :to="{ path: '/setup', query: { step: route.query.setup } }">Return to guided setup</RouterLink>
          </p>
          <FeedbackInbox v-if="page === '/feedback-inbox' && session.staff.verified" />
          <WorkflowNotices v-else-if="page === '/workflow-notices' && session.staff.verified" />
          <WorkflowPolicies v-else-if="page === '/workflow-policies' && session.staff.canManageOrganisation" />
          <Recognition v-else-if="page === '/recognition' && session.staff.verified" />
          <ImprovementPlans v-else-if="page === '/improvement' && session.staff.canViewCapa" />
          <ScheduledReports v-else-if="page === '/scheduled-reports' && session.staff.verified && session.staff.features.scheduled_reports" />
          <ManagementAssistant v-else-if="page === '/management-assistant' && session.staff.canViewReports && session.staff.features.management_assistant" />
          <SetupWizard v-else-if="page === '/setup' && session.staff.canManageOrganisation" />
          <NotificationTemplates v-else-if="page === '/notification-templates' && session.staff.canManageOrganisation" />
          <OperationsConsole v-else-if="page === '/operations' && session.staff.canManageOrganisation" />
          <IntegrationConnections v-else-if="page === '/integration-connections' && session.staff.canManageOrganisation && session.staff.features.managed_connections" />
          <RoleDashboards v-else-if="page === '/dashboards' && session.staff.canViewReports" />
          <ReportBuilder v-else-if="page === '/report-builder' && session.staff.canViewReports && session.staff.features.report_builder" />
          <Reports v-else-if="page === '/reports' && session.staff.canViewReports" />
          <Casework v-else-if="page === '/casework' && session.staff.verified" :key="route.fullPath" />
          <FeedbackAnalysis v-else-if="page === '/feedback-analysis' && session.staff.verified" />
          <FeedbackChannels v-else-if="page === '/feedback-channels' && session.staff.verified" />
          <Organisation v-else-if="page === '/organisation' && session.staff.verified" />
          <Staff v-else-if="page === '/staff' && session.staff.canManageOrganisation" />
          <p v-else-if="['/organisation', '/staff', '/feedback-inbox', '/feedback-channels', '/feedback-analysis', '/casework', '/workflow-policies', '/workflow-notices', '/reports', '/dashboards', '/report-builder', '/improvement', '/recognition', '/scheduled-reports', '/management-assistant', '/integration-connections', '/operations', '/setup', '/notification-templates'].includes(page)">This workspace requires the appropriate role and installation features.</p>
          <template v-else-if="page === '/settings'">
            <h1>Organisation settings</h1>
            <form v-if="settings && settingsOptions" class="panel workspace-surface settings-fields" @submit.prevent="saveSettings">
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
              <label>Address <textarea v-model="settings.address" rows="3" maxlength="500"></textarea></label>
              <label>Website <input v-model="settings.website" type="url" maxlength="255" placeholder="https://example.org"></label>
              <label>Contact email <input v-model="settings.contact_email" type="email" maxlength="254"></label>
              <label>Contact phone <input v-model="settings.contact_phone" type="tel" maxlength="40"></label>
              <label>Staff interface font
                <select v-model="settings.font"><option :value="null">Default</option><option value="montserrat">Montserrat</option><option value="system">System sans-serif</option><option value="serif">Georgia</option></select>
              </label>
              <div class="settings-logo">
                <img v-if="settings.logo" class="organisation-logo" :src="settings.logo" alt="Organisation logo preview">
                <label>Organisation logo <input type="file" accept="image/png,image/jpeg,image/webp" @change="selectLogo"></label>
                <p class="form-help">PNG, JPEG or WebP, up to 256 KB.</p>
                <button v-if="settings.logo" type="button" class="secondary" @click="settings.logo = null">Remove logo</button>
              </div>
              <label>Brand display name <input v-model="settings.display_name" maxlength="120"></label>
              <label>Brand accent colour
                <input v-model="settings.accent_colour" placeholder="#09665f" pattern="#[0-9a-fA-F]{6}" maxlength="7">
              </label>
              <button class="primary" :disabled="busy">Save settings</button>
            </form>
            <p v-else-if="!error">Sign in with administrator multi-factor authentication to manage this installation.</p>
          </template>
          <template v-else-if="page === '/account'">
            <h1>My account</h1>
            <div class="account-workspace">
              <section class="panel workspace-surface">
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
                  <button v-if="session.staff.verified" class="secondary" :disabled="busy" @click="revoke">Sign out other sessions</button>
                </template>
                <ul v-if="recovery.length" class="recovery" aria-label="Recovery codes"><li v-for="item in recovery" :key="item"><code>{{ item }}</code></li></ul>
              </section>
              <section v-if="session.staff.verified" class="panel workspace-surface" aria-labelledby="password-section">
                <div class="section-heading">
                  <h2 id="password-section">Password</h2>
                  <button type="button" class="secondary" :aria-expanded="changePasswordOpen" @click="changePasswordOpen = !changePasswordOpen">Change password</button>
                </div>
                <form v-if="changePasswordOpen" @submit.prevent="changePassword">
                  <p>Changing your password signs you out on all devices.</p>
                  <label>Current password <input v-model="passwordChange.current_password" type="password" autocomplete="current-password" required></label>
                  <label>New password <input v-model="passwordChange.password" type="password" autocomplete="new-password" minlength="12" required></label>
                  <label>Confirm new password <input v-model="passwordChange.password_confirmation" type="password" autocomplete="new-password" minlength="12" required></label>
                  <button class="primary" :disabled="busy">Save new password</button>
                </form>
              </section>
              <form class="panel workspace-surface account-preferences" @submit.prevent="savePreferences">
                <h2>Preferences</h2>
                <label>Preferred language
                  <select v-model="session.staff.preferred_locale"><option value="en">English</option><option value="ta">Tamil</option></select>
                </label>
                <label class="check-label"><input v-model="session.staff.email_notifications" type="checkbox"> Email notifications</label>
                <button class="primary" :disabled="busy">Save preferences</button>
              </form>
            </div>
          </template>
          <template v-else>
            <h1 v-if="!session.staff.verified">Staff workspace</h1>
            <section v-if="!session.staff.mfaEnabled" class="panel">
              <h2>Secure your staff account</h2>
              <p>Set up an authenticator before opening staff workspaces.</p>
              <RouterLink to="/account">Set up multi-factor authentication</RouterLink>
            </section>
            <section v-else-if="!session.staff.verified" class="panel">
              <h2>Verify your staff session</h2>
              <p>Sign out and sign in with your authenticator to open staff workspaces.</p>
            </section>
            <template v-else>
              <div class="workday-heading">
                <h1>Staff workspace</h1>
                <p>{{ today }}</p>
              </div>
              <div class="workday-flow" aria-label="Feedback to resolution">
                <RouterLink :to="{ path: '/feedback-inbox', query: { status: 'new' } }"><strong>Intake</strong><small>New feedback awaiting triage</small></RouterLink>
                <RouterLink :to="{ path: '/casework', query: { view: 'cases', status: 'open' } }"><strong>Coordinate</strong><small>Open cases and departmental routing</small></RouterLink>
                <RouterLink :to="{ path: '/casework', query: { view: 'tickets', active: '1' } }"><strong>Resolve</strong><small>Active departmental tickets</small></RouterLink>
                <RouterLink :to="{ path: '/casework', query: { view: 'cases', response_review: '1' } }"><strong>Respond</strong><small>Customer responses awaiting your review</small></RouterLink>
              </div>
              <DailyWork />
                <section v-if="session.staff.canViewReports" class="panel workday-panel performance-brief" aria-labelledby="performance-work">
                  <div class="brief-heading"><h2 id="performance-work">Performance</h2><WorkspaceIcon class="brief-icon" name="chart" /></div>
                  <template v-if="performance && performanceMetrics.length">
                    <p class="brief-period"><time :datetime="performance.filters.from">{{ performance.filters.from }}</time> – <time :datetime="performance.filters.to">{{ performance.filters.to }}</time> UTC</p>
                    <ul class="brief-metrics" aria-label="Performance snapshot">
                      <li v-for="metric in performanceMetrics" :key="metric.key">
                        <RouterLink :to="{ path: '/reports', query: { ...performance.filters, metric: metric.key } }">
                          <strong>{{ metric.count }}</strong><span>{{ metric.label }}</span>
                        </RouterLink>
                      </li>
                    </ul>
                  </template>
                  <RouterLink class="workday-link" to="/dashboards"><span class="workday-icon"><WorkspaceIcon name="chart" /></span><span><strong>Role dashboards</strong><small>See performance for your role.</small></span><WorkspaceIcon name="arrow" /></RouterLink>
                  <RouterLink class="workday-link" to="/reports"><span class="workday-icon"><WorkspaceIcon name="operations" /></span><span><strong>Reports and actions</strong><small>Investigate trends and work queues.</small></span><WorkspaceIcon name="arrow" /></RouterLink>
                </section>
            </template>
          </template>
        </template>
      </main>
    </div>
  </div>
</template>
