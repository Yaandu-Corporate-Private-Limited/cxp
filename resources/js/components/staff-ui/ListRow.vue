<script setup lang="ts">
defineProps<{ selected?: boolean }>()
</script>

<template>
  <li class="ui-list-row" :class="{ 'ui-list-row--selected': selected }">
    <div v-if="$slots.leading" class="ui-list-leading"><slot name="leading" /></div>
    <div class="ui-list-content"><slot /></div>
    <div v-if="$slots.trailing" class="ui-list-trailing"><slot name="trailing" /></div>
  </li>
</template>
