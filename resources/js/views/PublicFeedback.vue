<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'
import VerificationCode from '../components/VerificationCode.vue'
import FeedbackRating from '../components/FeedbackRating.vue'

type Locale = 'en' | 'ta'

type Form = {
  organisation: string
  branches: { id: number; name: string }[]
  channel: { name: string; kind: string } | null
  consent_version: string
  email_verification?: boolean
  attachments_enabled?: boolean
  questions_version: string | null
  questions: { id: string; required: boolean; label: Record<Locale, string>; options: Record<string, Record<Locale, string>> }[]
}
const route = useRoute()
const embedded = computed(() => route.path.startsWith('/feedback/widget/'))
const endpoint = '/api/v1/public/feedback' + (route.params.key ? '/' + encodeURIComponent(String(route.params.key)) : '')
const form = ref<Form | null>(null)
const branch = ref<number | null>(null)
const language = ref<Locale>('en')
const answers = ref<Record<string, string>>({})
const message = ref('')
const attachment = ref<File>()
let attachmentRevision = 0
const contact = ref('')
const contactField = ref<HTMLInputElement>()
const emailChallenge = ref('')
const emailCode = ref('')
const sendingCode = ref(false)
const codeNotice = ref('')
const needsEmailCode = computed(() => Boolean(form.value?.email_verification && contact.value.trim()))
watch(contact, () => {
  emailChallenge.value = ''
  emailCode.value = ''
  codeNotice.value = ''
})
const rating = ref<number | null>(null)
const consent = ref(false)
const step = ref<'feedback' | 'contact' | 'verify'>('feedback')
const stepHeading = ref<HTMLHeadingElement>()
const consentField = ref<HTMLInputElement>()
const stepNumber = computed(() => ({ feedback: 1, contact: 2, verify: 3 })[step.value])

async function showStep(next: typeof step.value) {
  step.value = next
  error.value = ''
  await nextTick()
  if (next === 'verify') verificationField.value?.querySelector('input')?.focus()
  else stepHeading.value?.focus()
}

async function submitWithoutContact() {
  if (!consentField.value?.reportValidity()) return
  contact.value = ''
  await submit()
}

function submitStep() {
  if (!embedded.value && step.value === 'feedback') return showStep('contact')
  if (!embedded.value && step.value === 'contact' && needsEmailCode.value) return requestEmailCode()
  return submit()
}
const reference = ref('')
const tracking = ref('')
const referenceCopied = ref(false)
const copyFailed = ref(false)
const verificationField = ref<HTMLElement>()
const receiptTitle = ref<HTMLElement>()

