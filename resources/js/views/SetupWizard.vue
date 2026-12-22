<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import OrganisationTabs from '../components/OrganisationTabs.vue'
import { api, errorMessage } from '../session'

type Setup = {
  administrator_verified: boolean
  organisation: { name: string; industry: string; timezone: string; display_name: string | null; accent_colour: string | null }
  active_branches: number
  active_departments: number
  active_channels: number
  mail_transport: string | null
  classification_enabled: boolean
  classifier_service: boolean
  default_workflow: { name: string; version: number } | null
}

defineProps<{ industries: string[]; banner?: boolean }>()
const mailStatus = computed(() => {
  const transport = setup.value?.mail_transport
  if (!transport) return 'Not configured'
  if (transport === 'array' || transport === 'log') return 'Delivery off'
  return transport === 'smtp' ? 'SMTP configured' : 'Configured'
})
const industry = ref('')
const route = useRoute()
const setup = ref<Setup>()
const error = ref('')
const busy = ref(false)
const heading = ref<HTMLHeadingElement>()
const stepList = ref<HTMLOListElement>()
const review = { id: 'review', title: 'Review setup', destination: '/operations', action: 'Open operations' }
const steps = [
  { id: 'profile', title: 'Organisation', destination: '/settings', action: 'Edit organisation settings' },
  { id: 'organisation', title: 'Industry', destination: '/settings', action: 'Continue' },
  { id: 'administrator', title: 'Administrator', destination: '/account', action: 'Open my account' },
  { id: 'structure', title: 'Branch', destination: '/organisation', action: 'Configure organisation structure' },
  { id: 'departments', title: 'Departments', destination: '/organisation', action: 'Configure departments' },
  { id: 'branding', title: 'Branding', destination: '/settings', action: 'Edit branding' },
  { id: 'services', title: 'Email', destination: '/operations', action: 'Open operations' },
  { id: 'ai', title: 'AI', destination: '/operations', action: 'Review classification' },
  { id: 'channels', title: 'Feedback channels', destination: '/feedback-channels', action: 'Configure feedback channels' },
  { id: 'workflow', title: 'Workflows', destination: '/workflow-policies', action: 'Review workflow policies' },
  { id: 'deadlines', title: 'Deadlines (SLA)', destination: '/workflow-policies', action: 'Review deadlines' },
]
const index = computed(() => route.query.step === review.id ? steps.length : Math.max(0, steps.findIndex(item => item.id === route.query.step)))
const step = computed(() => steps[index.value] ?? review)
const missing = computed(() => {
  if (!setup.value) return []
  return ([
    [setup.value.organisation.name && setup.value.organisation.timezone, 'Check organisation settings.'],
    [setup.value.organisation.industry, 'Choose an industry.'],
    [setup.value.administrator_verified, 'Verify the administrator account.'],
    [setup.value.active_branches > 0, 'Create an active branch.'],
    [setup.value.active_departments > 0, 'Create an active department or apply a template to an active branch.'],
    [setup.value.default_workflow !== null, 'Publish a default workflow and SLA policy.'],
  ] as const).filter(([complete]) => !complete).map(([, instruction]) => instruction)
})

const stepStatus = computed<Record<string, string | undefined>>(() => setup.value ? {
  profile: setup.value.organisation.name && setup.value.organisation.timezone ? 'Configured' : 'Action needed',
  organisation: setup.value.organisation.industry ? 'Configured' : 'Action needed',
  branding: setup.value.organisation.accent_colour || setup.value.organisation.display_name ? 'Custom' : 'Default',
  services: mailStatus.value,
  ai: setup.value.classification_enabled ? (setup.value.classifier_service ? 'Service' : 'Local rules') : 'Disabled',
  deadlines: setup.value.default_workflow ? 'Version ' + setup.value.default_workflow.version : 'Action needed',
  administrator: setup.value.administrator_verified ? 'Complete' : 'Action needed',
  structure: setup.value.active_branches > 0 ? 'Complete' : 'Action needed',
  departments: setup.value.active_departments > 0 ? 'Complete' : 'Action needed',
  channels: setup.value.active_channels > 0 ? 'Configured' : 'Optional',
  workflow: setup.value.default_workflow ? 'Complete' : 'Action needed',
  review: missing.value.length ? 'Action needed' : 'Ready to review',
} : {})
const nextRequiredStep = computed(() => steps.find(item => stepStatus.value[item.id] === 'Action needed'))

