<script setup lang="ts">
defineProps<{ name: string }>()

const paths: Record<string, string> = {
  home: 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
  inbox: 'M4 5h16l2 10v4H2v-4z M2 15h6l2 3h4l2-3h6',
  case: 'M4 7h16v14H4z M9 7V3h6v4 M4 13h16 M10 13v2h4v-2',
  bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9 M10 21h4',
  chart: 'M3 3v18h18 M8 16v-4 M13 16V8 M18 16V5',
  improve: 'M3 18l6-6 4 4 8-9 M16 7h5v5',
  award: 'M17 9A5 5 0 1 1 7 9a5 5 0 0 1 10 0Z M8 13l-3 8 5-2 2 2 2-8 M16 13l3 8-5-2',
  assistant: 'M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z',
  building: 'M4 21V7h7v14 M11 21V3h9v18 M2 21h20 M7 10v1 M7 15v1 M15 7v1 M16 12v1 M16 17v1',
  staff: 'M3 21v-2a4 4 0 0 1 4-4h5a4 4 0 0 1 4 4v2 M13 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z M21 21v-2a4 4 0 0 0-3-4 M17 4a3 3 0 0 1 0 6',
  settings: 'M4 7h16 M4 17h16 M9 4v6 M15 14v6',
  workflow: 'M3 3h7v6H3z M14 15h7v6h-7z M6.5 9v9H14 M10 6h7.5v9',
  operations: 'M3 12h4l3-7 4 14 3-7h4',
  connection: 'M9 15l6-6 M7 17l-1 1a3 3 0 0 1-4-4l4-4a3 3 0 0 1 4 0 M17 7l1-1a3 3 0 0 1 4 4l-4 4a3 3 0 0 1-4 0',
  setup: 'M5 3h14v18H5z M8 8h1m3 0h4 M8 12h1m3 0h4 M8 16h1m3 0h4',
  arrow: 'M4 12h15m-6-6 6 6-6 6',
}
</script>

<template>
  <svg class="workspace-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">
    <path :d="paths[name]" />
  </svg>
</template>
