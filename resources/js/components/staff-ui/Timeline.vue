<script setup lang="ts">
import type { Tone } from './types'
defineProps<{ label: string; items: readonly { id: string; title: string; detail?: string; datetime?: string; time?: string; tone?: Tone }[] }>()
</script>

<template>
  <ol class="ui-timeline" :aria-label="label">
    <li v-for="item in items" :key="item.id" :data-tone="item.tone ?? 'neutral'">
      <span class="ui-dot" aria-hidden="true"></span>
      <div><strong>{{ item.title }}</strong><p v-if="item.detail">{{ item.detail }}</p></div>
      <time v-if="item.datetime && item.time" :datetime="item.datetime">{{ item.time }}</time>
    </li>
  </ol>
</template>
