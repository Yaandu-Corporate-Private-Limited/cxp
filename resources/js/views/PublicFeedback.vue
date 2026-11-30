<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../session'

type Locale = 'en' | 'ta'

type Form = {
  organisation: string
  branches: { id: number; name: string }[]
  channel: { name: string; kind: string } | null
  consent_version: string
  questions_version: string | null
  questions: { id: string; required: boolean; label: Record<Locale, string>; options: Record<string, Record<Locale, string>> }[]
}
const route = useRoute()
const endpoint = '/api/v1/public/feedback' + (route.params.key ? '/' + encodeURIComponent(String(route.params.key)) : '')
const form = ref<Form | null>(null)
const branch = ref<number | null>(null)
const language = ref<Locale>('en')
const answers = ref<Record<string, string>>({})
const message = ref('')
const contact = ref('')
const rating = ref<number | null>(null)
const consent = ref(false)
const reference = ref('')
const tracking = ref('')
const busy = ref(false)
const error = ref('')
let previousPayload = ''
let submissionKey = ''
const text = computed(() => language.value === 'ta' ? {
  title: 'கருத்தைப் பகிரவும்', branch: 'கிளை', select: 'கிளையைத் தேர்ந்தெடுக்கவும்', message: 'உங்கள் கருத்து',
  contact: 'மின்னஞ்சல் (விருப்பம்)', rating: 'மதிப்பீடு (விருப்பம்)', noRating: 'மதிப்பீடு இல்லை',
  consent: 'எனது கருத்தை மதிப்பாய்வு செய்யவும், மின்னஞ்சல் கொடுத்திருந்தால் என்னைத் தொடர்புகொள்ளவும் சம்மதிக்கிறேன்.',
  submit: 'கருத்தை அனுப்பவும்', submitted: 'உங்கள் கருத்து பெறப்பட்டது.', reference: 'குறிப்பு எண்',
  option: 'ஒரு பதிலைத் தேர்ந்தெடுக்கவும்',
  instruction: 'உங்கள் அனுபவத்தைப் பகிரவும். மருத்துவ விவரங்கள் அல்லது அடையாள எண்களைச் சேர்க்க வேண்டாம்.',
} : {
  title: 'Share feedback', branch: 'Branch', select: 'Select a branch', message: 'Your feedback',
  contact: 'Email (optional)', rating: 'Rating (optional)', noRating: 'No rating',
  consent: 'I agree that this organisation may review my feedback and contact me if I provide an email address.',
  submit: 'Send feedback', submitted: 'Your feedback has been received.', reference: 'Reference',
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

async function submit() {
  if (!form.value || busy.value) return
  busy.value = true
  error.value = ''
  const payload = {
    branch_id: branch.value, message: message.value, contact_email: contact.value || null,
    language: language.value, rating: rating.value, consent: consent.value,
    consent_version: form.value.consent_version,
    ...(form.value.questions_version ? { questions_version: form.value.questions_version, answers: answers.value } : {}),
  }
  const serialized = JSON.stringify(payload)
  if (serialized !== previousPayload) {
    previousPayload = serialized
    submissionKey = crypto.randomUUID()
  }
  try {
    const { data } = await api.post<{ reference: string; tracking_code?: string }>(endpoint, payload, { headers: { 'Idempotency-Key': submissionKey } })
    reference.value = data.reference
    tracking.value = data.tracking_code ?? ''
    message.value = ''
    answers.value = {}
    contact.value = ''
    previousPayload = ''
    submissionKey = ''
  } catch (failure) {
    error.value = errorMessage(failure, 'We could not send your feedback. Try again.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="entry" :lang="language">
    <div class="entry-panel feedback-public">
      <p v-if="form" class="brand">{{ form.organisation }}</p>
      <h1>{{ text.title }}</h1>
      <p v-if="form?.channel">{{ form.channel.name }}</p>
      <p v-if="!form && !error" role="status">Loading feedback form…</p>
      <p v-if="error" role="alert" class="error">{{ error }}</p>
      <section v-if="reference" role="status">
        <h2>{{ text.submitted }}</h2>
        <p>{{ text.reference }} <code>{{ reference }}</code></p>
        <template v-if="tracking">
          <p>{{ language === 'ta' ? 'இந்த கண்காணிப்பு குறியீட்டைப் பாதுகாப்பாகச் சேமிக்கவும்.' : 'Save this private tracking code.' }} <code>{{ tracking }}</code></p>
        </template>
        <a href="/track" :target="route.path.startsWith('/feedback/widget/') ? '_blank' : undefined" rel="noopener noreferrer">{{ language === 'ta' ? 'கருத்தின் நிலையைப் பார்க்கவும்' : 'Track feedback' }}</a>
      </section>
      <template v-else-if="form">
        <p v-if="!form.branches.length" role="status">Feedback is currently unavailable.</p>
        <form v-else @submit.prevent="submit">
          <label>Language / மொழி
            <select v-model="language"><option value="en">English</option><option value="ta">தமிழ்</option></select>
          </label>
          <p class="form-help">{{ text.instruction }}</p>
          <label>{{ text.branch }}
            <select v-model="branch" required :disabled="!!form.channel">
              <option :value="null" disabled>{{ text.select }}</option>
              <option v-for="item in form.branches" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select>
          </label>
          <label>{{ text.rating }}
            <select v-model="rating"><option :value="null">{{ text.noRating }}</option><option v-for="value in 5" :key="value" :value="value">{{ value }} / 5</option></select>
          </label>
          <label>{{ text.message }} <textarea v-model="message" rows="5" minlength="5" maxlength="4000" required></textarea></label>
          <label v-for="question in form.questions" :key="question.id">{{ question.label[language] }}
            <select v-model="answers[question.id]" :required="question.required">
              <option value="">{{ text.option }}</option>
              <option v-for="(label, choice) in question.options" :key="choice" :value="choice">{{ label[language] }}</option>
            </select>
          </label>
          <label>{{ text.contact }} <input v-model="contact" type="email" autocomplete="email" maxlength="254"></label>
          <label class="check-label"><input v-model="consent" type="checkbox" required> {{ text.consent }}</label>
          <button class="primary" :disabled="busy">{{ text.submit }}</button>
        </form>
      </template>
    </div>
  </main>
</template>
