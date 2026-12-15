<script setup lang="ts">
import { nextTick, ref } from 'vue'
import Icon from '../Icon.vue'
import Popover from './Popover.vue'
import { nextIndex } from './types'

defineProps<{
  label: string
  items: readonly { id: string; label: string; disabled?: boolean }[]
  selected?: string
}>()
const emit = defineEmits<{ select: [id: string] }>()
const list = ref<HTMLElement>()

function enabledItems() {
  return Array.from(list.value?.querySelectorAll<HTMLButtonElement>('button:not(:disabled)') ?? [])
}

async function onOpen(event: MouseEvent | KeyboardEvent) {
  await nextTick()
  const items = enabledItems()
  const last = 'key' in event && event.key === 'ArrowUp'
  items.at(last ? -1 : 0)?.focus()
}

function move(event: KeyboardEvent) {
  const items = enabledItems()
  const index = nextIndex(event.key, items.indexOf(event.target as HTMLButtonElement), items.length, 'vertical')
  if (index === undefined) return
  event.preventDefault()
  items[index]?.focus()
}
</script>

<template>
  <Popover :label="label" popup-role="menu" @open="onOpen">
    <template #default="{ close }">
      <div ref="list" class="ui-menu-items" role="presentation" @keydown="move" @keydown.tab="close()">
        <button v-for="item in items" :key="item.id" type="button" :role="selected === undefined ? 'menuitem' : 'menuitemradio'"
          :aria-checked="selected === undefined ? undefined : item.id === selected" tabindex="-1"
          :disabled="item.disabled" :aria-disabled="item.disabled || undefined"
          @click="emit('select', item.id); close(true)">
          {{ item.label }}<Icon v-if="item.id === selected" name="check" />
        </button>
      </div>
    </template>
  </Popover>
</template>
