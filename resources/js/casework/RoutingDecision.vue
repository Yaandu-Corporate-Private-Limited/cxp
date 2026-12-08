<script setup lang="ts">
defineProps<{
  decision: 'routed' | 'accepted' | 'rejected'
  record: 'case' | 'ticket'
  canDecide: boolean
  busy: boolean
}>()
defineEmits<{ decide: [decision: 'accepted' | 'rejected'] }>()
</script>

<template>
  <section class="case-progress" aria-label="Automatic routing">
    <h3>{{ decision === 'rejected' ? 'Routing rejected' : decision === 'accepted' ? 'Routing accepted' : 'Automatically routed' }}</h3>
    <p v-if="decision === 'rejected'">The {{ record }} stays open. The case owner can review where the work belongs.</p>
    <p v-else-if="decision === 'routed'">Work can start now. Accept the routing if it belongs here, or reject it for the case owner to check.</p>
    <div v-if="canDecide" class="button-row">
      <button v-if="decision !== 'accepted'" type="button" class="primary" :disabled="busy" @click="$emit('decide', 'accepted')">Accept {{ record }}</button>
      <button v-if="decision !== 'rejected'" type="button" class="secondary" :disabled="busy" @click="$emit('decide', 'rejected')">Reject {{ record }}</button>
    </div>
  </section>
</template>
