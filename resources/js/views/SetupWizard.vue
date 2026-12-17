<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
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

defineProps<{ industries: string[] }>()
const industry = ref('')
const route = useRoute()
const setup = ref<Setup>()
const error = ref('')
const busy = ref(false)
const heading = ref<HTMLHeadingElement>()
const steps = [
  { id: 'administrator', title: 'Administrator', destination: '/account', action: 'Open my account' },
  { id: 'organisation', title: 'Organisation and branding', destination: '/settings', action: 'Edit organisation settings' },
  { id: 'structure', title: 'Branches and departments', destination: '/organisation', action: 'Configure organisation structure' },
  { id: 'channels', title: 'Feedback channels', destination: '/feedback-channels', action: 'Configure feedback channels' },
  { id: 'services', title: 'Email and classification', destination: '/operations', action: 'View service settings' },
  { id: 'workflow', title: 'Workflow and SLA', destination: '/workflow-policies', action: 'Review workflow policies' },
  { id: 'review', title: 'Review setup', destination: '/operations', action: 'Open operations' },
]
const index = computed(() => Math.max(0, steps.findIndex(step => step.id === route.query.step)))
const step = computed(() => steps[index.value])
const missing = computed(() => {
  if (!setup.value) return []
  return ([
    [setup.value.administrator_verified, 'Verify the administrator account.'],
    [setup.value.active_branches > 0, 'Create an active branch.'],
    [setup.value.active_departments > 0, 'Create an active department or apply a template to an active branch.'],
    [setup.value.default_workflow !== null, 'Publish a default workflow and SLA policy.'],
  ] as const).filter(([complete]) => !complete).map(([, instruction]) => instruction)
})

const stepStatus = computed<Record<string, string | undefined>>(() => setup.value ? {
  administrator: setup.value.administrator_verified ? 'Complete' : 'Action needed',
  structure: setup.value.active_branches > 0 && setup.value.active_departments > 0 ? 'Complete' : 'Action needed',
  channels: setup.value.active_channels > 0 ? 'Configured' : 'Optional',
  workflow: setup.value.default_workflow ? 'Complete' : 'Action needed',
  review: missing.value.length ? 'Action needed' : 'Ready to review',
} : {})
const nextRequiredStep = computed(() => steps.find(item => item.id !== 'review' && stepStatus.value[item.id] === 'Action needed'))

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

onMounted(load)
watch(index, async () => {
  await nextTick()
  heading.value?.focus()
})
</script>

