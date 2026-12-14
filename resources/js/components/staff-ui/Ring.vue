<script setup lang="ts">
import { computed } from 'vue'
import { percentage, type Tone } from './types'
const props = withDefaults(defineProps<{ label: string; value: number; max?: number; tone?: Tone }>(), { max: 100, tone: 'accent' })
const percent = computed(() => Math.round(percentage(props.value, props.max)))
</script>

<template>
  <svg class="ui-ring" :data-tone="tone" role="img" :aria-label="label + ', ' + percent + '%'" viewBox="0 0 72 72">
    <circle class="ui-ring-track" cx="36" cy="36" r="30" />
    <circle class="ui-ring-value" cx="36" cy="36" r="30" pathLength="100" :stroke-dasharray="percent + ' 100'" transform="rotate(-90 36 36)" />
    <text x="36" y="36" text-anchor="middle" dominant-baseline="central" aria-hidden="true">{{ percent }}%</text>
  </svg>
</template>
