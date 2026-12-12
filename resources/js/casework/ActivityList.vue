<script setup lang="ts">
import { useStaffDate } from '../staff-display'
const formatDate = useStaffDate()
import { label, type Activity } from './types'

defineProps<{ items: Activity[] }>()
</script>

<template>
  <h3>Activity</h3>
  <p v-if="!items.length">No recorded activity.</p>
  <ol v-else class="record-list case-activity">
    <li v-for="item in items" :key="item.id">
      <div>
        <strong>{{ label(item.action) }}</strong>
        <div>{{ item.actor }} · <time v-if="formatDate(item.occurred_at)" :datetime="item.occurred_at">{{ formatDate(item.occurred_at) }}</time></div>
        <p v-if="item.detail.comment || item.detail.reason" class="feedback-message">{{ item.detail.comment ?? item.detail.reason }}</p>
        <p v-if="item.detail.from && item.detail.to">{{ label(String(item.detail.from)) }} → {{ label(String(item.detail.to)) }}</p>
      </div>
    </li>
  </ol>
</template>
