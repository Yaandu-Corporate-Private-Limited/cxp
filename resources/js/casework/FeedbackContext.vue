<script setup lang="ts">
defineProps<{ hideLink?: boolean; feedback: { reference: string; rating: number | null; message: string } }>()
</script>

<template>
  <section class="case-progress" aria-label="Customer feedback">
    <div class="section-heading">
      <h3>Customer feedback</h3>
      <strong v-if="feedback.rating !== null">{{ feedback.rating }} / 5</strong>
    </div>
    <p class="case-feedback-text">{{ feedback.message }}</p>
    <RouterLink v-if="!hideLink" :to="{ path: '/feedback-inbox', query: { record: feedback.reference } }">Open feedback record</RouterLink>
  </section>
</template>
