<script setup lang="ts">
import Icon from './Icon.vue'

defineProps<{ canCreate: boolean; canIntake: boolean }>()
</script>

<template>
  <RouterLink v-if="canCreate" class="ui-button ui-button--secondary" :to="{ path: '/casework', query: { view: 'cases', create: '1' } }"><Icon name="plus" />Create case</RouterLink>
  <RouterLink v-if="canIntake" class="ui-button ui-button--primary" :to="{ path: '/feedback-inbox', query: { record_new: '1' } }"><Icon name="plus" />Record feedback</RouterLink>
</template>
