<script setup lang="ts">
import DisabledReasonTooltip from './DisabledReasonTooltip.vue'

export interface MatrixColumn {
  key: string
  label: string
}

export interface MatrixRow {
  key: string
  label: string
  disabled?: boolean
  disabledReason?: string | null
}

const props = withDefaults(
  defineProps<{
    groupLabel?: string
    actionLabel: string
    columns: MatrixColumn[]
    rows: MatrixRow[]
    disabled?: boolean
  }>(),
  {
    disabled: false,
  },
)

defineSlots<{
  label?: (props: { row: MatrixRow }) => unknown
  icon?: () => unknown
  cell: (props: {
    row: MatrixRow
    column: MatrixColumn
    disabled: boolean
    disabledReason: string | null
  }) => unknown
}>()
</script>

<template>
  <div class="permissions-table">
    <table>
      <thead>
        <tr>
          <th scope="col">{{ props.actionLabel }}</th>
          <th
            v-for="column in props.columns"
            :key="column.key"
            scope="col"
            class="permissions-table__column"
          >
            {{ column.label }}
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-if="props.groupLabel"
          class="permissions-table__group"
        >
          <th
            :colspan="props.columns.length + 1"
            scope="rowgroup"
          >
            <span class="permissions-table__group-label">
              <slot name="icon" />
              {{ props.groupLabel }}
            </span>
          </th>
        </tr>
        <tr
          v-for="row in props.rows"
          :key="row.key"
          class="permissions-table__row"
          :class="{ 'permissions-table__row--disabled': props.disabled || row.disabled }"
        >
          <th
            scope="row"
            style="height: 65px; min-height: 65px"
          >
            <slot
              name="label"
              :row="row"
            >
              <DisabledReasonTooltip
                v-if="row.disabledReason"
                :reason="row.disabledReason"
                reason-as-description
                >{{ row.label }}</DisabledReasonTooltip
              >
              <template v-else>{{ row.label }}</template>
            </slot>
          </th>
          <td
            v-for="column in props.columns"
            :key="column.key"
            class="permissions-table__cell"
          >
            <slot
              name="cell"
              :row="row"
              :column="column"
              :disabled="props.disabled || Boolean(row.disabled)"
              :disabled-reason="row.disabledReason ?? null"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.permissions-table {
  width: 100%;
  overflow-x: auto;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--card);
}

.permissions-table table {
  width: 100%;
  min-width: 360px;
  border-spacing: 0;
  border-collapse: separate;
}

.permissions-table th,
.permissions-table td {
  padding: 12px 14px;
  border-bottom: 1px solid var(--border);
}

.permissions-table thead th {
  color: var(--muted-foreground);
  font-size: 11px;
  font-weight: 600;
  text-align: left;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  background: var(--card);
}

.permissions-table th:first-child {
  min-width: 190px;
}

.permissions-table__column,
.permissions-table__cell {
  width: 112px;
  min-width: 112px;
  text-align: center !important;
}

.permissions-table__cell {
  line-height: 0;
  vertical-align: middle;
}

.permissions-table__cell :deep(.permission-checkbox),
.permissions-table__cell :deep(.global-checkbox) {
  padding: 0;
  line-height: 0;
  vertical-align: middle;
}

.permissions-table__cell :deep(.permission-checkbox > span),
.permissions-table__cell :deep(.global-checkbox > span) {
  display: flex;
  align-items: center;
  justify-content: center;
  line-height: 0;
}

.permissions-table__cell :deep(.permission-checkbox svg),
.permissions-table__cell :deep(.global-checkbox svg) {
  display: block;
}

.permissions-table__group th {
  padding-block: 10px;
  color: var(--foreground);
  font-size: 13px;
  font-weight: 650;
  text-align: left;
  background: var(--muted);
}

.permissions-table__group-label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.permissions-table__group-label :deep(svg) {
  color: var(--primary);
}

.permissions-table__row th {
  color: var(--foreground);
  font-size: 13px;
  font-weight: 450;
  text-align: left;
}

.permissions-table__row:last-child th,
.permissions-table__row:last-child td {
  border-bottom: 0;
}

.permissions-table__row--disabled th {
  color: var(--muted-foreground);
}

@media (max-width: 480px) {
  .permissions-table table {
    min-width: 300px;
  }

  .permissions-table th,
  .permissions-table td {
    padding: 11px 12px;
  }

  .permissions-table__column,
  .permissions-table__cell {
    width: 88px;
    min-width: 88px;
  }
}
</style>
