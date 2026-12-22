<script setup lang="ts">
import VerificationCode from '../components/VerificationCode.vue'
import { computed, nextTick, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, errorMessage } from '../session'

const props = withDefaults(defineProps<{ mode?: 'login' | 'forgot' | 'reset' | 'sso' }>(), { mode: 'login' })
const route = useRoute()
const router = useRouter()
const email = ref(typeof route.query.email === 'string' ? route.query.email : '')
const password = ref('')
const showPassword = ref(false)
const confirmation = ref('')
const showConfirmation = ref(false)
const invalidLink = ref(false)
const longEnough = computed(() => Array.from(password.value).length >= 12)
const matches = computed(() => !!confirmation.value && password.value === confirmation.value)
const codeField = ref<HTMLLabelElement>()
const code = ref('')
const challenge = ref(props.mode === 'sso')
const enterpriseSso = document.getElementById('app')?.dataset.enterpriseSso === 'enabled'
const recovery = ref(false)
const busy = ref(false)
const message = ref(route.query.password === 'changed' ? 'Password changed. Sign in with your new password.' : '')
const error = ref(route.query.sso === 'failed' ? 'Enterprise sign-in could not be completed. Try again or use your staff password.' : '')

async function focusCode() {
  await nextTick()
  codeField.value?.querySelector('input')?.focus()
}

function switchMethod() {
  recovery.value = !recovery.value
  code.value = error.value = ''
  void focusCode()
}

async function submit() {
  if (busy.value) return
  if (props.mode === 'reset' && (!longEnough.value || !matches.value)) {
    error.value = !longEnough.value ? 'Use at least 12 characters.' : 'The passwords do not match.'
    return
  }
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
      message.value = 'If an account exists for this email, a reset link is on its way. Check your inbox and spam folder.'
      return
    }
    if (props.mode === 'reset') {
      await api.post('/reset-password', {
        email: email.value, password: password.value, password_confirmation: confirmation.value, token: route.params.token,
      })
      window.location.replace('/login?password=changed')
      return
    }
    if (challenge.value) {
      await api.post('/two-factor-challenge', recovery.value ? { recovery_code: code.value } : { code: code.value })
    } else {
      const { data } = await api.post('/login', { email: email.value, password: password.value })
      if (data?.two_factor) {
        challenge.value = true
        password.value = ''
        showPassword.value = false
        await focusCode()
        return
      }
    }
    await router.push('/')
  } catch (failure) {
    const status = (failure as { response?: { status?: number } }).response?.status
    if (props.mode === 'forgot' && status === 503) {
      error.value = 'Password reset email is unavailable. Contact your organisation administrator.'
    } else if (status === 422 && challenge.value) {
      error.value = 'That code could not be verified. Try again.'
      code.value = ''
      await focusCode()
    } else if (status === 422 && props.mode === 'reset') {
      invalidLink.value = true
      error.value = 'This reset link is invalid or has expired. Request a new link.'
    } else if (status === 422) {
      error.value = 'Check your email and password and try again.'
    } else {
      error.value = errorMessage(failure, 'The request could not be completed. Try again.')
    }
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
          <p>Turn customer feedback<br>into action</p>
          <span>One workspace for feedback, casework and service performance. Every concern is owned, tracked and confirmed with the customer.</span>
          <ul>
            <li>Every complaint has an owner</li>
            <li>Deadlines and escalations are automatic</li>
            <li>Customers confirm the resolution</li>
          </ul>
        </div>
        <footer>© Yaandu Corporate Private Limited</footer>
      </aside>
      <div class="entry-panel">
      <div class="brand"><span class="mark" aria-hidden="true">Y</span> Yaandu CX</div>
      <span v-if="challenge" class="auth-shield" aria-hidden="true">✓</span>
      <h1>{{ challenge ? 'Verify it’s you' : mode === 'forgot' ? 'Reset your password' : mode === 'reset' ? 'Choose a new password' : 'Sign in' }}</h1>
      <p class="entry-intro">{{ challenge ? (recovery ? 'Enter one of your saved recovery codes.' : 'Enter the six-digit code from your authenticator app.') : mode === 'forgot' ? 'Enter your work email and we’ll send you a reset link.' : mode === 'reset' ? 'You’ll be signed out of other sessions after this change.' : 'Use your work account to continue.' }}</p>
      <form @submit.prevent="submit">
        <label v-if="!challenge && (mode !== 'reset' || !route.query.email)">Work email <input v-model="email" type="email" placeholder="name@company.com" autocomplete="username" required></label>
        <div v-if="!challenge && mode !== 'forgot'"><label for="staff-password">{{ mode === 'reset' ? 'New password' : 'Password' }}</label>
          <span class="password-control">
            <input id="staff-password" v-model="password" @input="error = ''" :type="showPassword ? 'text' : 'password'" :autocomplete="mode === 'reset' ? 'new-password' : 'current-password'" required>
            <button type="button" class="text-button" :aria-label="showPassword ? 'Hide password' : 'Show password'" @click="showPassword = !showPassword">{{ showPassword ? 'Hide' : 'Show' }}</button>
          </span>
        </div>
        <div v-if="mode === 'reset'">
          <label for="staff-confirmation">Confirm password</label>
          <span class="password-control">
            <input id="staff-confirmation" v-model="confirmation" :type="showConfirmation ? 'text' : 'password'"
              autocomplete="new-password" required @input="error = ''">
            <button type="button" class="text-button" :aria-label="showConfirmation ? 'Hide confirmation' : 'Show confirmation'"
              @click="showConfirmation = !showConfirmation">{{ showConfirmation ? 'Hide' : 'Show' }}</button>
          </span>
        </div>
        <label v-if="challenge" ref="codeField"><span :class="{ 'sr-only': !recovery }">{{ recovery ? 'Recovery code' : 'Authenticator code' }}</span>
          <input v-if="recovery" v-model="code" autocomplete="off" required>
          <VerificationCode v-else v-model="code" />
        </label>
        <ul v-if="mode === 'reset'" class="password-checks" aria-live="polite">
          <li :class="{ met: longEnough }">{{ longEnough ? '✓' : '○' }} At least 12 characters</li>
          <li :class="{ met: matches }">{{ matches ? '✓ Passwords match' : '○ Confirm your new password' }}</li>
        </ul>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button class="primary" :disabled="busy">{{ busy ? 'Please wait…' : challenge ? 'Verify and continue' : mode === 'forgot' ? 'Send reset link' : mode === 'reset' ? 'Save new password' : 'Sign in' }}</button>
        <p v-if="message" role="status"><span aria-hidden="true">✓</span>{{ message }}</p>
      </form>
      <div class="entry-links">
      <button v-if="challenge" :disabled="busy" class="text-button" type="button" @click="switchMethod">{{ recovery ? 'Use authenticator code' : 'Use a recovery code' }}</button>
      <RouterLink v-else-if="mode === 'login'" to="/forgot-password">Forgot password?</RouterLink>
      <a v-else-if="!challenge" href="/login">Back to sign-in</a>
      <a v-if="invalidLink" href="/forgot-password">Request a new link</a>
      <a v-if="mode === 'login' && !challenge && enterpriseSso" href="/sso/start">Sign in with enterprise SSO</a>
      <a v-if="challenge && (mode === 'sso' || mode === 'login')" href="/login">Back to sign-in</a>
      </div>
      <p v-if="mode === 'login' && !challenge" class="auth-policy">Privileged accounts use multi-factor authentication. Sessions expire after a period of inactivity.</p>
      </div>
    </div>
  </main>
</template>
