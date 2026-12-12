<script setup lang="ts">
defineProps<{ label: string; value?: string; removable?: boolean }>()
defineEmits<{ remove: [] }>()
</script>

<template>
  <span class="ui-filter-chip">
    <span>{{ label }}<strong v-if="value">{{ ' ' + value }}</strong></span>
    <button v-if="removable" type="button" :aria-label="'Remove filter ' + label + (value ? ' ' + value : '')" @click="$emit('remove')">
      <span aria-hidden="true">×</span>
    </button>
  </span>
</template>