async function copyReceipt() {
  copyFailed.value = false
  try {
    await navigator.clipboard.writeText(reference.value)
    referenceCopied.value = true
  } catch {
    referenceCopied.value = false
    copyFailed.value = true
  }
}
const busy = ref(false)
const error = ref('')
let previousPayload = ''
let submissionKey = ''
const text = computed(() => language.value === 'ta' ? {
  continue: 'தொடரவும்', back: 'பின்செல்லவும்', contactTitle: 'உங்களை எவ்வாறு தொடர்புகொள்வது?', verifyTitle: 'குறியீட்டை உள்ளிடவும்', anonymous: 'தொடர்பு விவரங்கள் இல்லாமல் அனுப்பவும்', changeEmail: 'வேறு மின்னஞ்சலைப் பயன்படுத்தவும்', verifySubmit: 'சரிபார்த்து அனுப்பவும்',
  title: 'கருத்தைப் பகிரவும்', branch: 'கிளை', select: 'கிளையைத் தேர்ந்தெடுக்கவும்', message: 'உங்கள் கருத்து',
  contact: 'மின்னஞ்சல் (விருப்பம்)', rating: 'மதிப்பீடு (விருப்பம்)', noRating: 'மதிப்பீடு இல்லை',
  consent: 'எனது கருத்தை மதிப்பாய்வு செய்யவும், மின்னஞ்சல் கொடுத்திருந்தால் என்னைத் தொடர்புகொள்ளவும் சம்மதிக்கிறேன்.',
  submit: 'கருத்தை அனுப்பவும்', submitted: 'உங்கள் கருத்து பெறப்பட்டது.', reference: 'குறிப்பு எண்',
  requestCode: 'மின்னஞ்சல் குறியீட்டை அனுப்பவும்', emailCode: 'மின்னஞ்சல் சரிபார்ப்புக் குறியீடு',
  codeSent: 'ஆறு இலக்கக் குறியீட்டிற்கு உங்கள் மின்னஞ்சலைச் சரிபார்க்கவும்.',
  codeFailed: 'குறியீட்டை அனுப்ப முடியவில்லை. மீண்டும் முயலவும்.',
  attachment: 'இணைப்பு (விருப்பம்)', attachmentHelp: 'PDF, PNG அல்லது JPEG, அதிகபட்சம் 512 KB.',
  attachmentInvalid: '512 KB அல்லது அதற்குக் குறைவான கோப்பைத் தேர்ந்தெடுக்கவும்.',
  option: 'ஒரு பதிலைத் தேர்ந்தெடுக்கவும்',
  instruction: 'உங்கள் அனுபவத்தைப் பகிரவும். மருத்துவ விவரங்கள் அல்லது அடையாள எண்களைச் சேர்க்க வேண்டாம்.',
} : {
  continue: 'Continue', back: 'Back', contactTitle: 'How can we reach you?', verifyTitle: 'Enter your code', anonymous: 'Submit without contact details', changeEmail: 'Use a different email', verifySubmit: 'Verify and submit',
  title: 'Share feedback', branch: 'Branch', select: 'Select a branch', message: 'Your feedback',
  contact: 'Email (optional)', rating: 'Rating (optional)', noRating: 'No rating',
  consent: 'I agree that this organisation may review my feedback and contact me if I provide an email address.',
  submit: 'Send feedback', submitted: 'Your feedback has been received.', reference: 'Reference',
  requestCode: 'Send email code', emailCode: 'Email verification code',
  codeSent: 'Check your email for a six-digit code.',
  codeFailed: 'Could not send a verification code. Try again.',
  attachment: 'Attachment (optional)', attachmentHelp: 'PDF, PNG or JPEG, up to 512 KB.',
  attachmentInvalid: 'Choose a file of 512 KB or less.',
  option: 'Select an answer',
  instruction: 'Tell us about your experience. Leave out medical details and identity numbers.',
})

onMounted(async () => {
  try {
    form.value = (await api.get<Form>(endpoint)).data
    answers.value = Object.fromEntries(form.value.questions.map(question => [question.id, '']))
    if (form.value.branches.length === 1) branch.value = form.value.branches[0].id
  } catch (failure) {
    error.value = errorMessage(failure, 'This feedback form is unavailable.')
  }
})

async function requestEmailCode() {
  if (!needsEmailCode.value || sendingCode.value || !contactField.value?.reportValidity()) return
  sendingCode.value = true
  error.value = ''
  codeNotice.value = ''
  const email = contact.value
  try {
    const { data } = await api.post<{ challenge: string }>('/api/v1/public/feedback/email-code', { contact_email: email })
    if (contact.value === email) {
      emailChallenge.value = data.challenge
      emailCode.value = ''
      codeNotice.value = text.value.codeSent
      if (!embedded.value) await showStep('verify')
    }
  } catch (failure) {
    error.value = errorMessage(failure, text.value.codeFailed)
  } finally {
    sendingCode.value = false
  }
}

function chooseAttachment(event: Event) {
  const field = event.target as HTMLInputElement
  attachment.value = field.files?.[0]
  attachmentRevision++
  field.setCustomValidity((attachment.value?.size ?? 0) > 512 * 1024 ? text.value.attachmentInvalid : '')
  field.reportValidity()
}

function withAttachment(payload: Record<string, unknown>, file: File) {
  const body = new FormData()
  for (const [key, value] of Object.entries(payload)) {
    if (value === null || value === undefined) continue
    if (key === 'answers') {
      for (const [id, answer] of Object.entries(value as Record<string, string>)) body.append('answers[' + id + ']', answer)
    } else {
      body.append(key, value === true ? '1' : String(value))
    }
  }
  body.append('attachment', file)
  return body
}

