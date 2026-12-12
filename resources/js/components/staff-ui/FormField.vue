<script setup lang="ts">
import { computed, useId } from 'vue'
const props = defineProps<{ label: string; hint?: string; error?: string }>()
const id = useId()
const control = computed(() => ({
  id,
  'aria-describedby': [props.hint && id + '-hint', props.error && id + '-error'].filter(Boolean).join(' ') || undefined,
  'aria-invalid': props.error ? true : undefined,
}))
</script>

<template>
  <div class="ui-field">
    <label :for="id">{{ label }}</label>
    <slot :control="control" />
    <p v-if="hint" :id="id + '-hint'" class="ui-field-hint">{{ hint }}</p>
    <p v-if="error" :id="id + '-error'" class="ui-field-error" role="alert">{{ error }}</p>
  </div>
</template>
