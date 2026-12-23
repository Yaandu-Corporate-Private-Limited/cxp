import { computed, inject, provide, readonly, ref, type InjectionKey } from 'vue'
import type { WorkflowNotice } from './components/WorkflowNoticeSummary.vue'
import { api } from './session'
import { caseError } from './casework/types'

function noticeFeed(preview: () => boolean) {
  const unreadIds = ref<number[]>([])
  const notices = ref<WorkflowNotice[]>([])
  const page = ref(1)
  const hasMore = ref(false)
  const paging = ref(false)
  const recent = ref<WorkflowNotice[]>([])
  const loaded = ref(false)
  const error = ref('')
  const denied = ref(false)
  const reading = ref(false)
  const updateError = ref('')
  let lastRequest = -Infinity
  let needsDetails = false
  let pending: Promise<void> | undefined

  function refresh(afterWrite = false, target = page.value): Promise<void> | undefined {
    if (pending) return afterWrite ? pending.then(() => refresh(true, target)) : pending
    if (!afterWrite && (document.hidden || Date.now() - lastRequest < 60_000)) return
    if (afterWrite) updateError.value = ''
    lastRequest = Date.now()
    paging.value = true
    const compact = !needsDetails && preview() ? 1 : undefined
    const fetchPage = (number: number) => api.get<{ data: WorkflowNotice[]; has_more: boolean; unread_ids?: number[] }>(
      '/api/v1/workflow-notices', { params: { preview: compact, compact, page: number > 1 ? number : undefined } },
    )
    pending = Promise.all([fetchPage(target), target > 1 && (!afterWrite || reading.value) ? fetchPage(1) : undefined])
      .then(([{ data }, first]) => {
        if (first) recent.value = first.data.data
        notices.value = data.data
        if (target === 1) recent.value = data.data
        unreadIds.value = data.unread_ids ?? recent.value.filter(item => !item.read_at).map(item => item.id)
        page.value = target
        hasMore.value = data.has_more
        loaded.value = true
        denied.value = false
        error.value = ''
      })
      .catch(failure => {
        denied.value = failure.response?.status === 403
        if (denied.value) {
          recent.value = notices.value = []
          unreadIds.value = []
        }
        error.value = caseError(failure, 'Workflow notices could not be loaded.')
      })
      .finally(() => { pending = undefined; paging.value = false })
    return pending
  }

  // A failed report must fall back to all scoped notices, including those outside the header.
  function loadDetails() {
    const upgrade = !needsDetails && preview()
    needsDetails = true
    return refresh(upgrade, 1)
  }

  async function markRead(ids: number[]) {
    if (reading.value || !ids.length) return
    reading.value = true
    updateError.value = ''
    const currentPage = page.value
    let failures = 0
    try {
      for (let offset = 0; offset < ids.length; offset += 5) {
        const results = await Promise.allSettled(ids.slice(offset, offset + 5).map(id => api.put('/api/v1/workflow-notices/' + id)))
        failures += results.filter(result => result.status === 'rejected').length
      }
      await refresh(true, currentPage)
      if (failures) updateError.value = failures === ids.length ? 'The notices could not be marked as read.' : 'Some notices could not be marked as read.'
    } finally {
      reading.value = false
    }
  }

  return {
    loadDetails, unreadIds, page, hasMore, paging, recent: readonly(recent),
    notices: readonly(notices), loaded: readonly(loaded), denied: readonly(denied),
    error: computed(() => updateError.value || error.value), refresh, reading, markRead,
  }
}

const key: InjectionKey<ReturnType<typeof noticeFeed>> = Symbol('workflow notices')
export function provideWorkflowNotices(preview: () => boolean) {
  const feed = noticeFeed(preview)
  provide(key, feed)
  return feed
}

export function useWorkflowNotices() {
  return inject(key)!
}