async function submit() {
  if (!form.value || busy.value || sendingCode.value || (needsEmailCode.value && !emailChallenge.value)) return
  busy.value = true
  error.value = ''
  const payload = {
    branch_id: branch.value, message: message.value, contact_email: contact.value || null,
    language: language.value, rating: rating.value, consent: consent.value,
    consent_version: form.value.consent_version,
    ...(needsEmailCode.value ? { email_challenge: emailChallenge.value, email_code: emailCode.value } : {}),
    ...(form.value.questions_version ? { questions_version: form.value.questions_version, answers: answers.value } : {}),
  }
  const serialized = JSON.stringify(attachment.value ? { ...payload, attachmentRevision } : payload)
  if (serialized !== previousPayload) {
    previousPayload = serialized
    submissionKey = crypto.randomUUID()
  }
  try {
    const { data } = await api.post<{ reference: string; tracking_code?: string }>(endpoint, attachment.value ? withAttachment(payload, attachment.value) : payload, { headers: { 'Idempotency-Key': submissionKey } })
    reference.value = data.reference
    tracking.value = data.tracking_code ?? ''
    await nextTick()
    receiptTitle.value?.focus()
    message.value = ''
    attachment.value = undefined
    answers.value = {}
    contact.value = ''
    previousPayload = ''
    submissionKey = ''
  } catch (failure) {
    if (step.value === 'verify') {
      const input = verificationField.value?.querySelector('input')
      input?.focus()
      input?.select()
    }
    error.value = errorMessage(failure, 'We could not send your feedback. Try again.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="entry customer-entry" :class="{ 'embedded-feedback': embedded }" :lang="language">
    <header v-if="!embedded" class="customer-header">
      <div class="brand"><span class="mark" aria-hidden="true">{{ (form?.organisation || 'Yaandu CX').charAt(0) }}</span>{{ form?.organisation || 'Yaandu CX' }}</div>
      <label class="customer-language"><span class="sr-only">Language / மொழி</span>
        <select v-model="language"><option value="en">English</option><option value="ta">தமிழ்</option></select>
      </label>
    </header>
    <div class="entry-panel feedback-public portal-page">
      <p v-if="embedded && form" class="brand">{{ form.organisation }}</p>
      <div v-if="!embedded && !reference" class="portal-steps" aria-hidden="true">
        <span v-for="index in 3" :key="index" :class="{ complete: index <= stepNumber }"></span>
      </div>
      <h1 v-if="!reference" ref="stepHeading" tabindex="-1">{{ step === 'contact' ? text.contactTitle : step === 'verify' ? text.verifyTitle : text.title }}</h1>
      <p v-if="form?.channel">{{ form.channel.name }}</p>
      <p v-if="!form && !error" role="status">Loading feedback form…</p>
      <p v-if="error" role="alert" class="error">{{ error }}</p>
      <section v-if="reference" class="feedback-receipt" role="status">
        <span class="portal-receipt-mark" aria-hidden="true">✓</span>
        <h1 ref="receiptTitle" tabindex="-1">{{ language === 'ta' ? text.submitted : 'Thank you' }}</h1>
        <p v-if="language === 'en'">{{ text.submitted }} Our team will review it.</p>
        <div class="portal-reference">
          <p>{{ text.reference }} <code>{{ reference }}</code></p>
          <button v-if="language === 'en'" type="button" class="secondary" @click="copyReceipt">{{ referenceCopied ? 'Reference copied' : 'Copy reference' }}</button>
          <p v-if="copyFailed">Select the reference above to copy it.</p>
        </div>
        <template v-if="tracking">
          <p>{{ language === 'ta' ? 'இந்த கண்காணிப்பு குறியீட்டைப் பாதுகாப்பாகச் சேமிக்கவும்.' : 'Save this private tracking code.' }} <code>{{ tracking }}</code></p>
        </template>
        <div v-if="language === 'en'" class="portal-next">
          <h2>What happens next</h2>
          <ol><li>We review your feedback.</li><li>The team checks what happened.</li><li>{{ tracking ? 'Use your reference and private tracking code to check for updates.' : 'Keep your reference. If email sign-in is available, request a code to check for updates.' }}</li></ol>
        </div>
        <a class="primary workspace-action portal-track-link" href="/track" :target="embedded ? '_blank' : undefined" rel="noopener noreferrer">{{ language === 'ta' ? 'கருத்தின் நிலையைப் பார்க்கவும்' : 'Track feedback' }}</a>
      </section>
      <template v-else-if="form">
        <p v-if="!form.branches.length" role="status">Feedback is currently unavailable.</p>
        <form v-else @submit.prevent="submitStep">
          <fieldset v-show="embedded || step === 'feedback'" class="portal-fields" :disabled="!embedded && step !== 'feedback'">
          <label v-if="embedded">Language / மொழி
            <select v-model="language"><option value="en">English</option><option value="ta">தமிழ்</option></select>
          </label>
          <p class="form-help">{{ text.instruction }}</p>
          <template v-for="question in form.questions" :key="question.id">
            <fieldset v-if="Object.keys(question.options).length === 4" class="portal-choices">
              <legend>{{ question.label[language] }}</legend>
              <label v-for="(option, choice) in question.options" :key="choice">
                <input v-model="answers[question.id]" class="sr-only" type="radio" :name="'question-' + question.id" :value="choice" :required="question.required">
                {{ option[language] }}
              </label>
              <button v-if="!question.required && answers[question.id]" type="button" class="text-button" @click="answers[question.id] = ''">{{ language === 'ta' ? 'அழி' : 'Clear' }}</button>
            </fieldset>
            <label v-else>{{ question.label[language] }}
              <select v-model="answers[question.id]" :required="question.required">
                <option value="">{{ text.option }}</option>
                <option v-for="(label, choice) in question.options" :key="choice" :value="choice">{{ label[language] }}</option>
              </select>
            </label>
          </template>
          <FeedbackRating v-model="rating" :label="text.rating" :clear-label="text.noRating" />
          <div class="public-fields portal-branch">
            <label>{{ text.branch }}
              <select v-model="branch" required :disabled="!!form.channel">
                <option :value="null" disabled>{{ text.select }}</option>
                <option v-for="item in form.branches" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
            </label>

          </div>
          <label>{{ text.message }} <textarea v-model="message" rows="5" minlength="5" maxlength="4000" required></textarea></label>
          <template v-if="form.attachments_enabled">
            <label>{{ text.attachment }}
              <input type="file" accept=".pdf,.png,.jpg,.jpeg" aria-describedby="attachment-help" @change="chooseAttachment">
            </label>
            <p id="attachment-help" class="form-help">{{ text.attachmentHelp }}</p>
          </template>
          </fieldset>
          <fieldset v-show="embedded || step === 'contact'" :disabled="!embedded && step !== 'contact'" class="portal-contact">
          <legend class="sr-only">{{ language === 'ta' ? text.contact : 'Contact and consent' }}</legend>
          <p v-if="!embedded && language === 'en'" class="entry-intro">You can submit without contact details and receive a private tracking code.</p>
          <label>{{ text.contact }} <input ref="contactField" v-model.trim="contact" type="email" autocomplete="email" maxlength="254"></label>
          <template v-if="embedded && needsEmailCode">
            <button class="secondary" type="button" :disabled="busy || sendingCode" @click="requestEmailCode">{{ text.requestCode }}</button>
            <p v-if="codeNotice" role="status">{{ codeNotice }}</p>
            <label v-if="emailChallenge">{{ text.emailCode }}
              <input v-model="emailCode" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
            </label>
          </template>
          <label class="check-label"><input ref="consentField" v-model="consent" type="checkbox" required> {{ text.consent }}</label>
          </fieldset>
          <fieldset ref="verificationField" v-if="step === 'verify'" class="portal-fields">
            <p v-if="codeNotice" role="status">{{ codeNotice }}</p>
            <label><span class="sr-only">{{ text.emailCode }}</span>
              <VerificationCode v-model="emailCode" />
            </label>
          </fieldset>
          <button class="primary" :disabled="busy || sendingCode || (embedded && needsEmailCode && !emailChallenge)">{{ embedded ? text.submit : step === 'feedback' ? text.continue : step === 'verify' ? text.verifySubmit : needsEmailCode ? text.requestCode : text.submit }}</button>
          <button v-if="!embedded && step === 'contact' && contact" type="button" class="text-button" :disabled="busy || sendingCode" @click="submitWithoutContact">{{ text.anonymous }}</button>
          <button v-if="!embedded && step === 'contact'" type="button" class="text-button" :disabled="busy || sendingCode" @click="showStep('feedback')">{{ text.back }}</button>
          <button v-if="step === 'verify'" type="button" class="text-button" :disabled="busy || sendingCode" @click="showStep('contact')">{{ text.changeEmail }}</button>
        </form>
      </template>
      <a v-if="!reference && !route.path.startsWith('/feedback/widget/')" class="entry-footer" href="/track">{{ language === 'ta' ? 'கருத்தின் நிலையைப் பார்க்கவும்' : 'Track existing feedback' }}</a>
    </div>
  </main>
</template>

<style scoped>
.customer-entry { font-family: var(--staff-font); }
</style>
