export type Tone = 'danger' | 'warning' | 'success' | 'accent' | 'neutral'

export function percentage(value: number, total = 100) {
  if (!Number.isFinite(value) || !Number.isFinite(total) || total <= 0) return 0
  return Math.min(100, Math.max(0, value / total * 100))
}

export function nextIndex(key: string, index: number, length: number, axis: 'horizontal' | 'vertical') {
  if (!length) return undefined
  if (key === 'Home') return 0
  if (key === 'End') return length - 1
  if (key === (axis === 'horizontal' ? 'ArrowRight' : 'ArrowDown')) return (index + 1) % length
  if (key === (axis === 'horizontal' ? 'ArrowLeft' : 'ArrowUp')) return (index + length - 1) % length
  return undefined
}
