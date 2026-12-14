<script setup lang="ts">
import type { Tone } from './types'
withDefaults(defineProps<{ label: string; tone?: Tone }>(), { tone: 'neutral' })
</script>

<template>
  <span class="ui-badge" :data-tone="tone"><span class="ui-dot" aria-hidden="true"></span>{{ label }}</span>
</template>