const guided = computed(() => route.query.mode === 'guided')
const wizardLink = (step: string) => ({ path: '/setup', query: { mode: 'guided', step } })
const groups = [
  { title: 'Organisation', ids: ['profile', 'organisation', 'branding', 'administrator'] },
  { title: 'Structure and intake', ids: ['structure', 'departments', 'channels'] },
  { title: 'Services and policies', ids: ['services', 'ai', 'workflow', 'deadlines'] },
].map(group => ({ ...group, items: group.ids.map(id => steps.find(item => item.id === id)!) }))
const values = computed<Record<string, string>>(() => {
  const data = setup.value!
  return {
    profile: data.organisation.name, organisation: data.organisation.industry,
    branding: data.organisation.display_name || stepStatus.value.branding!,
    administrator: data.administrator_verified ? 'Verified' : 'Verification required',
    structure: String(data.active_branches) + ' active',
    departments: String(data.active_departments) + ' active',
    channels: String(data.active_channels) + ' active',
    services: mailStatus.value, ai: stepStatus.value.ai!,
    workflow: data.default_workflow?.name || 'Not published',
    deadlines: data.default_workflow ? 'Version ' + data.default_workflow.version : 'Not published',
  }
})

async function load() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    setup.value = (await api.get<Setup>('/api/v1/operations/setup')).data
    industry.value = setup.value.organisation.industry
  } catch (failure) {
    error.value = errorMessage(failure, 'Could not check setup. Try again.')
  } finally {
    busy.value = false
  }
}

function revealStep() {
  const list = stepList.value
  const link = list?.querySelector<HTMLElement>('[aria-current=step]')
  if (list && link && list.scrollWidth > list.clientWidth) {
    list.scrollLeft += link.getBoundingClientRect().left - list.getBoundingClientRect().left
  }
}

onMounted(async () => {
  await load()
  await nextTick()
  revealStep()
})
watch([index, guided], async () => {
  await nextTick()
  revealStep()
  heading.value?.focus()
  if (!guided.value) document.querySelector<HTMLElement>('#configuration-title')?.focus()
})
</script>

