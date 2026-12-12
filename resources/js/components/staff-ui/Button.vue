<script setup lang="ts">
import Icon from '../Icon.vue'

withDefaults(defineProps<{
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost'
  type?: 'button' | 'submit' | 'reset'
  icon?: string
  loading?: boolean
  disabled?: boolean
}>(), { variant: 'primary', type: 'button' })
</script>

<template>
  <button class="ui-button" :class="'ui-button--' + variant" :type="type" :disabled="disabled || loading" :aria-busy="loading || undefined">
    <span v-if="loading" class="ui-spinner" aria-hidden="true"></span>
    <Icon v-else-if="icon" :name="icon" />
    <slot />
  </button>
</template>
