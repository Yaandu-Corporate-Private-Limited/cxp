<script setup lang="ts">
import { computed, ref } from 'vue'
import { label } from '../casework/types'

type Permission = 'work' | 'manage' | 'verify'
type Edge = { permission: Permission; reason_required: boolean }
const props = defineProps<{ edges: Record<string, Permission>; readonly?: boolean; disabled?: boolean }>()
const transitions = defineModel<Record<string, Edge>>({ required: true })
const selected = ref('')
const permissions = { work: 'Ticket workers', manage: 'Case managers', verify: 'Ticket verifiers' }
const nodes = computed(() => {
  const bySource = new Map<string, { key: string; destination: string; permission: Permission }[]>()
  for (const [key, permission] of Object.entries(props.edges)) {
    const [source, destination] = key.split(':')
    if (!source || !destination) continue
    if (!bySource.has(source)) bySource.set(source, [])
    if (!bySource.has(destination)) bySource.set(destination, [])
    bySource.get(source)!.push({ key, destination, permission })
  }
  return [...bySource.entries()]
})
const edge = computed(() => transitions.value[selected.value])
const alwaysRequiresReason = computed(() => ['pending_verification:in_progress', 'resolved:in_progress'].includes(selected.value))
const permission = computed(() => props.edges[selected.value])

function changeEnabled(enabled: boolean) {
  const next = { ...transitions.value }
  if (enabled && permission.value) next[selected.value] = { permission: permission.value, reason_required: false }
  if (!enabled) delete next[selected.value]
  transitions.value = next
}

function changeRule(rule: Partial<Edge>) {
  if (!edge.value) return
  transitions.value = { ...transitions.value, [selected.value]: { ...edge.value, ...rule } }
}

function edgeLabel(key: string) {
  return key.split(':').map(label).join(' → ')
}
</script>

<template>
  <section class="workflow-designer" aria-label="Workflow map">
    <p>{{ readonly ? 'Select a transition to see its published rules.' : 'Select a transition to edit its rules. Disabled paths are visible on the map.' }}</p>
    <ol class="workflow-map">
      <li v-for="[state, routes] in nodes" :key="state" class="workflow-node">
        <h3>{{ label(state) }}</h3>
        <ul class="workflow-routes">
          <li v-for="route in routes" :key="route.key">
            <button type="button" class="workflow-route" :aria-pressed="selected === route.key" :disabled="disabled"
              :aria-label="edgeLabel(route.key) + (transitions[route.key] ? ', enabled' : ', disabled')" @click="selected = route.key">
              <span aria-hidden="true">→</span> {{ label(route.destination) }}
              <small>{{ transitions[route.key] ? 'Enabled' : 'Disabled' }}</small>
            </button>
          </li>
        </ul>
      </li>
    </ol>

    <section v-if="selected && permission" aria-label="Transition rules" class="workflow-inspector structure-editor">
      <h3>{{ edgeLabel(selected) }}</h3>
      <label v-if="!readonly" class="check-label">
        <input type="checkbox" :checked="!!edge" :disabled="disabled" @change="changeEnabled(($event.target as HTMLInputElement).checked)">
        Enable transition
      </label>
      <p v-else>{{ edge ? 'Enabled' : 'Disabled' }}</p>
      <template v-if="edge">
        <p v-if="readonly || permission === 'verify'">Allowed role · {{ permissions[edge.permission] }}</p>
        <label v-else>Allowed role
          <select :value="edge.permission" :disabled="disabled" @change="changeRule({ permission: ($event.target as HTMLSelectElement).value as Permission })">
            <option v-for="(name, key) in permissions" :key="key" :value="key">{{ name }}</option>
          </select>
        </label>
        <p v-if="alwaysRequiresReason">A reason is required for this return to investigation.</p>
        <p v-else-if="readonly">Reason · {{ edge.reason_required ? 'Required' : 'Optional under this rule' }}</p>
        <label v-else class="check-label">
          <input type="checkbox" :checked="edge.reason_required" :disabled="disabled" @change="changeRule({ reason_required: ($event.target as HTMLInputElement).checked })">
          Require a reason
        </label>
        <p v-if="selected.endsWith(':pending_verification')">Submitting for verification requires a resolution summary.</p>
      </template>
    </section>
  </section>
</template>
