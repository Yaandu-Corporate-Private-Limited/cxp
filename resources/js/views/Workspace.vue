<script setup lang="ts">
import { takeWorkspaceSession } from '../workspace-session'
import { feedbackCopy } from '../feedback-copy'
import ConfirmDialog from '../components/staff-ui/ConfirmDialog.vue'
import EmptyState from '../components/staff-ui/EmptyState.vue'
import OrganisationTabs from '../components/OrganisationTabs.vue'
import { computed, defineAsyncComponent, nextTick, onMounted, onUnmounted, provide, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage, useSession } from '../session'
import { provideWorkflowNotices } from '../workflow-notices'
import { staffCount, staffTimezone, shortReference, staffDate } from '../staff-display'
import DailyWork from '../components/DailyWork.vue'
import Icon from '../components/Icon.vue'
import WorkspaceSubmenu from '../components/WorkspaceSubmenu.vue'

const Organisation = defineAsyncComponent(() => import('./Organisation.vue'))
const Staff = defineAsyncComponent(() => import('./Staff.vue'))
const StaffSearch = defineAsyncComponent(() => import('../components/StaffSearch.vue'))
const FeedbackInbox = defineAsyncComponent(() => import('./FeedbackInbox.vue'))
const FeedbackChannels = defineAsyncComponent(() => import('./FeedbackChannels.vue'))
const FeedbackAnalysis = defineAsyncComponent(() => import('./FeedbackAnalysis.vue'))
const Reports = defineAsyncComponent(() => import('./Reports.vue'))
const RoleDashboards = defineAsyncComponent(() => import('./RoleDashboards.vue'))
const ReportBuilder = defineAsyncComponent(() => import('./ReportBuilder.vue'))
const IntegrationConnections = defineAsyncComponent(() => import('./IntegrationConnections.vue'))
const OperationsConsole = defineAsyncComponent(() => import('./OperationsConsole.vue'))
const SetupWizard = defineAsyncComponent(() => import('./SetupWizard.vue'))
const NotificationTemplates = defineAsyncComponent(() => import('./NotificationTemplates.vue'))
const ManagementAssistant = defineAsyncComponent(() => import('./ManagementAssistant.vue'))
const ScheduledReports = defineAsyncComponent(() => import('./ScheduledReports.vue'))
const Recognition = defineAsyncComponent(() => import('./Recognition.vue'))
const ImprovementPlans = defineAsyncComponent(() => import('./ImprovementPlans.vue'))
const Casework = defineAsyncComponent(() => import('./Casework.vue'))
const WorkflowPolicies = defineAsyncComponent(() => import('./WorkflowPolicies.vue'))
const WorkflowNotices = defineAsyncComponent(() => import('./WorkflowNotices.vue'))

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
const savedSettings = ref<Settings | null>(null)
const invalidAccent = computed(() => !!settings.value?.accent_colour && !/^#[0-9a-f]{6}$/i.test(settings.value.accent_colour))
const portalCopy = computed(() => feedbackCopy[settings.value?.locale === 'ta' ? 'ta' : 'en'])
const previewAccent = computed(() => {
  const colour = settings.value?.accent_colour
  return colour && /^#[0-9a-f]{6}$/i.test(colour) ? colour : getComputedStyle(document.documentElement).getPropertyValue('--staff-accent').trim()
})
const settingsOptions = ref<SettingsOptions | null>(null)
const timezone = computed(() => settings.value?.timezone ?? session.staff?.branding.timezone)
const displayZone = computed(() => timezone.value ?? Intl.DateTimeFormat().resolvedOptions().timeZone)
provide(staffTimezone, timezone)
const theme = computed(() => accentTheme(session.staff?.branding.accent_colour))
function accentTheme(hex?: string | null) {
  if (!hex || !/^#[0-9a-f]{6}$/i.test(hex)) return {}
  const channels = hex.slice(1).match(/../g)!.map(value => parseInt(value, 16) / 255)
  const luminance = channels.map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
  const dark = luminance[0]! * 0.2126 + luminance[1]! * 0.7152 + luminance[2]! * 0.0722 > 0.183
  const accent = dark ? `color-mix(in srgb, ${hex} 43%, black)` : hex
  return { '--accent': accent, '--accent-hover': `color-mix(in srgb, ${accent} 85%, black)`, '--accent-soft': `color-mix(in srgb, ${hex} 12%, white)` }
}
const initials = computed(() => session.staff?.name.trim().split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase())
const performance = ref<WorkdayPerformance>()
const page = computed(() => route.path)
const guided = computed(() => page.value === '/setup' && route.query.mode === 'guided' && session.staff?.verified && session.staff.canManageOrganisation)
const systemPages = ['/workflow-policies', '/operations', '/notification-templates', '/integration-connections']
const ticketsSelected = computed(() => route.query.view === 'tickets' || route.query.view === 'kanban' || typeof route.query.ticket === 'string')
const systemNavigationActive = computed(() => systemPages.includes(page.value))
const error = ref('')
const notice = ref('')
const loaded = ref(false)
const workspaceRequest = new AbortController()
const busy = ref(false)
const mainContent = ref<HTMLElement>()
const staffNavigation = ref<HTMLElement>()
const desktop = window.matchMedia('(min-width: 1024px)')
const mobile = window.matchMedia('(max-width: 767px)')
const isMobile = ref(mobile.matches)
const navigationOpen = ref(desktop.matches)
const openNavigationButton = ref<HTMLButtonElement>()
const closeNavigationButton = ref<HTMLButtonElement>()
const accountMenu = ref<HTMLDetailsElement>()
const branches = ref<{ id: number; name: string; active: boolean }[]>([])
const permittedBranches = computed(() => branches.value.filter(branch => branch.active))
const branchScope = ref<number>()
const branchName = computed(() => permittedBranches.value.find(branch => branch.id === branchScope.value)?.name)
const branchStorageKey = computed(() => 'yaandu.staff.branch.' + session.staff?.id)
const singleBranch = computed(() => branchName.value ?? (permittedBranches.value.length === 1 ? permittedBranches.value[0]?.name : undefined))

watch([branchScope, () => loaded.value && !guided.value && session.staff?.verified && session.staff.canViewReports], ([branch, allowed], _, onCleanup) => {
  performance.value = undefined
  if (!allowed || page.value === '/dashboards') return
  const controller = new AbortController()
  onCleanup(() => controller.abort())
  void api.get<WorkdayPerformance>('/api/v1/role-dashboards', {
    params: { branch_id: branch, navigation: 1 }, signal: controller.signal,
  }).then(({ data }) => {
    if (!controller.signal.aborted) performance.value = data
  }).catch(() => { /* Optional navigation counts remain hidden when unavailable. */ })
}, { immediate: true })

function switchBranch(event: Event) {
  closeNotices()
  const value = Number((event.target as HTMLSelectElement).value)
  branchScope.value = permittedBranches.value.some(branch => branch.id === value) ? value : undefined
  if (branchScope.value) sessionStorage.setItem(branchStorageKey.value, String(branchScope.value))
  else sessionStorage.removeItem(branchStorageKey.value)
  if (route.path === '/reports') {
    void router.replace({ path: route.path, query: { ...route.query, branch_id: branchScope.value, department_id: undefined, page: undefined } })
  }
}
const organisation = computed(() => session.staff?.branding.display_name ?? 'Yaandu CX')
const breadcrumbs: Record<string, string> = {
  '/': 'Workspace', '/feedback-inbox': 'Feedback inbox', '/feedback-analysis': 'AI classification review',
  '/feedback-channels': 'Feedback channels', '/workflow-notices': 'Workflow notices', '/reports': 'Reports and actions',
  '/dashboards': 'Role dashboards', '/report-builder': 'Report builder', '/scheduled-reports': 'Scheduled reports',
  '/improvement': 'Improvement plans', '/recognition': 'Recognition', '/management-assistant': 'Management assistant',
  '/staff': 'Staff', '/organisation': 'Organisation structure', '/settings': 'Organisation settings', '/setup': 'Configuration overview',
  '/workflow-policies': 'Workflow policies', '/operations': 'Operations', '/integration-connections': 'Integration connections',
  '/notification-templates': 'Notification templates', '/account': 'My account',
}
const breadcrumb = computed(() => page.value === '/casework' ? (ticketsSelected.value ? 'Tickets' : 'Cases') : breadcrumbs[page.value])
const noticeFeed = provideWorkflowNotices(() =>
  page.value !== '/workflow-notices' && (page.value !== '/' || !!session.staff?.canViewReports),
)
const unreadIds = noticeFeed.unreadIds
const hasUnread = computed(() => unreadIds.value.length > 0)
const recentNotices = ref<HTMLElement>()
function closeNotices() {
  recentNotices.value?.hidePopover()
}
let noticePoll: number | undefined

function refreshUnread() {
  if (session.staff?.verified) void noticeFeed.refresh()
}

function syncNavigation() {
  isMobile.value = mobile.matches
  navigationOpen.value = desktop.matches
}

async function toggleNavigation() {
  navigationOpen.value = !navigationOpen.value
  if (!isMobile.value) return
  await nextTick()
  if (navigationOpen.value) closeNavigationButton.value?.focus()
  else openNavigationButton.value?.focus()
}

function expandRail(event: MouseEvent) {
  if (!navigationOpen.value && !isMobile.value && (event.target as Element).closest('summary')) {
    navigationOpen.value = true
  }
}

function keepDrawerFocus(event: KeyboardEvent) {
  if (!isMobile.value || !navigationOpen.value) return
  const items = Array.from((event.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('a[href], button, summary'))
    .filter(item => item.getClientRects().length)
  const first = items[0]
  const last = items.at(-1)
  if (event.shiftKey && document.activeElement === first && last) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && document.activeElement === last && first) {
    event.preventDefault()
    first.focus()
  }
}

watch(() => route.fullPath, async () => {
  if (accountMenu.value) accountMenu.value.open = false
  if (navigationOpen.value && isMobile.value) {
    navigationOpen.value = false
    await nextTick()
    mainContent.value?.focus({ preventScroll: true })
  }
})
watch([() => route.fullPath, loaded, navigationOpen], () => {
  const nav = staffNavigation.value
  const active = nav?.querySelector<HTMLElement>('a[aria-current="page"], a.selected')
    ?? nav?.querySelector<HTMLElement>('summary.submenu-active')
  if (!nav || !active || !active.getClientRects().length) return
  const viewport = nav.getBoundingClientRect()
  const item = active.getBoundingClientRect()
  if (item.bottom > viewport.bottom - 3) nav.scrollTop += item.bottom - viewport.bottom + 3
  else if (item.top < viewport.top + 3) nav.scrollTop += item.top - viewport.top - 3
}, { flush: 'post' })

const password = ref('')
const secret = ref('')
const code = ref('')
const recovery = ref<string[]>([])

onMounted(async () => {
  desktop.addEventListener('change', syncNavigation)
  mobile.addEventListener('change', syncNavigation)
  document.addEventListener('visibilitychange', refreshUnread)
  try {
    await session.load(workspaceRequest.signal, takeWorkspaceSession(route.meta, workspaceRequest.signal))
    if (workspaceRequest.signal.aborted) return
    if (session.staff?.verified) {
      void refreshUnread()
      noticePoll = window.setInterval(refreshUnread, 60_000)
      branches.value = session.staff.branches ?? []
      const saved = Number(sessionStorage.getItem(branchStorageKey.value))
      if (permittedBranches.value.some(branch => branch.id === saved)) branchScope.value = saved
    }
    loaded.value = true
    if (page.value === '/settings' && session.staff?.verified && session.staff.canManageOrganisation) {
      await api.get<SettingsResponse>('/api/v1/organisation/settings', { signal: workspaceRequest.signal }).then(({ data }) => {
        savedSettings.value = { ...data.data }
        settings.value = data.data
        settingsOptions.value = data.options
        const industry = route.query.industry
        if (page.value === '/settings' && route.query.setup === 'organisation' && typeof industry === 'string' && data.options.industries.includes(industry)) {
          settings.value.industry = industry
        }
      })
    }
  } catch (failure) {
    if (workspaceRequest.signal.aborted) return
    if ((failure as { response?: { status?: number } }).response?.status === 401) {
      await router.replace('/login')
    } else {
      error.value = 'The workspace could not be loaded. Refresh to try again.'
    }
  }
})

onUnmounted(() => {
  workspaceRequest.abort()
  desktop.removeEventListener('change', syncNavigation)
  mobile.removeEventListener('change', syncNavigation)
  document.removeEventListener('visibilitychange', refreshUnread)
  window.clearInterval(noticePoll)
})

function metricCount(key: string) {
  return performance.value?.metrics.find(metric => metric.key === key)?.count
}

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
  const draft = settings.value
  const reader = new FileReader()
  reader.onload = () => {
    if (settings.value !== draft) return
    if (typeof reader.result === 'string') draft.logo = reader.result
    error.value = ''
  }
  reader.onerror = () => { error.value = 'The logo could not be read.' }
  reader.readAsDataURL(file)
}

function discardSettings() {
  if (!savedSettings.value) return
  settings.value = { ...savedSettings.value }
  error.value = ''
  notice.value = 'Saved settings restored.'
}

function saveSettings() {
  if (invalidAccent.value) return
  return perform(async () => {
    const { data } = await api.put<SettingsResponse>('/api/v1/organisation/settings', settings.value)
    savedSettings.value = { ...data.data }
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
    await nextTick()
    authenticatorInput.value?.focus()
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

const revoking = ref(false)
const changePasswordOpen = ref(false)
const currentPassword = ref<HTMLInputElement>()
const authenticatorInput = ref<HTMLInputElement>()
const passwordChange = ref({ current_password: '', password: '', password_confirmation: '' })
const mismatch = computed(() => !!passwordChange.value.password_confirmation
  && passwordChange.value.password !== passwordChange.value.password_confirmation)

async function togglePassword() {
  changePasswordOpen.value = !changePasswordOpen.value
  if (!changePasswordOpen.value) {
    passwordChange.value = { current_password: '', password: '', password_confirmation: '' }
    error.value = ''
    return
  }
  await nextTick()
  currentPassword.value?.focus()
}

function changePassword() {
  if (mismatch.value || busy.value) return
  return perform(async () => {
    await api.put('/api/v1/staff/password', passwordChange.value)
    passwordChange.value = { current_password: '', password: '', password_confirmation: '' }
    session.staff = null
    await router.replace({ path: '/login', query: { password: 'changed' } })
  })
}

function revoke() {
  if (!revoking.value || busy.value) return
  return perform(async () => {
    await api.delete('/api/v1/staff/other-sessions')
    revoking.value = false
    notice.value = 'Your other sessions have been revoked.'
  })
}
</script>

<template>
  <a class="skip" href="#content" :inert="isMobile && navigationOpen" @click.prevent="mainContent?.focus()">Skip to content</a>
  <div class="workspace staff-shell" :data-staff-font="session.staff?.branding.font" :class="{ guided, 'navigation-collapsed': !navigationOpen, 'drawer-open': isMobile && navigationOpen }">
    <div v-if="isMobile && navigationOpen" class="staff-drawer-backdrop" aria-hidden="true" @click="toggleNavigation"></div>
    <aside v-if="!guided" class="rail" :role="isMobile ? 'dialog' : undefined" :aria-modal="isMobile && navigationOpen ? true : undefined"
      :aria-label="isMobile ? 'Navigation menu' : undefined" @keydown.esc.stop="isMobile && navigationOpen && toggleNavigation()"
      @keydown.tab="keepDrawerFocus" @click="expandRail">
      <div class="rail-heading">
        <div class="brand">
          <img v-if="session.staff?.branding.logo" class="organisation-logo" :src="session.staff.branding.logo" alt="">
          <span v-else class="mark" aria-hidden="true">Y</span>
          <span class="staff-brand-copy"><span class="brand-name">Yaandu CX</span><small v-if="singleBranch">{{ singleBranch }}</small></span>
        </div>
        <button v-if="isMobile" ref="closeNavigationButton" class="staff-rail-button" type="button" aria-label="Hide navigation menu"
          aria-controls="staff-navigation" :aria-expanded="navigationOpen" @click="toggleNavigation">
          <Icon name="menu" />
        </button>
      </div>
      <nav v-if="session.staff" id="staff-navigation" ref="staffNavigation" aria-label="Staff navigation">
        <div class="nav-group">
          <RouterLink to="/" exact-active-class="selected"><Icon name="home" /><span>Workspace</span></RouterLink>
        </div>
        <div v-if="session.staff.verified" class="nav-group">
          <p class="nav-heading">Daily work</p>
          <WorkspaceSubmenu label="Feedback" icon="inbox" :count="metricCount('feedback_new')" :active="['/feedback-inbox', '/feedback-analysis', '/feedback-channels'].includes(page)">
            <RouterLink to="/feedback-inbox" exact-active-class="selected">Feedback inbox</RouterLink>
            <RouterLink to="/feedback-analysis" exact-active-class="selected">AI classification review</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/feedback-channels" exact-active-class="selected">Feedback channels</RouterLink>
          </WorkspaceSubmenu>
          <WorkspaceSubmenu label="Casework" icon="folder" :active="page === '/casework'">
            <RouterLink :to="{ path: '/casework', query: { view: 'cases' } }" custom v-slot="{ href, navigate }">
              <a :href="href" :class="{ selected: page === '/casework' && !ticketsSelected }"
                :aria-current="page === '/casework' && !ticketsSelected ? 'page' : undefined" @click="navigate"><span>Cases</span><span v-if="metricCount('cases_open') !== undefined" class="staff-nav-count" title="Open cases in this scope" aria-hidden="true">{{ staffCount(metricCount('cases_open')!) }}</span></a>
            </RouterLink>
            <RouterLink :to="{ path: '/casework', query: { view: 'tickets' } }" custom v-slot="{ href, navigate }">
              <a :href="href" :class="{ selected: page === '/casework' && ticketsSelected }"
                :aria-current="page === '/casework' && ticketsSelected ? 'page' : undefined"
                :aria-description="metricCount('tickets_overdue') === undefined ? undefined : metricCount('tickets_overdue') + ' tickets with overdue deadlines'" @click="navigate"><span>Tickets</span><span v-if="metricCount('tickets_overdue') !== undefined" class="staff-nav-count" :class="{ 'staff-nav-count--overdue': metricCount('tickets_overdue')! > 0 }" title="Overdue tickets in this scope" aria-hidden="true">{{ staffCount(metricCount('tickets_overdue')!) }}</span></a>
            </RouterLink>
            <RouterLink to="/casework?view=tickets&queue=escalations">Escalation queue</RouterLink>
          </WorkspaceSubmenu>
          <RouterLink to="/workflow-notices" exact-active-class="selected"><Icon name="bell" /><span>Workflow notices</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canViewReports || session.staff.canViewCapa" class="nav-group">
          <p class="nav-heading">Insights and improvement</p>
          <WorkspaceSubmenu v-if="session.staff.canViewReports" label="Reporting" icon="chart" :active="['/reports', '/dashboards', '/report-builder', '/scheduled-reports'].includes(page)">
            <RouterLink to="/reports" exact-active-class="selected">Reports and actions</RouterLink>
            <RouterLink to="/reports?metric=validation_pending">Customer validation</RouterLink>
            <RouterLink to="/dashboards" exact-active-class="selected">Role dashboards</RouterLink>
            <RouterLink v-if="session.staff.features.report_builder" to="/report-builder" exact-active-class="selected">Report builder</RouterLink>
            <RouterLink v-if="session.staff.features.scheduled_reports" to="/scheduled-reports" exact-active-class="selected">Scheduled reports</RouterLink>
          </WorkspaceSubmenu>
          <RouterLink v-if="session.staff.canViewCapa" to="/improvement" exact-active-class="selected"><Icon name="improve" /><span>Improvement plans</span></RouterLink>
          <RouterLink v-if="session.staff.verified" to="/recognition" exact-active-class="selected"><Icon name="award" /><span>Recognition</span></RouterLink>
          <RouterLink v-if="session.staff.canViewReports && session.staff.features.management_assistant" to="/management-assistant" exact-active-class="selected"><Icon name="assistant" /><span>Management assistant</span></RouterLink>
        </div>
        <div v-if="session.staff.verified || session.staff.canManageOrganisation" class="nav-group">
          <p class="nav-heading">Administration</p>
          <RouterLink v-if="session.staff.canManageOrganisation" to="/staff" exact-active-class="selected"><Icon name="staff" /><span>Staff</span></RouterLink>
          <WorkspaceSubmenu label="Organisation" icon="building" :active="['/organisation', '/settings', '/setup'].includes(page)">
            <RouterLink v-if="session.staff.verified" to="/organisation" exact-active-class="selected">Organisation structure</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/settings" exact-active-class="selected">Organisation settings</RouterLink>
            <RouterLink v-if="session.staff.canManageOrganisation" to="/setup" exact-active-class="selected">Configuration overview</RouterLink>
          </WorkspaceSubmenu>
        </div>
        <details v-if="session.staff.canManageOrganisation" class="nav-group nav-disclosure" :open="systemNavigationActive">
          <summary><Icon name="gear" /><span>System settings</span></summary>
          <div class="nav-disclosure-links">
            <RouterLink to="/workflow-policies" exact-active-class="selected"><Icon name="workflow" /><span>Workflow policies</span></RouterLink>
            <RouterLink to="/operations" exact-active-class="selected"><Icon name="operations" /><span>Operations</span></RouterLink>
            <RouterLink v-if="session.staff.features.managed_connections" to="/integration-connections" exact-active-class="selected"><Icon name="connection" /><span>Integration connections</span></RouterLink>
            <RouterLink to="/notification-templates" exact-active-class="selected"><Icon name="bell" /><span>Notification templates</span></RouterLink>
          </div>
        </details>
      </nav>
      <div v-if="session.staff" class="staff-rail-profile">
        <span class="staff-avatar" aria-hidden="true">{{ initials }}</span>
        <span class="staff-rail-profile-copy"><strong>{{ session.staff.name }}</strong><small>{{ organisation }}</small></span>
      </div>
    </aside>
    <div class="main-column" :inert="isMobile && navigationOpen" :aria-hidden="isMobile && navigationOpen ? true : undefined">
      <header v-if="session.staff && !guided" class="workspace-header">
        <button ref="openNavigationButton" class="staff-rail-button" type="button" aria-controls="staff-navigation"
          :aria-expanded="navigationOpen" :aria-label="navigationOpen ? 'Hide navigation menu' : 'Show navigation menu'" @click="toggleNavigation">
          <Icon name="menu" />
        </button>
        <nav class="staff-breadcrumb" aria-label="Breadcrumb"><span aria-current="page">{{ breadcrumb }}</span></nav>
        <div class="staff-shell-controls" v-if="session.staff.verified">
          <StaffSearch @opening="closeNotices" :key="branchScope ?? 0" :branch="branchScope" :branch-label="branchName ?? 'All permitted branches'" />
          <select v-if="permittedBranches.length" class="staff-branch-select" aria-label="Switch branch"
            :value="branchScope ?? ''" @change="switchBranch">
            <option value="">All permitted branches</option>
            <option v-for="branch in permittedBranches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
          </select>
          <button class="staff-shell-bell" type="button" popovertarget="recent-notices" :aria-label="hasUnread ? 'Workflow notices, unread notices' : 'Workflow notices'">
            <Icon name="bell" /><span v-if="hasUnread" class="staff-unread-dot"></span>
          </button>
          <section ref="recentNotices" id="recent-notices" popover="auto" aria-label="Recent notices">
            <header class="section-heading">
              <h2>Notifications</h2>
              <button v-if="hasUnread" type="button" :disabled="noticeFeed.reading.value"
                @click="noticeFeed.markRead(unreadIds)">Mark recent as read</button>
            </header>
            <p v-if="noticeFeed.denied.value" role="alert">You do not have access to notices.</p>
            <p v-else-if="noticeFeed.error.value" role="alert">{{ noticeFeed.error.value }}
              <button type="button" @click="noticeFeed.refresh(true)">Try again</button>
            </p>
            <p v-else-if="!noticeFeed.loaded.value" role="status">Loading notices…</p>
            <p v-else-if="!noticeFeed.recent.value.length" role="status">No workflow notices.</p>
            <ul v-else class="record-list">
              <li v-for="item in noticeFeed.recent.value.slice(0, 4)" :key="item.id">
                <RouterLink :to="item.ticket_reference ? { path: '/casework', query: { ticket: item.ticket_reference } } : '/workflow-notices'" @click="closeNotices">
                  <Icon :class="{ breached: item.template === 'sla_breached' }" :name="item.template === 'sla_breached' ? 'alert' : 'clock'" />
                  <span><strong v-if="!item.read_at" class="sr-only">Unread</strong>{{ item.message }}
                    <small><template v-if="item.ticket_reference">{{ shortReference('TKT', item.ticket_reference) }} · </template>
                      <time :datetime="item.created_at">{{ staffDate(item.created_at, displayZone) }}</time>
                    </small>
                  </span>
                </RouterLink>
              </li>
            </ul>
            <RouterLink to="/workflow-notices" @click="closeNotices">View all workflow notices →</RouterLink>
          </section>
        </div>
        <details ref="accountMenu" class="account-menu" @keydown.esc.stop="accountMenu?.removeAttribute('open'); accountMenu?.querySelector('summary')?.focus()">
          <summary aria-label="Account menu"><span class="staff-avatar" aria-hidden="true">{{ initials }}</span><span class="account-name">{{ session.staff.name }}</span></summary>
          <div class="account-menu-items">
            <RouterLink to="/account">My account</RouterLink>
            <button type="button" :disabled="busy" @click="perform(async () => { await session.signOut(); await router.push('/login') })">Sign out</button>
          </div>
        </details>
      </header>
      <main id="content" ref="mainContent" tabindex="-1" :style="theme">
        <p v-if="!loaded && !error" role="status">Loading workspace…</p>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="notice" role="status">{{ notice }}</p>
        <template v-if="loaded && session.staff">
          <p v-if="session.staff.canManageOrganisation && page !== '/setup' && typeof route.query.setup === 'string'">
            <RouterLink :to="{ path: '/setup', query: { mode: 'guided', step: route.query.setup } }">Return to guided setup</RouterLink>
          </p>
          <SetupWizard v-if="page === '/' && session.staff.verified && session.staff.canManageOrganisation" banner :industries="[]" />
          <FeedbackInbox v-if="page === '/feedback-inbox' && session.staff.verified" :key="route.fullPath + ':' + (branchScope ?? 0)" :default-branch="branchScope" />
          <WorkflowNotices v-else-if="page === '/workflow-notices' && session.staff.verified" />
          <WorkflowPolicies v-else-if="page === '/workflow-policies' && session.staff.canManageOrganisation" />
          <Recognition v-else-if="page === '/recognition' && session.staff.verified" />
          <ImprovementPlans v-else-if="page === '/improvement' && session.staff.canViewCapa" />
          <ScheduledReports v-else-if="page === '/scheduled-reports' && session.staff.verified && session.staff.features.scheduled_reports" />
          <ManagementAssistant v-else-if="page === '/management-assistant' && session.staff.canViewReports && session.staff.features.management_assistant" />
          <SetupWizard :industries="settingsOptions?.industries ?? []" v-else-if="page === '/setup' && session.staff.verified && session.staff.canManageOrganisation" />
          <NotificationTemplates v-else-if="page === '/notification-templates' && session.staff.canManageOrganisation" />
          <OperationsConsole :key="String(route.query.section)" v-else-if="page === '/operations' && session.staff.canManageOrganisation" />
          <IntegrationConnections v-else-if="page === '/integration-connections' && session.staff.canManageOrganisation && session.staff.features.managed_connections" />
          <RoleDashboards @initial="performance = $event" :key="branchScope ?? 0" :branch-id="branchScope" v-else-if="page === '/dashboards' && session.staff.canViewReports" />
          <ReportBuilder v-else-if="page === '/report-builder' && session.staff.canViewReports && session.staff.features.report_builder" />
          <Reports v-else-if="page === '/reports' && session.staff.canViewReports" :default-branch="branchScope" />
          <Casework v-else-if="page === '/casework' && session.staff.verified" :key="route.fullPath + ':' + (branchScope ?? 0)" :default-branch="branchScope" />
          <FeedbackAnalysis v-else-if="page === '/feedback-analysis' && session.staff.verified" />
          <FeedbackChannels v-else-if="page === '/feedback-channels' && session.staff.verified" />
          <Organisation :key="String(route.query.section)" v-else-if="page === '/organisation' && session.staff.verified" />
          <Staff v-else-if="page === '/staff' && session.staff.canManageOrganisation" />
          <EmptyState class="ui-card" denied icon="lock" v-else-if="['/organisation', '/staff', '/feedback-inbox', '/feedback-channels', '/feedback-analysis', '/casework', '/workflow-policies', '/workflow-notices', '/reports', '/dashboards', '/report-builder', '/improvement', '/recognition', '/scheduled-reports', '/management-assistant', '/integration-connections', '/operations', '/setup', '/notification-templates'].includes(page)"
            title="You do not have access" description="This workspace requires the appropriate role and installation features.">
            <template #actions><RouterLink class="ui-button ui-button--secondary" to="/">Back to workspace</RouterLink></template>
          </EmptyState>
          <template v-else-if="page === '/settings'">
            <header class="ui-page-header">
              <div><h1>Organisation settings</h1><p>Identity, local time and customer-facing branding.</p></div>
              <div v-if="settings && settingsOptions" class="button-row">
                <button type="button" class="secondary" :disabled="busy" @click="discardSettings">Discard changes</button>
                <button form="organisation-profile" class="primary" :disabled="busy || invalidAccent">Save settings</button>
              </div>
            </header>
            <OrganisationTabs v-if="session.staff.canManageOrganisation" />
            <div v-if="settings && settingsOptions" class="profile-layout">
              <form id="organisation-profile" class="ui-card settings-fields" :inert="busy" @submit.prevent="saveSettings">
                <h2>Organisation profile</h2>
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
                <h2>Customer portal</h2>
                <label>Default locale
                  <select v-model="settings.locale"><option value="en">English</option><option value="ta">Tamil</option></select>
                </label>
                <p class="form-help">Default language for customer feedback.</p>
                <h2>Branding</h2>
                <label>Staff interface font
                  <select v-model="settings.font"><option :value="null">Inter (default)</option><option value="montserrat">Montserrat</option><option value="system">System sans-serif</option><option value="serif">Georgia</option></select>
                </label>
                <div class="settings-logo">
                  <img v-if="settings.logo" class="organisation-logo" :src="settings.logo" alt="Organisation logo preview">
                  <label>Organisation logo <input type="file" accept="image/png,image/jpeg,image/webp" @change="selectLogo"></label>
                  <p class="form-help">PNG, JPEG or WebP, up to 256 KB.</p>
                  <button v-if="settings.logo" type="button" class="secondary" @click="settings.logo = null">Remove logo</button>
                </div>
                <label>Brand display name <input v-model="settings.display_name" maxlength="120"></label>
                <div class="accent-field">
                  <label for="brand-accent">Brand accent colour</label>
                  <input id="brand-accent" v-model="settings.accent_colour" :aria-invalid="invalidAccent" :aria-describedby="invalidAccent ? 'accent-help' : undefined" placeholder="#09665f" pattern="#[0-9a-fA-F]{6}" maxlength="7">
                  <span v-if="invalidAccent" id="accent-help" class="error" role="alert">Use # followed by six hexadecimal digits.</span>
                </div>
                <h2>Contact details</h2>
                <label>Address <textarea v-model="settings.address" rows="3" maxlength="500"></textarea></label>
                <label>Website <input v-model="settings.website" type="url" maxlength="255" placeholder="https://example.org"></label>
                <label>Contact email <input v-model="settings.contact_email" type="email" maxlength="254"></label>
                <label>Contact phone <input v-model="settings.contact_phone" type="tel" maxlength="40"></label>
              </form>
              <aside class="ui-card brand-preview" :style="accentTheme(previewAccent)" aria-label="Brand preview">
                <h2>Brand preview</h2>
                <div :lang="settings.locale">
                  <strong><img v-if="settings.logo" class="organisation-logo" :src="settings.logo" alt="">{{ settings.display_name || settings.name }}</strong>
                  <p>{{ portalCopy.title }}</p>
                  <span class="preview-field">{{ portalCopy.message }}</span>
                  <span class="preview-submit">{{ portalCopy.submit }}</span>
                </div>
                <p>Accent colour <code>{{ previewAccent }}</code></p>
              </aside>
            </div>
            <p v-else-if="!error">Sign in with administrator multi-factor authentication to manage this installation.</p>
          </template>
          <template v-else-if="page === '/account'">
            <header class="ui-page-header">
              <div><h1>Profile and security</h1><p>Your details, notifications, sessions and sign-in security.</p></div>
              <button form="preferences" class="primary" :disabled="busy">Save preferences</button>
            </header>
            <div class="account-workspace">
              <form id="preferences" class="ui-card account-preferences" :inert="busy" @submit.prevent="savePreferences">
                <h2>Details</h2>
                <div class="account-identity">
                  <span class="staff-avatar" aria-hidden="true">{{ initials }}</span>
                  <div><strong>{{ session.staff.name }}</strong><small>{{ session.staff.email }}</small></div>
                </div>
                <div v-if="settings?.name || session.staff.branding.display_name" class="account-field">
                  <span>Organisation</span>
                  <strong>{{ settings?.name || organisation }}</strong>
                </div>
                <label>Preferred language
                  <select v-model="session.staff.preferred_locale"><option value="en">English</option><option value="ta">Tamil</option></select>
                </label>
                <h2>Notifications</h2>
                <label class="account-line">Email notifications
                  <input v-model="session.staff.email_notifications" class="account-switch" type="checkbox" role="switch">
                </label>
              </form>
              <div class="ui-card account-security">
                <section aria-labelledby="two-step">
                  <div class="section-heading">
                    <h2 id="two-step">Two-step sign-in</h2>
                    <span v-if="session.staff.mfaEnabled" class="account-verified">Authenticator enabled</span>
                    <span v-else class="queue-status">Setup required</span>
                  </div>
                  <form v-if="!session.staff.mfaEnabled && !secret" @submit.prevent="enrol">
                    <p>Confirm your password to set up an authenticator app.</p>
                    <label>Confirm your password <input v-model="password" type="password" autocomplete="current-password" required></label>
                    <button class="primary" :disabled="busy">Set up an authenticator</button>
                  </form>
                  <form v-else-if="secret" @submit.prevent="confirm">
                    <p>Add this key to your authenticator app. Keep it private.</p>
                    <code>{{ secret }}</code>
                    <label>Authenticator code <input ref="authenticatorInput" v-model="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
                    <button class="primary" :disabled="busy">Confirm authenticator</button>
                  </form>
                  <p v-else-if="!session.staff.verified">Sign out and sign in again with your authenticator to verify this session.</p>
                  <ul v-if="recovery.length" class="recovery" aria-label="Recovery codes"><li v-for="item in recovery" :key="item"><code>{{ item }}</code></li></ul>
                </section>
                <section aria-labelledby="sessions-heading">
                  <h2 id="sessions-heading">Sessions</h2>
                  <div class="account-line"><strong>This device</strong>
                    <span v-if="session.staff.verified" class="account-verified">Verified</span>
                    <span v-else class="queue-status">Not verified</span>
                  </div>
                  <button v-if="session.staff.verified" type="button" class="secondary" :disabled="busy" @click="error = ''; revoking = true">Sign out other sessions</button>
                </section>
                <section v-if="session.staff.verified" aria-labelledby="password-section">
                  <div class="section-heading">
                    <h2 id="password-section">Password</h2>
                    <button type="button" class="secondary" :disabled="busy" :aria-expanded="changePasswordOpen" @click="togglePassword">{{ changePasswordOpen ? 'Cancel password change' : 'Change password' }}</button>
                  </div>
                  <form v-if="changePasswordOpen" @submit.prevent="changePassword">
                    <p>Use at least 12 characters. Changing your password signs you out on all devices.</p>
                    <label>Current password <input ref="currentPassword" v-model="passwordChange.current_password" type="password" autocomplete="current-password" required></label>
                    <label>New password <input v-model="passwordChange.password" type="password" autocomplete="new-password" minlength="12" maxlength="255" required></label>
                    <label>Confirm new password <input v-model="passwordChange.password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="255" :aria-invalid="mismatch" :aria-describedby="mismatch ? 'password-mismatch' : undefined" required></label>
                    <p v-if="mismatch" id="password-mismatch" class="error" role="alert">Passwords do not match.</p>
                    <button class="primary" :disabled="busy || mismatch">Save new password</button>
                  </form>
                </section>
              </div>
            </div>
            <ConfirmDialog v-if="revoking && session.staff.verified" title="Sign out other sessions?" confirm-label="Confirm sign out"
              :busy="busy" :error="error" @dismiss="revoking = false; error = ''" @confirm="revoke">
              <p>This device will stay signed in. All your other sessions will end.</p>
            </ConfirmDialog>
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
              <DailyWork :key="branchScope ?? 0" :branch-id="branchScope" :mobile="isMobile" :name="session.staff.name" :branch="singleBranch" :can-view-reports="session.staff.canViewReports" />
            </template>
          </template>
        </template>
          <p v-if="loaded && session.staff?.verified && !guided" class="staff-record-meta">Time zone: {{ displayZone }}</p>
      </main>
      <nav v-if="isMobile && session.staff?.verified && !guided" class="staff-shortcuts" aria-label="Mobile navigation">
        <RouterLink to="/"><Icon name="home" />Home</RouterLink>
        <RouterLink to="/feedback-inbox"><Icon name="inbox" />Inbox</RouterLink>
        <RouterLink to="/casework?view=tickets" custom v-slot="{ href, navigate }">
          <a :href="href" :aria-current="page === '/casework' && ticketsSelected ? 'page' : undefined" @click="navigate">
            <Icon name="folder" />Tickets
          </a>
        </RouterLink>
        <RouterLink v-if="session.staff.canViewReports" to="/reports"><Icon name="chart" />Reports</RouterLink>
        <RouterLink to="/workflow-notices"><Icon name="bell" />Notices</RouterLink>
      </nav>
    </div>
  </div>
</template>

<style scoped>
.accent-field { display: grid; gap: .375rem; align-content: start; }
.workspace.staff-shell.guided { grid-template-columns: minmax(0, 1fr); background: var(--staff-canvas); }
.workspace.staff-shell.guided .main-column { grid-column: 1; }
.workspace.staff-shell.guided #content { max-width: 76rem; margin-inline: auto; }
.account-workspace { align-items: stretch; gap: 1rem; }
.account-preferences { align-content: start; }
.account-workspace > .ui-card { min-width: 0; overflow-wrap: anywhere; }
.account-workspace :is(h2, p) { margin: 0; }
.account-workspace h2 { font-size: 1rem; }
.account-preferences, .account-security section, .account-security form { display: grid; gap: 1rem; }
.account-security :is(section, form) > button { justify-self: start; }
.account-preferences h2:not(:first-child), .account-security section + section { border-top: 1px solid var(--staff-border); padding-top: 1.125rem; margin-top: .25rem; }
.account-security section + section { margin-top: 1.125rem; }
.account-preferences .account-identity { margin: 0; }
.account-field { display: grid; gap: .375rem; }
.account-field strong { font-weight: 500; background: var(--staff-canvas); padding: .75rem; border-radius: .5rem; }
.account-workspace .account-line { display: flex; align-items: center; justify-content: space-between; gap: .75rem; min-height: 2.75rem; }
.account-workspace .account-verified { margin: 0; font-size: .8125rem; }
.account-workspace .account-switch { appearance: none; width: 2.75rem; min-width: 2.75rem; height: 1.625rem; min-height: 0; margin: 0; padding: .1875rem; border: 0; border-radius: 2rem; background: var(--staff-muted); cursor: pointer; }
.account-switch::before { content: ''; display: block; width: 1.25rem; height: 1.25rem; background: var(--staff-surface); border-radius: 50%; }
.account-workspace .account-switch:checked { background: var(--staff-accent); }
.account-switch:checked::before { transform: translateX(1.125rem); }
@media (forced-colors: active) {
  .account-workspace .account-switch { appearance: auto; }
  .account-switch::before { display: none; }
}
@media (max-width: 719px) {
  .account-workspace { grid-template-columns: minmax(0, 1fr); }
}
</style>
