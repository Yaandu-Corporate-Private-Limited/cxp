<script setup lang="ts">
const code = defineModel<string>({ required: true })
</script>

<template>
  <span class="verification-code">
    <input v-model="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
    <span v-for="n in 6" :key="n" aria-hidden="true" :class="{ cursor: n === code.length + 1 }">{{ code[n - 1] }}</span>
  </span>
</template>

<style scoped>
.verification-code { display: grid; position: relative; grid-template-columns: repeat(6, 1fr); gap: 8px; margin-block: 6px; }
.verification-code input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; }
.verification-code span { display: grid; place-items: center; height: 54px; border: 1px solid var(--staff-field-border); border-radius: var(--staff-control-radius); background: var(--staff-surface); font-size: 1.25rem; }
.verification-code:focus-within :is(.cursor, :last-child:not(:empty)) { outline: var(--focus-ring); outline-offset: var(--focus-offset); }
@media (forced-colors: active) {
  .verification-code input { position: static; opacity: 1; grid-column: 1 / -1; }
  .verification-code span { display: none; }
}
</style>
