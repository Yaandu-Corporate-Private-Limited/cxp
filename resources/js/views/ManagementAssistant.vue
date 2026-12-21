<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../session'
import DateField from '../components/staff-ui/DateField.vue'
import { staffReportPeriod } from '../staff-display'
import { caseError } from '../casework/types'

type Scope = { id: number; name: string }
type Catalogue = { questions: Record<string, string>; branches: Scope[]; departments: (Scope & { branch_id: number })[] }
type Answer = { answer: string; period?: { from: string; to: string }; sources: { label: string; path: string; query: Record<string, string | number> }[] }
const endpoint = '/api/v1/management-assistant'
const route = useRoute()
const catalogue = ref<Catalogue>()
const question = ref('')
const branch = ref<number>()
const department = ref<number>()
const from = ref('')
const to = ref('')
const plan = ref('')
const result = ref<Answer>()
const busy = ref(false)
const error = ref('')
const planQuestion = computed(() => catalogue.value?.questions.improvement)
const asksPlan = computed(() => !!planQuestion.value && question.value.trim().replace(/\?+$/, '').toLowerCase() === planQuestion.value.replace(/\?+$/, '').toLowerCase())
const departments = computed(() => catalogue.value?.departments.filter(item => !branch.value || item.branch_id === branch.value) ?? [])

onMounted(async () => {
  try {
    catalogue.value = (await api.get<Catalogue>(endpoint)).data
    if (typeof route.query.plan === 'string' && /^[0-9A-Z]{26}$/.test(route.query.plan)) {
      plan.value = route.query.plan
      question.value = planQuestion.value ?? ''
    }
  } catch (failure) {
    error.value = caseError(failure, 'The management assistant could not be loaded.')
  }
})

watch([question, branch, department, from, to, plan], () => {
  result.value = undefined
  error.value = ''
})

async function ask() {
  busy.value = true
  error.value = ''
  result.value = undefined
  try {
    const { data } = await api.post<Answer>(endpoint + '/answer', {
      question: question.value, ...(asksPlan.value ? { plan_reference: plan.value || undefined } : {
        branch_id: branch.value, department_id: department.value, from: from.value || undefined, to: to.value || undefined,
      }),
    })
    result.value = data
  } catch (failure) {
    error.value = caseError(failure, 'This question could not be answered.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <header class="queue-heading"><div><h1>Management assistant</h1><p class="staff-page-description">Ask about the records you have permission to view.</p></div></header>
  <p v-if="error" class="error" role="alert">{{ error }}</p>
  <p v-if="!catalogue && !error" role="status">Loading supported questions…</p>
  <div v-if="catalogue" class="assistant-layout">
    <form class="panel task-form assistant-form" @submit.prevent="ask">
      <div class="assistant-prompts">
        <h2>Start with a question</h2>
        <div class="button-row">
          <button v-for="example in Object.values(catalogue.questions).slice(0, 3)" :key="example" type="button" class="secondary" :aria-pressed="question === example" :disabled="busy" @click="question = example">{{ example }}</button>
        </div>
      </div>
      <label>Suggested question
        <select :value="Object.values(catalogue.questions).includes(question) ? question : ''" :disabled="busy" @change="question = ($event.target as HTMLSelectElement).value">
          <option value="">Choose a supported question</option>
          <option v-for="example in catalogue.questions" :key="example" :value="example">{{ example }}</option>
        </select>
      </label>
      <label>Question <input v-model="question" maxlength="200" required :disabled="busy"></label>
      <label v-if="asksPlan">Improvement plan reference <input v-model="plan" maxlength="26" required :disabled="busy"></label>
      <div v-else class="task-fields">
          <DateField v-model="from" label="From (UTC)" :disabled="busy" />
          <DateField v-model="to" label="To (UTC)" :disabled="busy" />
          <label>Branch
            <select v-model="branch" :disabled="busy" @change="department = undefined">
              <option :value="undefined">All permitted branches</option>
              <option v-for="item in catalogue.branches" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select>
          </label>
          <label>Department
            <select v-model="department" :disabled="busy">
              <option :value="undefined">All permitted departments</option>
              <option v-for="item in departments" :key="item.id" :value="item.id">{{ item.name }}<template v-if="!branch"> · {{ catalogue.branches.find(site => site.id === item.branch_id)?.name }}</template></option>
            </select>
          </label>
      </div>
      <button class="primary" :disabled="busy || !question.trim()">Ask question</button>
    </form>
    <p v-if="busy" role="status">Checking authorised records…</p>
    <section v-if="result" class="panel workspace-surface assistant-answer workspace-reveal" aria-labelledby="assistant-answer">
      <h2 id="assistant-answer">Answer</h2><span class="staff-record-meta">Read only</span>
      <p v-if="result.period" class="staff-record-meta">{{ staffReportPeriod(result.period.from, result.period.to) }}</p>
      <p role="status">{{ result.answer }}</p>
      <template v-if="result.sources.length">
        <h3>Sources</h3>
        <ul class="record-list">
          <li v-for="source in result.sources" :key="source.label"><RouterLink :to="{ path: source.path, query: source.query }">{{ source.label }}</RouterLink></li>
        </ul>
      </template>
    </section>
  </div>
</template>

<style scoped>
.assistant-layout { display: grid; gap: .875rem; align-items: start; }
.assistant-prompts {
  display: grid;
  gap: .625rem;
  padding: .75rem;
  background: var(--surface-raised);
  border-radius: .625rem;
}
.assistant-prompts .secondary { text-align: start; }
.assistant-prompts button[aria-pressed="true"] { color: var(--accent-hover); background: var(--accent-soft); border-color: var(--accent); }
.assistant-answer { border-inline-start: .25rem solid var(--accent); }
.assistant-layout > [role="status"] { grid-column: 1 / -1; grid-row: 2; }


#content .assistant-layout .assistant-form { width: 100%; max-width: none; gap: .75rem; }
.assistant-prompts { padding: 0; background: transparent; }
.assistant-prompts h2 { font-size: .95rem; margin: 0; }
.assistant-prompts .secondary { border-radius: 1.5rem; font-size: .8125rem; padding: .4rem .75rem; }
.assistant-form label, .assistant-form select { min-width: 0; max-width: 100%; }
.assistant-answer [role="status"] { font-weight: 600; }
@media (min-width: 48rem) {
  .assistant-form { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
  .assistant-form > :is(div, button, label:nth-of-type(3)) { grid-column: 1 / -1; }
  .assistant-form .task-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .assistant-form .primary { justify-self: start; }
}
@media (min-width: 72rem) {
  .assistant-form .task-fields { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
</style>
