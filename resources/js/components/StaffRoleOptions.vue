<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
  roles: Record<string, string>
  customRoles: Record<string, unknown>
  roleLabel: (key: string) => string
}>()

const custom = computed(() => Object.keys(props.roles).filter(key => Object.hasOwn(props.customRoles, key)))
const builtIn = computed(() => Object.keys(props.roles).filter(key => !Object.hasOwn(props.customRoles, key)))
</script>

<template>
  <optgroup v-if="custom.length" label="Organisation-defined roles">
    <option v-for="key in custom" :key="key" :value="key">{{ roleLabel(key) }}</option>
  </optgroup>
  <optgroup v-if="builtIn.length" label="Built-in roles">
    <option v-for="key in builtIn" :key="key" :value="key">{{ roleLabel(key) }}</option>
  </optgroup>
</template>
