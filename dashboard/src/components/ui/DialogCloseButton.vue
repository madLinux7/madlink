<script setup lang="ts">
import { DialogClose } from 'reka-ui'
import { PhX } from '@phosphor-icons/vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<template>
  <DialogClose as-child>
    <button
      type="button"
      class="btn btn-ghost dialog-close-btn"
      :aria-label="t('common.close')"
      v-bind="$attrs"
    >
      <PhX
        :size="20"
        aria-hidden="true"
      />
    </button>
  </DialogClose>
</template>

<style scoped>
.dialog-close-btn {
  font-size: 18px;
  padding: 4px 8px;
}
</style>
