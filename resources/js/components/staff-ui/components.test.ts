import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import Avatar from './Avatar.vue'
import BulkBar from './BulkBar.vue'
import Button from './Button.vue'
import DataTable from './DataTable.vue'
import FormField from './FormField.vue'
import Menu from './Menu.vue'
import ProgressBar from './ProgressBar.vue'
import Ring from './Ring.vue'
import SegmentedTabs from './SegmentedTabs.vue'
import SegmentBar from './SegmentBar.vue'
import StatusBadge from './StatusBadge.vue'
import Stepper from './Stepper.vue'
import Timeline from './Timeline.vue'
import { nextIndex, percentage } from './types'

async function render(content: ReturnType<typeof h>) {
  const html = await renderToString(createSSRApp({ render: () => content }))
  return html.replace(/<!--[\s\S]*?-->/g, '')
}

describe('staff component rendering', () => {
  it('prevents duplicate submission while loading and defaults to button type', async () => {
    const html = await render(h(Button, { loading: true }, () => 'Save'))
    expect(html).toContain('type="button" disabled aria-busy="true"')
    expect(html).toContain('Save')
  })

  it('connects a visible disabled reason and names icon-only actions', async () => {
    const disabled = await render(h(Button, { disabledReason: 'Choose a row first.' }, () => 'Assign'))
    const id = disabled.match(/aria-describedby="([^"]+)"/)?.[1]
    expect(id).toBeTruthy()
    expect(disabled).toContain('disabled')
    expect(disabled).toContain('id="' + id + '"')
    expect(disabled).toContain('Choose a row first.')
    const icon = await render(h(Button, { icon: 'search', iconLabel: 'Find tickets' }))
    expect(icon).toContain('class="sr-only">Find tickets')
  })

  it('renders real labels for status and avatar variants', async () => {
    const html = await render(h('div', [
      h(StatusBadge, { label: 'Breached', tone: 'danger' }),
      h(Avatar, { name: 'Synthetic Reviewer' }),
      h(Avatar),
    ]))
    expect(html).toContain('data-tone="danger"')
    expect(html).toContain('Breached')
    expect(html).toContain('aria-hidden="true">SR')
    expect(html).toContain('role="img" aria-label="Unassigned"')
  })

  it('connects a label and both feedback messages to the control', async () => {
    const html = await render(h(FormField, { label: 'Summary', hint: 'Use a phrase.', error: 'Enter a summary.' },
      { default: ({ control }: { control: Record<string, unknown> }) => h('input', control) }))
    const id = html.match(/<label for="([^"]+)"/)?.[1]
    expect(id).toBeTruthy()
    expect(html).toContain('id="' + id + '"')
    expect(html).toContain('aria-describedby="' + id + '-hint ' + id + '-error"')
    expect(html).toContain('aria-invalid="true"')
    expect(html).toContain('role="alert"')
  })

  it('provides selected tab and panel relationships and preserves a zero count', async () => {
    const html = await render(h(SegmentedTabs, {
      label: 'Ticket views', modelValue: 'open', tabs: [{ label: 'Open', id: 'open', count: 0 }, { label: 'All', id: 'all' }],
    }, { default: () => 'Rows' }))
    const panelId = html.match(/aria-controls="([^"]+-panel-open)"/)?.[1]
    expect(panelId).toBeTruthy()
    expect(html).toContain('role="tablist" aria-label="Ticket views"')
    expect(html).toContain('aria-selected="true"')
    expect(html).toContain('class="ui-tab-count">0')
    expect(html).toContain('id="' + panelId + '"')
    expect(html).toContain('role="tabpanel"')
  })

  it('exposes menu structure and the current choice', async () => {
    const html = await render(h(Menu, { label: 'Role', selected: 'branch', items: [{ id: 'branch', label: 'Branch' }] }))
    expect(html).toContain('aria-haspopup="menu"')
    expect(html).toContain('aria-expanded="false"')
    expect(html).toContain('role="menuitemradio" aria-checked="true"')
  })

  it('renders selectable rows, loading, errors, and empty content', async () => {
    const props = {
      label: 'Tickets', rows: ['One'], columns: [{ key: 'title', label: 'Title' }],
      rowKey: (row: unknown) => String(row), rowLabel: (row: unknown) => String(row),
      selectable: true, selected: ['One'],
    }
    expect(await render(h(DataTable, props))).toContain('aria-label="Select One" checked')
    expect(await render(h(DataTable, { ...props, loading: true }))).toContain('role="status">Loading…')
    expect(await render(h(DataTable, { ...props, error: 'Unavailable' }))).toContain('role="alert">Unavailable')
    expect(await render(h(DataTable, { ...props, rows: [] }, { empty: () => 'No tickets' }))).toContain('No tickets')
  })

  it('renders progress, ring and segments with accessible value descriptions', async () => {
    const html = await render(h('div', [
      h(ProgressBar, { value: 3, max: 4, label: 'Resolved' }),
      h(Ring, { value: 75, label: 'On time' }),
      h(SegmentBar, { label: 'Priority', segments: [{ label: 'High', value: 2, tone: 'warning' }] }),
    ]))
    expect(html).toContain('aria-label="Resolved" aria-valuemin="0" aria-valuemax="100" aria-valuenow="75"')
    expect(html).toContain('aria-label="On time, 75%"')
    expect(html).toContain('aria-label="Priority, High 2"')
  })

  it('preserves workflow semantics and hides bulk actions without a selection', async () => {
    const html = await render(h('div', [
      h(Stepper, { label: 'Workflow', steps: [{ id: 'a', label: 'Review', state: 'current' }] }),
      h(Timeline, { label: 'Activity', items: [{ id: 'a', title: 'Reviewed', datetime: '2026-12-07', time: '7 Dec' }] }),
      h(BulkBar, { count: 0 }, () => 'Clear selection'),
    ]))
    expect(html).toContain('aria-current="step"')
    expect(html).toContain('<time datetime="2026-12-07">7 Dec')
    expect(html).not.toContain('Clear selection')
  })
})

describe('keyboard navigation and chart normalization', () => {
  it('moves by axis and wraps around enabled items', () => {
    expect(nextIndex('ArrowLeft', 0, 3, 'horizontal')).toBe(2)
    expect(nextIndex('ArrowDown', 2, 3, 'vertical')).toBe(0)
    expect(nextIndex('ArrowUp', 1, 3, 'vertical')).toBe(0)
    expect(nextIndex('ArrowUp', 1, 3, 'horizontal')).toBeUndefined()
  })

  it('handles Home, End, and an empty option set', () => {
    expect(nextIndex('Home', 2, 3, 'horizontal')).toBe(0)
    expect(nextIndex('End', 0, 3, 'vertical')).toBe(2)
    expect(nextIndex('End', 0, 0, 'vertical')).toBeUndefined()
  })

  it('clamps progress and handles invalid totals', () => {
    expect(percentage(11, 10)).toBe(100)
    expect(percentage(-1, 10)).toBe(0)
    expect(percentage(4, 0)).toBe(0)
    expect(percentage(NaN)).toBe(0)
  })
})
