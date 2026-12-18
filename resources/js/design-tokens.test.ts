import { expect, it } from 'vitest'
import { readFileSync, readdirSync } from 'node:fs'

const theme = readFileSync('resources/css/staff-theme.css', 'utf8')

const tokens = new Map(Array.from(theme.matchAll(/--([\w-]+):\s*([^;]+);/g), m => [m[1], m[2]]))

function luminance(name: string) {
  const hex = tokens.get('staff-' + name)?.slice(1) ?? ''
  expect(hex, name).toMatch(/^(?:[\da-f]{3}|[\da-f]{6})$/i)
  const full = hex.length === 3 ? [...hex].map(c => c + c).join('') : hex
  return [0.2126, 0.7152, 0.0722].reduce((sum, weight, i) => {
    const v = parseInt(full.slice(i * 2, i * 2 + 2), 16) / 255
    return sum + weight * (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)
  }, 0)
}

it('keeps shared text and interactive boundaries legible', () => {
  for (const [foreground, background, threshold] of [
    ['text', 'canvas', 4.5], ['muted', 'surface', 4.5], ['accent', 'surface', 4.5],
    ['sidebar-text', 'ink', 4.5], ['field-border', 'surface', 3], ['field-border', 'canvas', 3],
    ['danger', 'danger-soft', 4.5], ['warning', 'warning-soft', 4.5], ['success', 'success-soft', 4.5],
  ] as const) {
    const a = luminance(foreground)
    const b = luminance(background)
    const contrast = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
    expect(contrast, foreground + ' on ' + background).toBeGreaterThanOrEqual(threshold)
  }
})

it('keeps shared CSS and Vue style blocks free of literal palette colours', () => {
  const files = readdirSync('resources', { recursive: true, encoding: 'utf8' })
    .filter(path => /^(css\/.*\.css|js\/.*\.vue)$/.test(path) && path !== 'css/staff-theme.css')
  expect(files).toContain('css/staff-shell.css')
  expect(files).toContain('js/views/SignIn.vue')
  for (const path of files) {
    const source = readFileSync('resources/' + path, 'utf8')
    const css = path.endsWith('.vue')
      ? Array.from(source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g), m => m[1]).join('\n')
      : source
    expect(css.match(/#[\da-f]{3,8}\b|\brgba?\(\s*\d/ig), path).toBeNull()
  }
})
