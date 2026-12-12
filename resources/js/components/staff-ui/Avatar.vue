<script setup lang="ts">
import { computed } from 'vue'
import Icon from '../Icon.vue'

const props = defineProps<{ name?: string | null; unassignedLabel?: string }>()
const label = computed(() => props.name?.trim() || props.unassignedLabel || 'Unassigned')
const initials = computed(() => props.name?.trim().split(/\s+/u).slice(0, 2)
  .map(word => Array.from(word)[0]).join('').toLocaleUpperCase())
</script>

<template>
  <span class="ui-avatar" :class="{ 'ui-avatar--unassigned': !initials }" role="img" :aria-label="label" :title="label">
    <span v-if="initials" aria-hidden="true">{{ initials }}</span><Icon v-else name="user" />
  </span>
</template>
