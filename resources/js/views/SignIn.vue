<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage } from '../session'

const props = withDefaults(defineProps<{ mode?: 'login' | 'forgot' | 'reset' | 'sso' }>(), { mode: 'login' })
const route = useRoute()
const router = useRouter()
const email = ref(typeof route.query.email === 'string' ? route.query.email : '')
const password = ref('')
const confirmation = ref('')
const code = ref('')
const challenge = ref(props.mode === 'sso')
const enterpriseSso = document.getElementById('app')?.dataset.enterpriseSso === 'enabled'
const recovery = ref(false)
const busy = ref(false)
const message = ref(route.query.password === 'changed' ? 'Password changed. Sign in with your new password.' : '')
const error = ref(route.query.sso === 'failed' ? 'Enterprise sign-in could not be completed. Try again or use your staff password.' : '')

async function submit() {
  busy.value = true
  message.value = ''
  error.value = ''
  try {
    await api.get('/sanctum/csrf-cookie')
    if (props.mode === 'forgot') {
      try {
        await api.post('/forgot-password', { email: email.value })
      } catch (failure) {
        const status = (failure as { response?: { status?: number } }).response?.status
        if (status !== 422) throw failure
      }
      message.value = 'If this address is eligible, you will receive a reset link.'
      return
    }
    if (props.mode === 'reset') {
      await api.post('/reset-password', {
        email: email.value, password: password.value, password_confirmation: confirmation.value, token: route.params.token,
      })
      window.location.assign('/login')
      return
    }
    if (challenge.value) {
      await api.post('/two-factor-challenge', recovery.value ? { recovery_code: code.value } : { code: code.value })
    } else {
      const { data } = await api.post('/login', { email: email.value, password: password.value })
      if (data?.two_factor) {
        challenge.value = true
        password.value = ''
        return
      }
    }
    await router.push('/')
  } catch (failure) {
    const unavailable = props.mode === 'forgot' && (failure as { response?: { status?: number } }).response?.status === 503
    error.value = unavailable ? 'Password reset email is unavailable. Contact your organisation administrator.'
      : errorMessage(failure, 'The request could not be completed. Try again.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="entry staff-entry">
    <div class="staff-entry-layout">
      <aside class="staff-entry-brand" aria-label="Yaandu CX">
        <div class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
        <div class="staff-entry-copy">
          <p>Customer experience<br>and operations</p>
          <span>Feedback, casework, and service performance in one workspace.</span>
        </div>
        <div class="workspace-hero-art" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
      </aside>
      <div class="entry-panel">
      <div class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
      <h1>{{ challenge ? 'Verify your sign-in' : mode === 'forgot' ? 'Reset your password' : mode === 'reset' ? 'Choose a new password' : 'Staff sign-in' }}</h1>
      <form @submit.prevent="submit">
        <label v-if="!challenge">Work email <input v-model="email" type="email" autocomplete="username" required></label>
        <label v-if="!challenge && mode !== 'forgot'">Password
          <input v-model="password" type="password" :autocomplete="mode === 'reset' ? 'new-password' : 'current-password'" required>
        </label>
        <label v-if="mode === 'reset'">Confirm password <input v-model="confirmation" type="password" autocomplete="new-password" required></label>
        <label v-if="challenge">{{ recovery ? 'Recovery code' : 'Authenticator code' }}
          <input v-model="code" :inputmode="recovery ? 'text' : 'numeric'" autocomplete="one-time-code" required>
        </label>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="message" role="status">{{ message }}</p>
        <button class="primary" :disabled="busy">{{ busy ? 'Please wait…' : challenge ? 'Verify' : mode === 'forgot' ? 'Send reset link' : mode === 'reset' ? 'Save password' : 'Sign in' }}</button>
      </form>
      <button v-if="challenge" class="text-button" type="button" @click="recovery = !recovery; code = ''">{{ recovery ? 'Use authenticator code' : 'Use a recovery code' }}</button>
      <RouterLink v-else-if="mode === 'login'" to="/forgot-password">Forgot password?</RouterLink>
      <a v-else-if="!challenge" href="/login">Back to sign-in</a>
      <a v-if="mode === 'login' && !challenge && enterpriseSso" href="/sso/start">Sign in with enterprise SSO</a>
      <a v-if="mode === 'sso'" href="/login">Back to sign-in</a>
      </div>
    </div>
  </main>
</template>
