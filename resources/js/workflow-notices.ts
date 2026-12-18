import { computed, inject, provide, readonly, ref, type InjectionKey } from 'vue'
import type { WorkflowNotice } from './components/WorkflowNoticeSummary.vue'
import { api } from './session'
import { caseError } from './casework/types'

function noticeFeed() {
  const notices = ref<WorkflowNotice[]>([])
  const loaded = ref(false)
  const error = ref('')
  const denied = ref(false)
  const reading = ref(false)
  const updateError = ref('')
  let lastRequest = -Infinity
  let pending: Promise<void> | undefined

  function refresh(afterWrite = false): Promise<void> | undefined {
    if (pending) return afterWrite ? pending.then(() => refresh(true)) : pending
    if (!afterWrite && (document.hidden || Date.now() - lastRequest < 60_000)) return
    if (afterWrite) updateError.value = ''
    lastRequest = Date.now()
    pending = api.get<{ data: WorkflowNotice[] }>('/api/v1/workflow-notices')
      .then(({ data }) => {
        notices.value = data.data
        loaded.value = true
        denied.value = false
        error.value = ''
      })
      .catch(failure => {
        denied.value = failure.response?.status === 403
        if (denied.value) notices.value = []
        error.value = caseError(failure, 'Workflow notices could not be loaded.')
      })
      .finally(() => { pending = undefined })
    return pending
  }

  async function markRead(ids: number[]) {
    if (reading.value || !ids.length) return
    reading.value = true
    updateError.value = ''
    let failures = 0
    try {
      for (let offset = 0; offset < ids.length; offset += 5) {
        const results = await Promise.allSettled(ids.slice(offset, offset + 5).map(id => api.put('/api/v1/workflow-notices/' + id)))
        failures += results.filter(result => result.status === 'rejected').length
      }
      await refresh(true)
      if (failures) updateError.value = failures === ids.length ? 'The notices could not be marked as read.' : 'Some notices could not be marked as read.'
    } finally {
      reading.value = false
    }
  }

  return {
    notices: readonly(notices), loaded: readonly(loaded), denied: readonly(denied),
    error: computed(() => updateError.value || error.value), refresh, reading, markRead,
  }
}

const key: InjectionKey<ReturnType<typeof noticeFeed>> = Symbol('workflow notices')
export function provideWorkflowNotices() {
  const feed = noticeFeed()
  provide(key, feed)
  return feed
}

export function useWorkflowNotices() {
  return inject(key)!
}
