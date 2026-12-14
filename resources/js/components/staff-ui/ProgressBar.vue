<script setup lang="ts">
import { computed } from 'vue'
import { percentage, type Tone } from './types'
const props = withDefaults(defineProps<{ label: string; value: number; max?: number; tone?: Tone }>(), { max: 100, tone: 'accent' })
const percent = computed(() => percentage(props.value, props.max))
</script>

<template>
  <div class="ui-progress" :data-tone="tone" role="progressbar" :aria-label="label"
    :aria-valuemin="0" :aria-valuemax="100" :aria-valuenow="percent">
    <span :style="{ width: percent + '%' }"></span>
  </div>
</template>
