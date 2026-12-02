<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage, useSession } from '../session'
import WorkspaceIcon from '../components/WorkspaceIcon.vue'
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

type Settings = { name: string; industry: string; timezone: string; locale: string; display_name: string | null; accent_colour: string | null }
type SettingsOptions = { industries: string[]; timezones: string[] }
type SettingsResponse = { data: Settings; options: SettingsOptions }
const session = useSession()
const route = useRoute()
const router = useRouter()
const settings = ref<Settings | null>(null)
const settingsOptions = ref<SettingsOptions | null>(null)
const initials = computed(() => session.staff?.name.trim().split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase())
const shortcuts = [
  { path: '/feedback-inbox', icon: 'inbox', title: 'Feedback inbox', description: 'Review and triage incoming feedback.' },
  { path: '/casework', icon: 'case', title: 'Cases and tickets', description: 'Manage assignments and resolutions.' },
  { path: '/workflow-notices', icon: 'bell', title: 'Workflow notices', description: 'Review escalations and decisions.' },
  { path: '/dashboards', icon: 'chart', title: 'Role dashboards', description: 'Explore measures and queues for your role.' },
]
const page = computed(() => route.path)
const error = ref('')
const notice = ref('')
const loaded = ref(false)
const busy = ref(false)
const navigationOpen = ref(window.matchMedia('(min-width: 801px)').matches)
const mainContent = ref<HTMLElement>()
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

function revoke() {
  return perform(async () => {
    await api.delete('/api/v1/staff/other-sessions')
    notice.value = 'Your other sessions have been revoked.'
  })
}
</script>

