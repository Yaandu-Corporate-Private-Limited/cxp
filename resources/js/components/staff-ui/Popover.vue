<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, useId } from 'vue'
import Icon from '../Icon.vue'

const props = withDefaults(defineProps<{ label: string; popupRole?: 'menu' | 'dialog' }>(), { popupRole: 'dialog' })
const emit = defineEmits<{ open: [event: MouseEvent | KeyboardEvent] }>()
const id = useId()
const expanded = ref(false)
const root = ref<HTMLElement>()
const trigger = ref<HTMLButtonElement>()
const panel = ref<HTMLElement>()

function close(restoreFocus = false) {
  expanded.value = false
  if (restoreFocus) trigger.value?.focus()
}

function fitPanel() {
  const el = panel.value
  if (!expanded.value || !el) return
  el.style.removeProperty('transform')
  const rect = el.getBoundingClientRect()
  const rightLimit = document.documentElement.clientWidth - 12
  const shift = Math.max(12 - rect.left, Math.min(0, rightLimit - rect.right))
  el.style.transform = 'translateX(' + shift + 'px)'
}

async function show(event: MouseEvent | KeyboardEvent) {
  expanded.value = true
  emit('open', event)
  await nextTick()
  fitPanel()
  if (props.popupRole === 'dialog') {
    const first = panel.value?.querySelector<HTMLElement>('input:not(:disabled), button:not(:disabled), a[href], select:not(:disabled), textarea:not(:disabled)')
    const destination = first ?? panel.value
    destination?.focus()
  }
}

function toggle(event: MouseEvent) {
  if (expanded.value) close()
  else show(event)
}

function onTriggerKey(event: KeyboardEvent) {
  if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return
  event.preventDefault()
  show(event)
}

function handleOutside(event: Event) {
  if (expanded.value && !root.value?.contains(event.target as Node)) close()
}

function escape(event: KeyboardEvent) {
  if (!expanded.value) return
  event.stopPropagation()
  close(true)
}

onMounted(() => {
  window.addEventListener('resize', fitPanel)
  document.addEventListener('pointerdown', handleOutside)
  document.addEventListener('focusin', handleOutside)
})
onUnmounted(() => {
  window.removeEventListener('resize', fitPanel)
  document.removeEventListener('pointerdown', handleOutside)
  document.removeEventListener('focusin', handleOutside)
})
</script>

<template>
  <div ref="root" class="ui-popover" @keydown.esc="escape">
    <button :id="id + '-trigger'" ref="trigger" type="button" class="ui-button ui-button--secondary"
      :aria-expanded="expanded" :aria-controls="id + '-panel'" :aria-haspopup="popupRole"
      @click="toggle" @keydown="popupRole === 'menu' && onTriggerKey($event)">
      {{ label }} <Icon name="chev" />
    </button>
    <div v-show="expanded" :id="id + '-panel'" ref="panel" :tabindex="popupRole === 'dialog' ? -1 : undefined" class="ui-popover-panel" :role="popupRole" :aria-labelledby="id + '-trigger'">
      <slot :close="close" />
    </div>
  </div>
</template>
