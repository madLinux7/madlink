<script setup lang="ts">
import MadlinkMatrixTable, { type MatrixColumn, type MatrixRow } from './MadlinkMatrixTable.vue'
export type PermissionColumn = MatrixColumn
export type PermissionRow = MatrixRow
const props = defineProps<{
  groupLabel?: string
  actionLabel: string
  columns: PermissionColumn[]
  rows: PermissionRow[]
  disabled?: boolean
}>()
defineSlots<{
  icon?: () => unknown
  cell: (props: {
    row: PermissionRow
    column: PermissionColumn
    disabled: boolean
    disabledReason: string | null
  }) => unknown
}>()
</script>
<template>
  <MadlinkMatrixTable v-bind="props">
    <template #icon><slot name="icon" /></template>
    <template #cell="cell"
      ><slot
        name="cell"
        v-bind="cell"
    /></template>
  </MadlinkMatrixTable>
</template>
