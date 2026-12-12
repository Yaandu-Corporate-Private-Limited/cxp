<script setup lang="ts">
import Icon from '../Icon.vue'
defineProps<{ label: string; steps: readonly { id: string; label: string; state: 'complete' | 'current' | 'upcoming' }[] }>()
</script>

<template>
  <ol class="ui-stepper" :aria-label="label">
    <li v-for="(step, index) in steps" :key="step.id" :data-state="step.state" :aria-current="step.state === 'current' ? 'step' : undefined">
      <span aria-hidden="true"><Icon v-if="step.state === 'complete'" name="check" /><template v-else>{{ index + 1 }}</template></span>
      {{ step.label }}<span v-if="step.state === 'complete'" class="sr-only"> (complete)</span>
    </li>
  </ol>
</template>
