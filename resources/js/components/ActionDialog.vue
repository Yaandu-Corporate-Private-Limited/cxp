<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useId } from 'vue'
import Button from './staff-ui/Button.vue'

defineProps<{ title: string; busy?: boolean; drawer?: boolean; error?: string; destructive?: boolean }>()
defineEmits<{ dismiss: [] }>()
const modal = ref<HTMLDialogElement>()
const heading = useId()

// A native modal keeps the page inert and restores focus when closed.
onMounted(() => modal.value?.showModal())
onBeforeUnmount(() => modal.value?.close())
</script>

<template>
  <dialog ref="modal" :aria-labelledby="heading" :aria-busy="busy || undefined"
    class="action-dialog" :class="{ drawer, destructive }" @cancel.prevent="!busy && $emit('dismiss')">
    <header class="section-heading">
      <h2 :id="heading">{{ title }}</h2>
      <Button v-if="!destructive" variant="ghost" :disabled="busy" @click="$emit('dismiss')">Close</Button>
    </header>
    <p v-if="error" class="ui-feedback-error" role="alert">{{ error }}</p>
    <slot />
  </dialog>
</template>

<style scoped>
.action-dialog {
  width: min(560px, calc(100% - 2 * var(--space-3)));
  max-width: 100%;
  max-height: calc(100dvh - 2 * var(--space-3));
  margin: auto;
  padding: var(--space-5);
  border: 1px solid var(--staff-border);
  border-radius: var(--staff-dialog-radius);
  background: var(--staff-surface);
  color: var(--staff-text);
  font: inherit;
  box-shadow: var(--staff-dialog-shadow);
  overscroll-behavior: contain;
  overflow-wrap: anywhere;
}
.action-dialog::backdrop { background: var(--staff-scrim); }
.action-dialog.drawer {
  margin: 0 0 0 auto;
  width: min(480px, 100%);
  height: 100dvh;
  max-height: 100dvh;
  border-radius: var(--staff-dialog-radius) 0 0 var(--staff-dialog-radius);
}
.action-dialog.destructive { width: min(420px, calc(100% - 2 * var(--space-3))); }
.destructive h2 { color: var(--staff-danger); }
.action-dialog header {
  margin: 0 0 var(--staff-card-padding);
  padding-bottom: var(--space-3);
  border-bottom: 1px solid var(--staff-border);
}
.action-dialog h2 { margin: 0; }
.action-dialog :deep(form) { display: grid; gap: var(--space-3); margin: 0; }
.action-dialog :deep(.form-help) { margin: 0; color: var(--staff-muted); }
.action-dialog :deep(.assignment-context) { margin: 0 0 var(--space-3); }
.action-dialog :deep(form .assignment-context) { margin: 0; }
.action-dialog :deep(.button-row:last-child) {
  justify-content: flex-end;
  border-top: 1px solid var(--staff-border);
  padding-top: var(--space-4);
  margin-top: var(--space-2);
}
.action-dialog :deep(.ui-disabled-reason) { flex-basis: 100%; }
@media (max-width: 480px) {
  .action-dialog { padding: var(--space-4); }
  .action-dialog.drawer { border-radius: 0; }
  .action-dialog :deep(.button-row:last-child) { padding-bottom: env(safe-area-inset-bottom); }
  .action-dialog :deep(.button-row:last-child > button) { min-height: 44px; }
  .action-dialog :deep(.button-row:last-child > button) { flex: 1 1 8rem; }
}
</style>
