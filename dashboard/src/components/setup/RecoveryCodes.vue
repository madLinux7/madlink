<script setup lang="ts">
import { PhCopy } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'

defineProps<{ recoveryCodes: string[]; busy: boolean }>()
const emit = defineEmits<{ copy: [] }>()
const { t } = useI18n()
</script>
<template>
  <Transition name="collapse">
    <div
      v-if="recoveryCodes.length"
      class="recovery-codes"
    >
      <div class="recovery-codes__header">
        <strong>{{ t('security.recovery_codes_help') }}</strong>
        <button
          class="btn btn-icon"
          :disabled="busy"
          :title="t('security.copy_recovery_codes')"
          :aria-label="t('security.copy_recovery_codes')"
          @click="emit('copy')"
        >
          <PhCopy
            :size="16"
            aria-hidden="true"
          />
        </button>
      </div>
      <code
        v-for="code in recoveryCodes"
        :key="code"
        >{{ code }}</code
      >
    </div>
  </Transition>
</template>
<style scoped>
.recovery-codes {
  display: grid;
  gap: 8px;
  border-top: 1px solid var(--border);
  padding-top: 14px;
  overflow-wrap: anywhere;
}
.recovery-codes__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
</style>
