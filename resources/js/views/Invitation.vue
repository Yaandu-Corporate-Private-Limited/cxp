<script setup lang="ts">
import { ref } from 'vue'
import { api, errorMessage } from '../session'

const token = window.location.hash.slice(1)
if (token) window.history.replaceState(window.history.state, '', window.location.pathname)
const password = ref('')
const confirmation = ref('')
const busy = ref(false)
const error = ref('')
const accepted = ref(false)

async function accept() {
  busy.value = true
  error.value = ''
  try {
    await api.get('/sanctum/csrf-cookie')
    await api.post('/api/v1/staff/invitations/accept', {
      token, password: password.value, password_confirmation: confirmation.value,
    })
    accepted.value = true
    password.value = ''
    confirmation.value = ''
  } catch (failure) {
    error.value = errorMessage(failure, 'The invitation could not be accepted.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="entry">
    <div class="entry-panel">
      <div class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
      <h1>Accept staff invitation</h1>
      <p v-if="accepted" role="status">Your account is ready.</p>
      <p v-else-if="!token" role="alert">Open the invitation link from your email to continue.</p>
      <form v-else @submit.prevent="accept">
        <label>New password <input v-model="password" type="password" minlength="12" autocomplete="new-password" required></label>
        <label>Confirm password <input v-model="confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button class="primary" :disabled="busy">Accept invitation</button>
      </form>
      <a v-if="accepted" href="/login">Sign in</a>
    </div>
  </main>
</template>
