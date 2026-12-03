<script setup lang="ts">
import { onMounted, ref } from 'vue'
import * as accountsApi from '@/api/accounts'
import type { AuditRecord } from '@/api/accounts'
import SecurityAuditEntry from '@/components/settings/SecurityAuditEntry.vue'
import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'
import { FileCheck2 } from '@lucide/vue'

const audits = ref<AuditRecord[]>([])
const { t } = useI18n()
const loading = ref(true)
const error = ref(false)

async function load(): Promise<void> {
  loading.value = true
  error.value = false

  try {
    audits.value = await accountsApi.getAudits()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="settings-content v-stack">
    <PageHeading
      class="settings-page-heading"
      :icon="FileCheck2"
      :eyebrow="t('page_heading.security')"
      :title="t('page_heading.audit_title')"
      :description="t('page_heading.audit_desc')"
    />

    <section
      class="card settings-section"
      :aria-label="t('page_heading.audit_title')"
    >
      <Transition
        name="collapse"
        mode="out-in"
      >
        <div
          v-if="loading"
          class="settings-loading"
          role="status"
        >
          {{ t('security_audit.loading') }}
        </div>
        <div
          v-else-if="error"
          class="notice notice--error"
          role="alert"
        >
          <p>{{ t('security_audit.load_error') }}</p>
          <button
            class="btn btn-secondary"
            type="button"
            @click="load"
          >
            {{ t('security_audit.retry') }}
          </button>
        </div>
        <p
          v-else-if="audits.length === 0"
          class="settings-loading"
          role="status"
        >
          {{ t('security_audit.empty') }}
        </p>
        <ol
          v-else
          class="audit-list"
        >
          <li
            v-for="audit in audits"
            :key="audit.id"
          >
            <SecurityAuditEntry :audit="audit" />
          </li>
        </ol>
      </Transition>
    </section>
  </div>
</template>

<style scoped>
.settings-content {
  min-width: 0;
}
.settings-page-heading {
  width: 100%;
  max-width: 980px;
  margin-inline: auto;
}
.settings-section {
  display: grid;
  width: 100%;
  max-width: 980px;
  gap: 12px;
  margin-inline: auto;
}
.settings-loading {
  color: var(--muted-foreground);
}
.audit-list {
  display: grid;
  gap: 20px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.audit-list > li + li {
  padding-top: 20px;
  border-top: 1px solid var(--border);
}
.notice {
  padding: 10px 12px;
  border-radius: var(--radius-sm);
}
.notice--error {
  color: var(--destructive);
  background: var(--destructive-subtle);
}
</style>
