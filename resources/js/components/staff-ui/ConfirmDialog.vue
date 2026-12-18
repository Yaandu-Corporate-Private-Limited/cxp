<script setup lang="ts">
import ActionDialog from '../ActionDialog.vue'
import Button from './Button.vue'

defineProps<{
  title: string
  confirmLabel: string
  busy?: boolean
  blockedReason?: string
  error?: string
}>()
defineEmits<{ confirm: []; dismiss: [] }>()
</script>

<template>
  <ActionDialog :title="title" :busy="busy" :error="error" destructive @dismiss="$emit('dismiss')">
    <slot />
    <div class="button-row">
      <Button variant="secondary" autofocus :disabled="busy" @click="$emit('dismiss')">Cancel</Button>
      <Button variant="danger" :loading="busy" :disabled-reason="blockedReason" @click="$emit('confirm')">{{ confirmLabel }}</Button>
    </div>
  </ActionDialog>
</template>
