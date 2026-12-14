import { inject, provide, readonly, ref, type InjectionKey } from 'vue'
import type { WorkflowNotice } from './components/WorkflowNoticeSummary.vue'
import { api } from './session'
import { caseError } from './casework/types'

function noticeFeed() {
  const notices = ref<WorkflowNotice[]>([])
  const loaded = ref(false)
  const error = ref('')
  let lastRequest = -Infinity
  let pending: Promise<void> | undefined

  function refresh(afterWrite = false) {
    if (pending) return pending
    if (!afterWrite && (document.hidden || Date.now() - lastRequest < 60_000)) return
    lastRequest = Date.now()
    pending = api.get<{ data: WorkflowNotice[] }>('/api/v1/workflow-notices')
      .then(({ data }) => {
        notices.value = data.data
        loaded.value = true
        error.value = ''
      })
      .catch(failure => {
        error.value = caseError(failure, 'Workflow notices could not be loaded.')
      })
      .finally(() => { pending = undefined })
    return pending
  }

  return { notices: readonly(notices), loaded: readonly(loaded), error: readonly(error), refresh }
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