<template>
  <h1>Guided setup</h1>
  <p v-if="busy" role="status">Checking setup…</p>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <button v-if="error" class="secondary" type="button" :disabled="busy" @click="load">Retry setup check</button>
  <template v-if="setup">
    <p v-if="nextRequiredStep && nextRequiredStep.id !== step.id">
      <RouterLink class="secondary" :to="{ path: '/setup', query: { step: nextRequiredStep.id } }">Continue setup</RouterLink>
    </p>
    <div class="setup-layout">
      <nav aria-label="Setup steps">
        <ol class="setup-steps">
          <li v-for="item in steps" :key="item.id">
            <RouterLink :to="{ path: '/setup', query: { step: item.id } }" :aria-current="item.id === step.id ? 'step' : undefined">{{ item.title }}<span v-if="stepStatus[item.id]" class="setup-step-status">{{ stepStatus[item.id] }}</span></RouterLink>
          </li>
        </ol>
      </nav>
      <div>
        <section class="ui-card" aria-labelledby="setup-step">
          <p class="staff-record-meta">Step {{ index + 1 }} of {{ steps.length }}</p>
          <h2 id="setup-step" ref="heading" tabindex="-1">{{ step.id === 'organisation' ? 'Choose your industry' : step.title }}</h2>
          <template v-if="step.id === 'administrator'">
            <p>Your administrator session has a verified authenticator. Review recovery codes and account security before sharing access with staff.</p>
          </template>
          <template v-else-if="step.id === 'organisation'">
            <p>Select an industry and review the change in organisation settings before saving.</p>
            <div class="industry-options" role="group" aria-label="Choose your industry">
              <button v-for="option in industries" :key="option" type="button" class="secondary" :aria-pressed="industry === option" @click="industry = option">{{ option }}</button>
            </div>
            <p><strong>{{ setup.organisation.name }}</strong> · {{ setup.organisation.industry }} · {{ setup.organisation.timezone }}</p>
            <p>Display name {{ setup.organisation.display_name || setup.organisation.name }}</p>
            <p>{{ setup.organisation.accent_colour ? 'Custom accent colour' : 'Default accent colour' }}</p>
          </template>
          <template v-else-if="step.id === 'structure'">
            <p>{{ setup.active_branches }} active branches · {{ setup.active_departments }} active departments</p>
            <p>Create a branch, add departments, or select a branch and apply an industry template.</p>
          </template>
          <template v-else-if="step.id === 'channels'">
            <p>{{ setup.active_channels }} active QR or website channels</p>
            <p>Direct feedback is available when a branch is active. Configure separate channels for QR codes or embedded website forms.</p>
          </template>
          <template v-else-if="step.id === 'services'">
            <p>Email transport {{ setup.mail_transport || 'Unspecified' }}</p>
            <p>Feedback classification {{ setup.classification_enabled ? (setup.classifier_service ? 'uses the configured service' : 'uses local rules') : 'is disabled' }}.</p>
            <p>The deployment operator configures email and classifier settings in the application environment.</p>
          </template>
          <template v-else-if="step.id === 'workflow'">
            <p v-if="setup.default_workflow">{{ setup.default_workflow.name }} · Version {{ setup.default_workflow.version }}</p>
            <p v-else>No default workflow is published.</p>
            <p>Review transitions, approvers, deadlines and escalation levels before publishing.</p>
          </template>
          <template v-else>
            <p v-if="missing.length === 0">The core setup checks passed. Review pilot acceptance separately before going live.</p>
            <ul v-else><li v-for="instruction in missing" :key="instruction">{{ instruction }}</li></ul>
          </template>
          <p><RouterLink class="ui-button ui-button--primary" :to="{ path: step.destination, query: { setup: step.id, industry: step.id === 'organisation' ? industry : undefined } }">{{ step.action }}</RouterLink></p>
        </section>
        <div class="setup-links">
          <RouterLink v-if="index > 0" :to="{ path: '/setup', query: { step: steps[index - 1].id } }">Previous step</RouterLink>
          <RouterLink v-if="index < steps.length - 1" :to="{ path: '/setup', query: { step: steps[index + 1].id } }">Next step</RouterLink>
        </div>
      </div>
    </div>
  </template>
</template>

<style scoped>
.setup-steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: .5rem; padding: 0; margin-bottom: 1rem; }
.setup-steps a { display: grid; gap: .25rem; text-decoration: none; background: var(--surface); border: 1px solid var(--border); border-radius: .5rem; padding: .625rem .75rem; }
.setup-steps [aria-current=step] { background: var(--accent-soft); }
.setup-step-status { font-size: .8125rem; color: var(--muted); }
.setup-steps [aria-current=step] { font-weight: 700; }
.setup-links { display: flex; flex-wrap: wrap; gap: 1rem; margin-top: 1rem; }
.setup-steps { list-style: none; }
.setup-steps [aria-current=step] { border-color: var(--accent); }
.setup-links { justify-content: space-between; }
@media (min-width: 950px) {
  .setup-layout { display: grid; grid-template-columns: 15rem minmax(0, 1fr); gap: 24px; align-items: start; }
  .setup-steps { margin: 0; grid-template-columns: 1fr; }
}
.industry-options { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: 10px; margin-block: 18px; }
.industry-options .secondary { text-align: left; min-height: 46px; }
.industry-options .secondary[aria-pressed=true] { border: 2px solid var(--accent); color: var(--accent); background: var(--accent-soft); }
</style>
