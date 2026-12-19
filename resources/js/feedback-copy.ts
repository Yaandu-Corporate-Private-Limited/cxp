export type Locale = 'en' | 'ta'
export type Translation = Partial<Record<Locale, string>>

export function translationLocale(value: Translation, locale: Locale): Locale {
  return value[locale]?.trim() ? locale : locale === 'ta' ? 'en' : 'ta'
}

export function translated(value: Translation, locale: Locale) {
  return value[translationLocale(value, locale)]?.trim() || ''
}

const en = {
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
  clear: 'Clear', track: 'Track feedback', existing: 'Track existing feedback',
  saveCode: 'Save this private tracking code.',
}

const ta: Record<keyof typeof en, string> = {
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
  clear: 'அழி', track: 'கருத்தின் நிலையைப் பார்க்கவும்', existing: 'கருத்தின் நிலையைப் பார்க்கவும்',
  saveCode: 'இந்த கண்காணிப்பு குறியீட்டைப் பாதுகாப்பாகச் சேமிக்கவும்.',
}

export const feedbackCopy = { en, ta }