<template>
  <template v-if="banner">
    <aside v-if="setup && nextRequiredStep" class="ui-card setup-reminder" aria-label="Organisation setup">
      <div><strong>Finish organisation setup</strong><p>{{ missing[0] }}</p></div>
      <RouterLink class="ui-button ui-button--primary" :to="wizardLink(nextRequiredStep.id)">Resume setup</RouterLink>
    </aside>
  </template>
  <template v-else>
    <h1 v-if="guided" class="sr-only">Guided setup</h1>
    <template v-else>
      <header class="configuration-title">
        <div>
          <h1 id="configuration-title" tabindex="-1">Configuration overview</h1>
          <p v-if="setup">{{ setup.organisation.name }} · {{ setup.organisation.timezone }}</p>
        </div>
        <RouterLink v-if="setup" class="ui-button ui-button--primary" :to="wizardLink(nextRequiredStep?.id ?? 'review')">{{ nextRequiredStep ? 'Resume setup' : 'Review organisation setup' }}</RouterLink>
      </header>
      <OrganisationTabs />
    </template>
    <p v-if="busy" role="status">Checking setup…</p>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <button v-if="error" class="secondary" type="button" :disabled="busy" @click="load">Retry setup check</button>
    <div v-if="setup && !guided" class="configuration-grid">
      <section v-for="group in groups" :key="group.title" class="ui-card configuration-panel">
        <h2>{{ group.title }}</h2>
        <RouterLink v-for="item in group.items" :key="item.id" class="configuration-row"
          :to="item.id === 'ai' ? '/operations?section=ai' : item.destination">
          <span><strong>{{ item.title }}</strong>
            <small :class="{ pending: stepStatus[item.id] === 'Action needed' }">{{ stepStatus[item.id] === 'Action needed' ? 'Action needed' : values[item.id] }}</small>
          </span>
          <span aria-hidden="true">→</span>
        </RouterLink>
      </section>
    </div>
    <template v-else-if="setup">
      <p v-if="nextRequiredStep && nextRequiredStep.id !== step.id">
        <RouterLink class="secondary" :to="wizardLink(nextRequiredStep.id)">Continue setup</RouterLink>
      </p>
      <div class="setup-layout">
        <nav aria-label="Setup steps">
          <RouterLink class="setup-brand" to="/" aria-label="Return to workspace"><b>Y</b> Yaandu CX · Setup</RouterLink>
          <ol ref="stepList" class="setup-steps">
            <li v-for="(item, position) in steps" :key="item.id">
              <RouterLink :to="wizardLink(item.id)" :aria-current="item.id === step.id ? 'step' : undefined"><span>{{ position + 1 }} {{ item.title }}</span><span v-if="stepStatus[item.id]" class="setup-step-status">{{ stepStatus[item.id] }}</span></RouterLink>
            </li>
          </ol>
          <RouterLink class="review-link" :aria-current="step === review ? 'page' : undefined" :to="wizardLink(review.id)">Review setup</RouterLink>
        </nav>
        <div>
          <section class="ui-card" aria-labelledby="setup-step">
            <RouterLink class="setup-exit" to="/setup">Exit to configuration overview</RouterLink>
            <p v-if="step !== review" class="staff-record-meta">Step {{ index + 1 }} of {{ steps.length }}</p>
            <h2 id="setup-step" ref="heading" tabindex="-1">{{ step.id === 'organisation' ? 'Choose your industry' : step.title }}</h2>
            <template v-if="step.id === 'profile'">
              <p>{{ setup.organisation.name }} · {{ setup.organisation.timezone }}</p>
            </template>
            <template v-else-if="step.id === 'administrator'">
              <p v-if="!setup.administrator_verified">Verify your administrator account.</p>
              <p v-else>Your administrator session has a verified authenticator. Review recovery codes and account security before sharing access with staff.</p>
            </template>
            <template v-else-if="step.id === 'organisation'">
              <p>Select an industry and review the change in organisation settings before saving.</p>
              <div class="industry-options" role="group" aria-label="Choose your industry">
                <button v-for="option in industries" :key="option" type="button" class="secondary" :aria-pressed="industry === option" @click="industry = option">{{ option }}</button>
              </div>
              <div class="industry-note">
                <strong>{{ industry || 'Industry' }} settings</strong>
                <p>Saved industry · {{ setup.organisation.industry || 'Unspecified' }}</p>
                <p>Apply department templates separately in Departments. Existing branches and departments stay unchanged.</p>
              </div>
            </template>
            <template v-else-if="step.id === 'branding'">
              <p>Display name {{ setup.organisation.display_name || setup.organisation.name }}</p>
              <p>{{ setup.organisation.accent_colour ? 'Custom accent colour' : 'Default accent colour' }}</p>
            </template>
            <template v-else-if="step.id === 'structure'">
              <p>Active branches · {{ setup.active_branches }}</p>
            </template>
            <template v-else-if="step.id === 'departments'">
              <p>Active departments · {{ setup.active_departments }}</p>
              <p>Create a branch, add departments, or select a branch and apply an industry template.</p>
            </template>
            <template v-else-if="step.id === 'channels'">
              <p>{{ setup.active_channels }} active QR or website channels</p>
              <p>Direct feedback is available when a branch is active. Configure separate channels for QR codes or embedded website forms.</p>
            </template>
            <template v-else-if="step.id === 'services'">
              <p>Email · {{ mailStatus }}</p>
              <p>The deployment operator manages email delivery.</p>
            </template>
            <template v-else-if="step.id === 'ai'">
              <p>Feedback classification {{ setup.classification_enabled ? (setup.classifier_service ? 'uses the configured service' : 'uses local rules') : 'is disabled' }}.</p>
              <p>The deployment operator configures classifier settings in the application environment.</p>
            </template>
            <template v-else-if="step.id === 'workflow' || step.id === 'deadlines'">
              <p v-if="setup.default_workflow">{{ setup.default_workflow.name }} · Version {{ setup.default_workflow.version }}</p>
              <p v-else>No default workflow is published.</p>
              <p>Review transitions, approvers, deadlines and escalation levels before publishing.</p>
            </template>
            <template v-else>
              <p v-if="missing.length === 0">The core setup checks passed. Review pilot acceptance separately before going live.</p>
              <ul v-else><li v-for="instruction in missing" :key="instruction">{{ instruction }}</li></ul>
            </template>
            <div class="setup-links">
              <RouterLink v-if="index" class="secondary" :to="wizardLink(steps[index - 1].id)">Back</RouterLink>
              <RouterLink v-if="index < steps.length" :to="wizardLink(steps[index + 1]?.id ?? review.id)">Next step</RouterLink>
              <RouterLink class="ui-button ui-button--primary" :to="{ path: step.destination, query: { setup: step.id, section: step.id === 'ai' ? 'ai' : undefined, industry: step.id === 'organisation' ? industry : undefined } }">{{ step.action }}</RouterLink>
            </div>
          </section>
        </div>
      </div>
    </template>
  </template>
