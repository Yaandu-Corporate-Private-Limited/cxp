<script setup lang="ts">
const props = defineProps<{ name: string }>()

const aliases: Record<string, string> = { improve: 'trend', assistant: 'spark', staff: 'users', settings: 'gear' }

const paths: Record<string, string> = {
  home: 'M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z',
  inbox: 'M4 5h16l2 10v4H2v-4z M2 15h6l2 3h4l2-3h6',
  case: 'M4 7h16v14H4z M9 7V3h6v4 M4 13h16 M10 13v2h4v-2',
  bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9 M10 21h4',
  chart: 'M3 3v18h18 M8 16v-4 M13 16V8 M18 16V5',
  trend: 'M3 18l6-6 4 4 8-9 M16 7h5v5',
  award: 'M17 9A5 5 0 1 1 7 9a5 5 0 0 1 10 0Z M8 13l-3 8 5-2 2 2 2-8 M16 13l3 8-5-2',
  spark: 'M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z',
  building: 'M4 21V7h7v14 M11 21V3h9v18 M2 21h20 M7 10v1 M7 15v1 M15 7v1 M16 12v1 M16 17v1',
  users: 'M3 21v-2a4 4 0 0 1 4-4h5a4 4 0 0 1 4 4v2 M13 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z M21 21v-2a4 4 0 0 0-3-4 M17 4a3 3 0 0 1 0 6',
  gear: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2 M19 12a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z',
  folder: 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
  ticket: 'M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4z M15 6v2m0 3v2m0 3v2',
  search: 'M16 10a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z M14.5 14.5 21 21',
  clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z M12 7v5l3 2',
  check: 'm5 12 4 4L19 6',
  lock: 'M5 10h14v11H5z M8 10V7a4 4 0 0 1 8 0v3 M12 14v3',
  alert: 'M12 4 3 20h18z M12 10v4m0 3h.01',
  plus: 'M12 5v14M5 12h14',
  chev: 'm6 9 6 6 6-6',
  filter: 'M3 5h18l-7 8v5l-4 2v-7z',
  qr: 'M3 3h6v6H3z M15 3h6v6h-6z M3 15h6v6H3z M15 15h3v3h-3z M21 15v6h-3m-3 0h.01',
  pen: 'm4 16 11-11 4 4L8 20H4z M13 7l4 4 M13 20h7',
  menu: 'M4 6h16M4 12h16M4 18h16',
  workflow: 'M3 3h7v6H3z M14 15h7v6h-7z M6.5 9v9H14 M10 6h7.5v9',
  operations: 'M3 12h4l3-7 4 14 3-7h4',
  connection: 'M9 15l6-6 M7 17l-1 1a3 3 0 0 1-4-4l4-4a3 3 0 0 1 4 0 M17 7l1-1a3 3 0 0 1 4 4l-4 4a3 3 0 0 1-4 0',
  setup: 'M5 3h14v18H5z M8 8h1m3 0h4 M8 12h1m3 0h4 M8 16h1m3 0h4',
  arrow: 'M4 12h15m-6-6 6 6-6 6',
}
</script>

<template>
  <svg class="workspace-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" width="18" height="18" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <path :d="paths[aliases[props.name] ?? props.name]" />
  </svg>
</template>
