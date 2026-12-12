<script setup lang="ts">
defineProps<{ title: string; description?: string }>()
</script>

<template>
  <header class="ui-card-header">
    <div><h2>{{ title }}</h2><p v-if="description">{{ description }}</p></div>
    <div v-if="$slots.actions" class="ui-actions"><slot name="actions" /></div>
  </header>
</template>