</template>

<style scoped>
.configuration-title, .setup-reminder, .configuration-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
.configuration-title p, .setup-reminder p { margin: .3rem 0 0; color: var(--staff-muted); }
.setup-reminder { margin-bottom: 1rem; border-inline-start: 4px solid var(--staff-accent); }
.configuration-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: 1rem; align-items: start; }
.configuration-panel { min-width: 0; }
.configuration-panel h2 { margin: 0 0 .75rem; font-size: 1.05rem; }
.configuration-panel .configuration-row { flex-wrap: nowrap; padding: .9rem .25rem; border-top: 1px solid var(--staff-border); color: var(--staff-text); text-decoration: none; }
.configuration-row span:first-child { min-width: 0; overflow-wrap: anywhere; }
.configuration-row span:last-child { color: var(--staff-accent); font-size: 1.15rem; }
.configuration-row small { display: block; margin-top: .2rem; color: var(--staff-muted); font-size: .85rem; }
.configuration-row small.pending { color: var(--staff-warning-text); }
.configuration-row:hover strong, .configuration-row:focus-visible strong { text-decoration: underline; color: var(--staff-accent); }
.setup-exit { display: inline-flex; align-items: center; min-height: 44px; margin-bottom: .75rem; }
.setup-layout .ui-card { padding: clamp(1rem, 3vw, 2rem); }
.setup-links { border-top: 1px solid var(--staff-border); padding-top: 1rem; }
.setup-links a { min-height: 44px; display: inline-flex; align-items: center; }
.setup-links .ui-button { margin-inline-start: auto; }
@media (max-width: 600px) {
  .setup-links .ui-button, .setup-reminder .ui-button, .configuration-title .ui-button { width: 100%; justify-content: center; }
}

.setup-brand, .setup-steps a, .review-link { display: flex; align-items: center; gap: .5rem; text-decoration: none; }
.setup-brand { color: inherit; font-weight: 700; margin-bottom: 1rem; }
.setup-brand b { padding: .35rem .65rem; border-radius: .65rem; background: var(--staff-accent); color: var(--staff-surface); }
.setup-steps { list-style: none; margin: 0; padding: 0; }
.setup-steps a { justify-content: space-between; min-height: 2.75rem; padding: .5rem; border-radius: .5rem; color: var(--staff-text); }
.setup-steps [aria-current=step] { background: var(--accent-soft); font-weight: 700; color: var(--accent); }
.setup-step-status { font-size: .75rem; color: var(--muted); }
.review-link { min-height: 2.75rem; padding-inline: .5rem; }
.setup-links { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: flex-start; align-items: center; margin-top: 1.25rem; }
.setup-links .secondary { display: inline-flex; align-items: center; text-decoration: none; }
.setup-layout h2 { font-size: 1.5rem; }
.industry-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; margin-block: 1.5rem; }
.industry-options .secondary { text-align: start; white-space: normal; overflow-wrap: anywhere; min-height: 3rem; }
.industry-options .secondary[aria-pressed=true] { border: 2px solid var(--accent); color: var(--accent); background: var(--accent-soft); }
.industry-note { padding: 1rem; background: var(--staff-surface); border: 1px solid var(--staff-border); border-radius: .75rem; }
.industry-note p { margin: .5rem 0 0; }
@media (min-width: 950px) {
  .setup-layout { display: grid; grid-template-columns: 16rem minmax(0, 1fr); gap: 2rem; align-items: start; }
  .industry-options { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (max-width: 949px) {
  .setup-steps { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; }
  .setup-steps li { flex: 0 0 25%; scroll-snap-align: start; }
  .setup-steps a { display: grid; gap: .25rem; height: 100%; align-content: space-between; }
}
@media (max-width: 660px) {
  .setup-steps li { flex-basis: 50%; }
}
</style>
