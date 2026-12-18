<script setup lang="ts" generic="Row">
import { computed } from 'vue'

const props = withDefaults(defineProps<{
  label: string
  columns: readonly { key: string; label: string }[]
  rows: readonly Row[]
  rowKey: (row: Row) => string
  rowLabel: (row: Row) => string
  selected?: readonly string[]
  selectable?: boolean
  loading?: boolean
  error?: string
}>(), { selected: () => [] })
const emit = defineEmits<{ 'update:selected': [keys: string[]] }>()
const selectedKeys = computed(() => new Set(props.selected))
const visibleKeys = computed(() => props.rows.map(props.rowKey))
const visibleSelected = computed(() => visibleKeys.value.filter(key => selectedKeys.value.has(key)).length)

function toggle(keys: readonly string[], event: Event) {
  const updated = new Set(props.selected)
  for (const key of keys) {
    if ((event.target as HTMLInputElement).checked) updated.add(key)
    else updated.delete(key)
  }
  emit('update:selected', [...updated])
}
</script>

<template>
  <div class="ui-table-scroll" role="region" :aria-label="label" tabindex="0">
    <table class="ui-table" :aria-label="label" :aria-busy="loading || undefined">
      <thead>
        <tr>
          <th v-if="selectable" class="ui-table-selector" scope="col">
            <input type="checkbox" aria-label="Select all visible rows" :disabled="loading || !!error || !rows.length"
              :checked="rows.length > 0 && visibleSelected === rows.length"
              :indeterminate.prop="visibleSelected > 0 && visibleSelected < rows.length"
              @change="toggle(visibleKeys, $event)">
          </th>
          <th v-for="column in columns" :key="column.key" scope="col">{{ column.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="loading || error || !rows.length">
          <td :colspan="columns.length + (selectable ? 1 : 0)">
            <div v-if="loading" class="ui-table-loading" role="status"><slot name="loading">Loading…</slot></div>
            <div v-else-if="error" class="ui-feedback-error" role="alert"><slot name="error" :error="error">{{ error }}</slot></div>
            <slot v-else name="empty">No records.</slot>
          </td>
        </tr>
        <template v-else>
          <tr v-for="row in rows" :key="rowKey(row)" :class="{ 'ui-table-selected': selectable && selectedKeys.has(rowKey(row)) }">
            <td v-if="selectable" class="ui-table-selector">
              <input type="checkbox" :aria-label="'Select ' + rowLabel(row)" :checked="selectedKeys.has(rowKey(row))"
                @change="toggle([rowKey(row)], $event)">
            </td>
            <td v-for="column in columns" :key="column.key"><slot name="cell" :row="row" :column="column">{{ rowLabel(row) }}</slot></td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
</template>
