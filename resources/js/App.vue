<script setup lang="ts">
import { nextTick, watch } from 'vue'
import { useRoute } from 'vue-router'

const route = useRoute()

watch(() => route.path, async () => {
  await nextTick()
  const main = document.querySelector<HTMLElement>('main')
  if (main) {
    if (!main.hasAttribute('tabindex')) main.tabIndex = -1
    main.focus({ preventScroll: true })
  }
}, { flush: 'post' })
</script>

<template>
  <RouterView :key="$route.path" />
</template>
