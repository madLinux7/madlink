<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { AuditRecord } from '@/api/accounts'

const props = defineProps<{ audit: AuditRecord }>()
const { t, te, locale } = useI18n()
const expanded = ref(false)
const description = computed(() => {
  const key = `security_audit.events.${props.audit.event.replaceAll('.', '_')}`
  return te(key) ? t(key) : t('security_audit.unknown_event')
})
const actor = computed(
  () =>
    props.audit.actor?.email ||
    props.audit.actor?.name ||
    t(
      props.audit.event.startsWith('console.')
        ? 'security_audit.console'
        : 'security_audit.unavailable_actor',
    ),
)
const target = computed(
  () =>
    props.audit.target?.email || props.audit.target?.name || t('security_audit.unavailable_target'),
)
const time = computed(() => {
  const date = new Date(props.audit.created_at)
  return Number.isNaN(date.getTime())
    ? t('security_audit.unknown_time')
    : new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(
        date,
      )
})
</script>

<template>
  <article class="audit-entry">
    <h2 class="audit-title">{{ description }}</h2>
    <dl class="audit-fields">
      <div class="audit-field">
        <dt>{{ t('security_audit.actor') }}</dt>
        <dd>{{ actor }}</dd>
      </div>
      <div class="audit-field">
        <dt>{{ t('security_audit.target') }}</dt>
        <dd>{{ target }}</dd>
      </div>
      <div class="audit-field">
        <dt>{{ t('security_audit.time') }}</dt>
        <dd>
          <time :datetime="audit.created_at">{{ time }}</time>
        </dd>
      </div>
    </dl>
    <button
      class="audit-details-toggle"
      type="button"
      :aria-expanded="expanded"
      :aria-controls="`audit-details-${audit.id}`"
      @click="expanded = !expanded"
    >
      {{ t('security_audit.details') }}
      <span aria-hidden="true">{{ expanded ? '−' : '+' }}</span>
    </button>
    <Transition name="collapse">
      <dl
        v-if="expanded"
        :id="`audit-details-${audit.id}`"
        class="audit-details"
      >
        <div class="audit-field">
          <dt>{{ t('security_audit.event_key') }}</dt>
          <dd>
            <code>{{ audit.event }}</code>
          </dd>
        </div>
        <div class="audit-field">
          <dt>{{ t('security_audit.record_id') }}</dt>
          <dd>
            <code>{{ audit.id }}</code>
          </dd>
        </div>
        <div
          v-if="audit.actor"
          class="audit-field"
        >
          <dt>{{ t('security_audit.actor_id') }}</dt>
          <dd>
            <code>{{ audit.actor.id }}</code>
          </dd>
        </div>
        <div
          v-if="audit.target"
          class="audit-field"
        >
          <dt>{{ t('security_audit.target_id') }}</dt>
          <dd>
            <code>{{ audit.target.id }}</code>
          </dd>
        </div>
      </dl>
    </Transition>
  </article>
</template>

<style scoped>
.audit-entry {
  min-width: 0;
}
.audit-title {
  margin: 0 0 12px;
  font-family: var(--font-sans);
  font-size: 14px;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.audit-fields {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(140px, 0.7fr);
  gap: 16px;
  margin: 0;
}
.audit-field {
  min-width: 0;
}
.audit-field dt {
  color: var(--muted-foreground);
  font-size: 12px;
  margin-bottom: 4px;
}
.audit-field dd {
  margin: 0;
  font-size: 13px;
  overflow-wrap: anywhere;
  user-select: text;
}
.audit-details-toggle {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 36px;
  margin-top: 8px;
  padding: 4px 0;
  border: 0;
  background: none;
  color: var(--muted-foreground);
  font: inherit;
  font-size: 12px;
  cursor: pointer;
}
.audit-details-toggle:hover {
  color: var(--foreground);
}
.audit-details-toggle:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 4px;
  border-radius: 2px;
}
.audit-details {
  display: grid;
  gap: 12px;
  margin: 8px 0 0;
  padding: 12px;
  background: var(--muted);
  border-radius: var(--radius-sm);
}
@media (max-width: 760px) {
  .audit-fields {
    grid-template-columns: 1fr;
    gap: 12px;
  }
}
</style>
