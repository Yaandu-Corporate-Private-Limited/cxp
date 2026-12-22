<script setup lang="ts">
import { useRoute } from 'vue-router'
const route = useRoute()
const tabs = [
  ['Overview', '/setup'],
  ['Organisation', '/settings'],
  ['Branches and departments', '/organisation'],
  ['Categories', '/organisation?section=categories'],
  ['AI configuration', '/operations?section=ai'],
  ['Retention and consent', '/operations?section=retention'],
  ['Audit log', '/operations?section=audit'],
] as const
</script>

<template>
  <nav class="configuration-tabs" aria-label="Organisation pages">
    <RouterLink v-for="[title, target] in tabs" :key="target" :to="target" custom v-slot="{ href, navigate }">
      <a :href="href" :aria-current="route.path + (route.query.section ? '?section=' + route.query.section : '') === target ? 'page' : undefined" @click="navigate">{{ title }}</a>
    </RouterLink>
  </nav>
</template>
