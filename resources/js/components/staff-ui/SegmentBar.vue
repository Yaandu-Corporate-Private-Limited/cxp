<script setup lang="ts">
import { computed } from 'vue'
import { percentage, type Tone } from './types'
const props = defineProps<{ label: string; segments: readonly { label: string; value: number; tone: Tone }[] }>()
const segments = computed(() => props.segments.filter(segment => Number.isFinite(segment.value) && segment.value > 0))
const total = computed(() => segments.value.reduce((sum, segment) => sum + segment.value, 0))
</script>

<template>
  <div class="ui-segment-bar" role="img" :aria-label="[label, ...segments.map(segment => segment.label + ' ' + segment.value)].join(', ')">
    <span v-for="(segment, index) in segments" :key="index" :data-tone="segment.tone"
      :style="{ width: percentage(segment.value, total) + '%' }"></span>
  </div>
</template>
