<script setup lang="ts">
import { ref } from 'vue'
import { fetchLicenseText, type LicenseText } from '@/api/about'
import { useI18n } from 'vue-i18n'
import LicenseDisclosure from './LicenseDisclosure.vue'

const props = defineProps<{ reference: LicenseText }>()
const text = ref<string | null>(null)
const loading = ref(false)
const failed = ref(false)

async function load(open = true): Promise<void> {
  if (!open || loading.value || text.value !== null) return
  loading.value = true
  failed.value = false
  try {
    text.value = await fetchLicenseText(props.reference)
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
const { t } = useI18n()
</script>

<template>
  <LicenseDisclosure @update:open="load">
    <template #title
      ><span style="text-decoration: var(--primary) underline">{{
        t('about.original_text')
      }}</span></template
    >
    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="loading"
        key="loading"
        role="status"
      >
        {{ t('about.loading') }}
      </p>
      <div
        v-else-if="failed"
        key="error"
        role="alert"
      >
        <p>{{ t('about.error') }}</p>
        <button
          class="btn btn-secondary"
          @click="load()"
        >
          {{ t('about.retry') }}
        </button>
      </div>
      <pre
        v-else-if="text !== null"
        key="text"
        class="license-text"
        lang="en"
        tabindex="0"
        >{{ text }}</pre>
    </Transition>
  </LicenseDisclosure>
</template>

<style scoped>
.license-text {
  font-family: var(--font-mono), monospace;
  max-height: 420px;
  padding: 16px;
  margin: 0;
  overflow-y: auto;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  color: var(--foreground);
  background: var(--muted);
  border-radius: var(--radius-sm);
  font-size: 12px;
  line-height: 1.6;
}
</style>
