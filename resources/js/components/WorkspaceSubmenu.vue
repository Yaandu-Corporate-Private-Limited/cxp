<script setup lang="ts">
import { staffCount } from '../staff-display'
import Icon from './Icon.vue'

defineProps<{ label: string; icon: string; active: boolean; count?: number }>()
</script>

<template>
  <details class="workspace-submenu" :open="active">
    <summary :title="label" :class="{ 'submenu-active': active }">
      <Icon :name="icon" />
      <span>{{ label }}</span>
      <span v-if="count !== undefined" class="staff-nav-count" title="All permitted branches" aria-hidden="true">{{ staffCount(count) }}</span>
    </summary>
    <div class="workspace-submenu-links"><slot /></div>
  </details>
</template>
