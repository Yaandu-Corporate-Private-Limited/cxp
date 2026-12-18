<script setup lang="ts">
import { useId } from 'vue'
import Icon from '../Icon.vue'

withDefaults(defineProps<{
  variant?: 'primary' | 'secondary' | 'danger' | 'ghost'
  type?: 'button' | 'submit' | 'reset'
  icon?: string
  iconLabel?: string
  loading?: boolean
  disabled?: boolean
  disabledReason?: string
}>(), { variant: 'primary', type: 'button' })
const reasonId = useId()
defineOptions({ inheritAttrs: false })
</script>

<template>
  <button v-bind="$attrs" class="ui-button" :class="['ui-button--' + variant, { 'ui-button--icon': iconLabel }]"
    :type="type" :disabled="disabled || loading || !!disabledReason" :aria-busy="loading || undefined"
    :aria-describedby="disabledReason ? reasonId : $attrs['aria-describedby'] as string | undefined">
    <span v-if="loading" class="ui-spinner" aria-hidden="true"></span>
    <Icon v-else-if="icon" :name="icon" />
    <span v-if="iconLabel" class="sr-only">{{ iconLabel }}</span>
    <slot v-else />
  </button>
  <small v-if="disabledReason" :id="reasonId" class="ui-disabled-reason">{{ disabledReason }}</small>
</template>
