<script setup lang="ts">
import WorkspaceIcon from './WorkspaceIcon.vue'

defineProps<{ label: string; icon: string; active: boolean }>()
</script>

<template>
  <details class="workspace-submenu" :open="active">
    <summary :class="{ 'submenu-active': active }">
      <WorkspaceIcon :name="icon" />
      <span>{{ label }}</span>
    </summary>
    <div class="workspace-submenu-links"><slot /></div>
  </details>
</template>
