<script setup lang="ts">
import FormField from './FormField.vue'

defineProps<{ label: string; disabled?: boolean }>()
const date = defineModel<string>({ required: true })

function validate(event: Event) {
  const input = event.target as HTMLInputElement
  const value = input.value
  const parsed = new Date(value + 'T00:00:00Z')
  input.setCustomValidity(value && (!Number.isFinite(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== value)
    ? 'Enter a valid calendar date in YYYY-MM-DD format.' : '')
}
</script>

<template>
  <FormField :label="label" hint="YYYY-MM-DD">
    <template #default="{ control }">
      <input v-bind="control" v-model="date" type="text" placeholder="YYYY-MM-DD" maxlength="10"
        pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" :disabled="disabled" @input="validate">
    </template>
  </FormField>
</template>
