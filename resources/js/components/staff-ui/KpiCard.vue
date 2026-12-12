<script setup lang="ts">
import Card from './Card.vue'
import Icon from '../Icon.vue'
import type { Tone } from './types'
withDefaults(defineProps<{ title: string; value: string | number; icon?: string; tone?: Tone }>(), { tone: 'accent' })
</script>

<template>
  <Card class="ui-kpi" :data-tone="tone">
    <h2><span v-if="icon" class="ui-icon-tile"><Icon :name="icon" /></span>{{ title }}</h2>
    <p class="ui-kpi-value">{{ value }}</p>
    <slot name="bar" />
    <footer v-if="$slots.footer || $slots.action"><slot name="footer" /><slot name="action" /></footer>
  </Card>
</template>
