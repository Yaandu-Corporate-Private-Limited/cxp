<script setup lang="ts">
defineProps<{ count: number }>()
</script>

<template>
  <div v-if="count > 0" class="ui-bulk-bar">
    <span role="status">{{ count }} selected</span>
    <div class="ui-actions"><slot /></div>
  </div>
</template>
