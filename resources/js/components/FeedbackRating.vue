<script setup lang="ts">
import { useId } from "vue"

defineProps<{ label: string; clearLabel: string }>()
const rating = defineModel<number | null>({ required: true })
const name = useId()

</script>

<template>
  <fieldset class="feedback-rating">
    <legend>{{ label }}</legend>
    <div class="feedback-rating-options">
      <label v-for="score in 5" :key="score" :class="{ filled: score <= (rating ?? 0) }">
        <input v-model="rating" class="sr-only" type="radio" :name="name" :value="score" :aria-label="score + ' / 5'">
        <span aria-hidden="true">{{ score <= (rating ?? 0) ? '★' : '☆' }}</span>
      </label>
      <button v-if="rating !== null" type="button" class="text-button" @click="rating = null">{{ clearLabel }}</button>
    </div>
  </fieldset>
</template>

<style scoped>
.feedback-rating legend { font-weight: 650; }
.feedback-rating-options { display: flex; flex-wrap: wrap; align-items: center; gap: .2rem; }
.feedback-rating-options label { display: grid; place-items: center; margin: 0; cursor: pointer; min-width: var(--touch-min); min-height: var(--touch-min); font-size: 1.55rem; color: var(--staff-muted); }
.feedback-rating-options label.filled { color: var(--staff-rating); }
.feedback-rating-options label:has(:focus-visible) { outline: var(--focus-ring); outline-offset: var(--focus-offset); border-radius: .375rem; }
.feedback-rating-options button { min-height: 2.75rem; margin-inline-start: .25rem; }
</style>
