<script setup lang="ts">
import Icon from '../Icon.vue'
defineProps<{ title: string; description?: string; icon?: string; denied?: boolean }>()
</script>

<template>
  <div class="ui-empty" :class="{ 'ui-empty--denied': denied }">
    <span v-if="icon" class="ui-icon-tile"><Icon :name="icon" /></span>
    <h3>{{ title }}</h3>
    <p v-if="description">{{ description }}</p>
    <div v-if="$slots.actions" class="ui-actions"><slot name="actions" /></div>
  </div>
</template>