<template>
  <a class="skip" href="#content" @click.prevent="mainContent?.focus()">Skip to content</a>
  <div class="workspace" :class="{ 'navigation-collapsed': !navigationOpen }">
    <aside class="rail">
      <div class="rail-heading">
        <div class="brand">
          <span class="mark" aria-hidden="true" :style="{ boxShadow: session.staff?.branding?.accent_colour ? 'inset 0 -3px ' + session.staff.branding.accent_colour : undefined }">Y</span>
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
          <RouterLink to="/account" exact-active-class="selected"><WorkspaceIcon name="user" /><span>My account</span></RouterLink>
        </div>
        <div v-if="session.staff.verified" class="nav-group">
          <p class="nav-heading">Service operations</p>
          <RouterLink to="/feedback-inbox" exact-active-class="selected"><WorkspaceIcon name="inbox" /><span>Feedback inbox</span></RouterLink>
          <RouterLink to="/casework" exact-active-class="selected"><WorkspaceIcon name="case" /><span>Cases and tickets</span></RouterLink>
          <RouterLink to="/workflow-notices" exact-active-class="selected"><WorkspaceIcon name="bell" /><span>Workflow notices</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canViewReports || session.staff.canViewCapa" class="nav-group">
          <p class="nav-heading">Performance</p>
          <RouterLink v-if="session.staff.canViewReports" to="/reports" exact-active-class="selected"><WorkspaceIcon name="chart" /><span>Reports and actions</span></RouterLink>
          <RouterLink v-if="session.staff.canViewCapa" to="/improvement" exact-active-class="selected"><WorkspaceIcon name="improve" /><span>Improvement plans</span></RouterLink>
          <RouterLink v-if="session.staff.verified" to="/recognition" exact-active-class="selected"><WorkspaceIcon name="award" /><span>Recognition</span></RouterLink>
          <RouterLink v-if="session.staff.canViewReports && session.staff.features.management_assistant" to="/management-assistant" exact-active-class="selected"><WorkspaceIcon name="assistant" /><span>Management assistant</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canManageOrganisation" class="nav-group">
          <p class="nav-heading">Administration</p>
          <RouterLink v-if="session.staff.verified" to="/organisation" exact-active-class="selected"><WorkspaceIcon name="building" /><span>Organisation structure</span></RouterLink>
          <template v-if="session.staff.canManageOrganisation">
            <RouterLink to="/staff" exact-active-class="selected"><WorkspaceIcon name="staff" /><span>Staff</span></RouterLink>
            <RouterLink to="/settings" exact-active-class="selected"><WorkspaceIcon name="settings" /><span>Organisation settings</span></RouterLink>
            <RouterLink to="/workflow-policies" exact-active-class="selected"><WorkspaceIcon name="workflow" /><span>Workflow policies</span></RouterLink>
            <RouterLink to="/operations" exact-active-class="selected"><WorkspaceIcon name="operations" /><span>Operations</span></RouterLink>
            <RouterLink v-if="session.staff.features.managed_connections" to="/integration-connections" exact-active-class="selected"><WorkspaceIcon name="connection" /><span>Integration connections</span></RouterLink>
            <RouterLink to="/setup" exact-active-class="selected"><WorkspaceIcon name="setup" /><span>Guided setup</span></RouterLink>
          </template>
        </div>
      </nav>
    </aside>
    <div class="main-column">
      <header v-if="session.staff" class="workspace-header">
        <span class="workspace-brand">{{ session.staff.branding?.display_name ?? 'Yaandu CX' }}</span>
        <span class="workspace-identity"><span class="staff-avatar" aria-hidden="true">{{ initials }}</span>{{ session.staff.name }}</span>
        <button class="secondary" :disabled="busy" @click="perform(async () => { await session.signOut(); await router.push('/login') })">Sign out</button>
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
          <Casework v-else-if="page === '/casework' && session.staff.verified" />
          <FeedbackAnalysis v-else-if="page === '/feedback-analysis' && session.staff.verified" />
          <FeedbackChannels v-else-if="page === '/feedback-channels' && session.staff.verified" />
          <Organisation v-else-if="page === '/organisation' && session.staff.verified" />
          <Staff v-else-if="page === '/staff' && session.staff.canManageOrganisation" />
          <p v-else-if="['/organisation', '/staff', '/feedback-inbox', '/feedback-channels', '/feedback-analysis', '/casework', '/workflow-policies', '/workflow-notices', '/reports', '/dashboards', '/report-builder', '/improvement', '/recognition', '/scheduled-reports', '/management-assistant', '/integration-connections', '/operations', '/setup', '/notification-templates'].includes(page)">This workspace requires the appropriate role and installation features.</p>
          <template v-else-if="page === '/settings'">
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
                <button v-if="session.staff.verified" class="secondary" :disabled="busy" @click="revoke">Sign out other sessions</button>
              </template>
              <ul v-if="recovery.length" class="recovery" aria-label="Recovery codes"><li v-for="item in recovery" :key="item"><code>{{ item }}</code></li></ul>
            </section>
            <form class="panel structure-editor" @submit.prevent="savePreferences">
              <h2>Preferences</h2>
              <label>Preferred language
                <select v-model="session.staff.preferred_locale"><option value="en">English</option><option value="ta">Tamil</option></select>
              </label>
              <label class="check-label"><input v-model="session.staff.email_notifications" type="checkbox"> Email notifications</label>
              <button class="primary" :disabled="busy">Save preferences</button>
            </form>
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
              <section class="workspace-hero" aria-labelledby="workspace-title">
                <div class="workspace-hero-content">
                  <h1 id="workspace-title">Staff workspace</h1>
                  <p>Review feedback, coordinate casework, and track how your team responds.</p>
                  <RouterLink class="primary hero-action" to="/feedback-inbox">Open feedback inbox <WorkspaceIcon name="arrow" /></RouterLink>
                </div>
                <div class="workspace-hero-art" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
              </section>
              <section class="quick-access" aria-labelledby="quick-access-title">
                <h2 id="quick-access-title">Quick access</h2>
                <div class="workspace-shortcuts">
                  <template v-for="item in shortcuts" :key="item.path">
                    <RouterLink v-if="item.path !== '/dashboards' || session.staff.canViewReports" class="panel shortcut-card" :to="item.path">
                      <span class="shortcut-icon"><WorkspaceIcon :name="item.icon" /></span>
                      <span class="shortcut-text"><strong>{{ item.title }}</strong><span>{{ item.description }}</span></span>
                      <WorkspaceIcon class="shortcut-arrow" name="arrow" />
                    </RouterLink>
                  </template>
                </div>
              </section>
            </template>
            <section v-if="session.staff.verified && session.staff.canManageOrganisation" class="panel structure-editor workspace-setup">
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
