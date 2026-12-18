<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'
import { api } from '../session'
import Icon from './Icon.vue'

const props = defineProps<{ branch?: number; branchLabel: string }>()
const dialog = ref<HTMLDialogElement>()
const trigger = ref<HTMLButtonElement>()
const query = ref('')
const groups = ref<ResultGroup[]>([])
const busy = ref(false)
const searched = ref(false)
const hasError = ref(false)
type Result = { reference: string; title?: string; preview?: string }
type ResultGroup = { label: string; path: string; parameter: string; rows: Result[] }
const sources = [
  { label: 'Feedback', endpoint: 'feedback', path: '/feedback-inbox', parameter: 'record' },
  { label: 'Cases', endpoint: 'cases', path: '/casework', parameter: 'case' },
  { label: 'Tickets', endpoint: 'tickets', path: '/casework', parameter: 'ticket' },
]
let request: AbortController | undefined

function open() {
  dialog.value?.showModal()
}

function close() {
  request?.abort()
  busy.value = false
  trigger.value?.focus()
}

function shortcut(event: KeyboardEvent) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && !dialog.value?.open) {
    event.preventDefault()
    open()
  }
}

async function search() {
  const value = query.value.trim()
  if (value.length < 3) return
  request?.abort()
  const controller = new AbortController()
  request = controller
  groups.value = []
  busy.value = true
  searched.value = false
  hasError.value = false
  const results = await Promise.allSettled(sources.map(async source => {
    const { data } = await api.get<{ data: Result[] }>('/api/v1/' + source.endpoint, {
      params: { q: value, branch_id: props.branch, per_page: 5 },
      signal: controller.signal,
    })
    return { ...source, rows: data.data }
  }))
  if (controller.signal.aborted) return
  groups.value = results.flatMap(result => result.status === 'fulfilled' && result.value.rows.length ? [result.value] : [])
  hasError.value = results.some(result => result.status === 'rejected')
  searched.value = true
  busy.value = false
}

onMounted(() => window.addEventListener('keydown', shortcut))
onUnmounted(() => {
  window.removeEventListener('keydown', shortcut)
  request?.abort()
})
</script>

<template>
  <button ref="trigger" type="button" class="secondary staff-search-trigger" aria-label="Search feedback, cases and tickets"
    aria-keyshortcuts="Control+K Meta+K" @click="open">
    <Icon name="search" /><span>Search feedback, cases, tickets</span><kbd>Ctrl K</kbd>
  </button>
  <Teleport to="body">
    <dialog ref="dialog" class="staff-search-dialog" aria-labelledby="staff-search-title" @close="close">
      <header class="section-heading">
        <h2 id="staff-search-title">Search staff records</h2>
        <button type="button" class="secondary" @click="dialog?.close()">Close</button>
      </header>
      <p class="form-help">{{ branchLabel }}</p>
      <form @submit.prevent="search">
        <label>Keywords or reference <input v-model="query" type="search" required minlength="3" maxlength="120" autofocus></label>
        <button type="submit" class="primary" :disabled="query.trim().length < 3">Search</button>
      </form>
      <nav v-if="!searched && !busy" class="search-shortcuts" aria-label="Quick links">
        <RouterLink to="/feedback-inbox" @click="dialog?.close()">Feedback inbox</RouterLink>
        <RouterLink to="/casework?view=cases" @click="dialog?.close()">Cases</RouterLink>
        <RouterLink to="/casework?view=tickets&mine=1&active=1" @click="dialog?.close()">My active tickets</RouterLink>
      </nav>
      <p v-if="busy" role="status">Searching…</p>
      <p v-else-if="searched && !groups.length && !hasError" role="status">No matching records in this branch scope.</p>
      <p v-if="hasError" role="status">Some records could not be searched. Try again.</p>
      <section v-for="group in groups" :key="group.label">
        <h3>{{ group.label }}</h3>
        <ul class="record-list">
          <li v-for="row in group.rows" :key="row.reference">
            <RouterLink :to="{ path: group.path, query: { [group.parameter]: row.reference } }" @click="dialog?.close()">
              {{ row.title || row.preview || row.reference }}
              <small v-if="row.title || row.preview">{{ row.reference }}</small>
            </RouterLink>
          </li>
        </ul>
      </section>
    </dialog>
  </Teleport>
</template>

<style scoped>
.staff-search-trigger { display: inline-flex; align-items: center; gap: .5rem; white-space: nowrap; }
.staff-search-dialog { width: min(34rem, calc(100% - 1.5rem)); max-height: 85dvh; margin: auto; padding: 1rem; border: 1px solid var(--staff-border); border-radius: var(--staff-dialog-radius); box-shadow: var(--staff-dialog-shadow); background: var(--staff-surface); color: var(--staff-text); font-family: var(--staff-font); }
.staff-search-dialog::backdrop { background: var(--staff-scrim); }
.staff-search-dialog form { display: flex; align-items: end; gap: .5rem; }
.staff-search-dialog label { flex: 1; min-width: 0; }
.staff-search-dialog input { width: 100%; }
.staff-search-dialog li > a { overflow-wrap: anywhere; }
.staff-search-dialog small { display: block; }
.staff-search-dialog section { margin-top: 1rem; }
@media (max-width: 767px) {
  .staff-search-trigger :is(span, kbd) { display: none; }
  .staff-search-trigger { min-width: 2.25rem; justify-content: center; padding-inline: .4rem; }
}
.search-shortcuts { display: grid; margin-top: 16px; gap: 4px; }
.search-shortcuts a { padding: 10px; border-radius: 8px; text-decoration: none; color: var(--staff-text); }
.search-shortcuts a:is(:hover,:focus-visible) { background: var(--staff-accent-soft); color: var(--staff-accent-hover); }
</style>
