<script setup lang="ts">
import { computed, useId } from 'vue'
import { nextIndex } from './types'

type Tab = { id: string; label: string; count?: number; disabled?: boolean }
const props = defineProps<{ label: string; tabs: readonly Tab[]; modelValue: string; variant?: 'segmented' | 'underline' }>()
const emit = defineEmits<{ 'update:modelValue': [id: string] }>()
const id = useId()
const active = computed(() => props.tabs.find(tab => tab.id === props.modelValue && !tab.disabled)
  ?? props.tabs.find(tab => !tab.disabled))

function move(event: KeyboardEvent, current: string) {
  const enabled = props.tabs.filter(tab => !tab.disabled)
  const index = nextIndex(event.key, enabled.findIndex(tab => tab.id === current), enabled.length, 'horizontal')
  const tab = index === undefined ? undefined : enabled[index]
  if (!tab) return
  event.preventDefault()
  emit('update:modelValue', tab.id)
  const bar = (event.currentTarget as HTMLElement).parentElement
  Array.from(bar?.querySelectorAll<HTMLButtonElement>('[role="tab"]') ?? [])
    .find(button => button.id === id + '-tab-' + tab.id)?.focus()
}
</script>

<template>
  <div class="ui-tabs" :class="variant === 'underline' ? 'ui-tabs--underline' : 'ui-tabs--segmented'" role="tablist" :aria-label="label">
    <button v-for="tab in tabs" :id="id + '-tab-' + tab.id" :key="tab.id" type="button" role="tab"
      :aria-selected="active?.id === tab.id" :aria-controls="id + '-panel-' + tab.id"
      :tabindex="active?.id === tab.id ? 0 : -1" :disabled="tab.disabled"
      @click="$emit('update:modelValue', tab.id)" @keydown="move($event, tab.id)">
      {{ tab.label }}<span v-if="tab.count !== undefined" class="ui-tab-count">{{ tab.count }}</span>
    </button>
  </div>
  <div v-for="tab in tabs" v-show="active?.id === tab.id" :id="id + '-panel-' + tab.id" :key="tab.id" role="tabpanel"
    :aria-labelledby="id + '-tab-' + tab.id" tabindex="0">
    <slot v-if="active?.id === tab.id" :tab="tab" />
  </div>
</template>
