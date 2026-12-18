<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

defineProps<{ title: string; busy?: boolean; drawer?: boolean; error?: string }>()
defineEmits<{ dismiss: [] }>()
const modal = ref<HTMLDialogElement>()
onMounted(() => modal.value?.showModal())
onBeforeUnmount(() => modal.value?.close())
</script>

<template>
  <dialog ref="modal" :aria-label="title" class="action-dialog" :class="{ drawer }" @cancel.prevent="!busy && $emit('dismiss')">
    <header class="section-heading">
      <h2>{{ title }}</h2>
      <button type="button" class="text-button" :disabled="busy" @click="$emit('dismiss')">Close</button>
    </header>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <slot />
  </dialog>
</template>

<style scoped>
.action-dialog { width: min(600px, 96vw); max-width: 100%; max-height: 94dvh; margin: auto; padding: 20px; border: 1px solid var(--staff-border); border-radius: var(--staff-dialog-radius); background: var(--staff-surface); color: var(--staff-text); font: inherit; box-shadow: var(--staff-dialog-shadow); overscroll-behavior: contain; }
.action-dialog::backdrop { background: var(--staff-scrim); }
.action-dialog.drawer { margin: 0 0 0 auto; width: min(460px, 100%); height: 100dvh; max-height: 100dvh; border-radius: var(--staff-dialog-radius) 0 0 var(--staff-dialog-radius); }
.action-dialog header { margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid var(--staff-border); }
.action-dialog h2 { margin: 0; }
.action-dialog :deep(.button-row) { justify-content: flex-end; }
</style>
