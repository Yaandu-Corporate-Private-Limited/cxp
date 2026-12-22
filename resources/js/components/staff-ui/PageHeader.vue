<script setup lang="ts">
defineProps<{ title: string; context?: string; description?: string }>()
</script>

<template>
  <header class="ui-page-header">
    <div><h1><span v-if="context" class="sr-only">{{ context }} — </span>{{ title }}</h1><p v-if="description">{{ description }}</p></div>
    <div v-if="$slots.actions" class="ui-actions"><slot name="actions" /></div>
  </header>
</template>
