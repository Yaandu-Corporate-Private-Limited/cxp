import type { Staff } from './session'

// Route metadata is unique to one navigation. A later visit must recheck access.
type PendingSession = { controller: AbortController; result: Promise<Staff> }
const pending = new WeakMap<object, PendingSession>()

export function prepareWorkspace(meta: object) {
  const controller = new AbortController()
  const result = import('./session').then(({ fetchStaff }) => fetchStaff(controller.signal))
  // The request can fail before the lazy workspace mounts and handles the error.
  void result.catch(() => undefined)
  pending.set(meta, { controller, result })
}

export function takeWorkspaceSession(meta: object, signal: AbortSignal) {
  const request = pending.get(meta)
  if (!request) return
  pending.delete(meta)
  const cancel = () => request.controller.abort()
  signal.addEventListener('abort', cancel, { once: true })
  return request.result.finally(() => signal.removeEventListener('abort', cancel))
}
