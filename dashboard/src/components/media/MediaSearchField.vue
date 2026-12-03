<script setup lang="ts">
import { PhMagnifyingGlass } from '@phosphor-icons/vue'
import { useId, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'

import { PhX } from '@phosphor-icons/vue'

defineProps<{ disabled?: boolean }>()
const query = defineModel<string>({ required: true })
const id = useId()
const input = useTemplateRef<HTMLInputElement>('input')
const { t } = useI18n()
function clear() {
  query.value = ''
  input.value?.focus()
}
</script>

<template>
  <div class="media-search">
    <div class="media-search__control">
      <PhMagnifyingGlass
        :size="18"
        aria-hidden="true"
        class="media-search__icon"
      />
      <input
        :id="id"
        ref="input"
        v-model="query"
        type="search"
        :placeholder="t('media.search_placeholder')"
        :disabled="disabled"
        maxlength="255"
        autocomplete="off"
        class="media-search__input"
      />
      <Transition name="collapse">
        <button
          v-if="query"
          type="button"
          class="btn btn-ghost media-search__clear"
          :aria-label="t('media.search_clear')"
          :disabled="disabled"
          @click="clear"
        >
          <PhX
            :size="18"
            aria-hidden="true"
          />
        </button>
      </Transition>
    </div>
  </div>
</template>

<style scoped>
.media-search {
  display: grid;
  gap: 6px;
  min-width: 0;
}
.media-search__control {
  position: relative;
  min-width: 0;
}
.media-search__input {
  width: 100%;
  padding-left: 38px;
  padding-right: 42px;
}
.media-search__input::-webkit-search-cancel-button {
  display: none;
}
.media-search__icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--muted-foreground);
  pointer-events: none;
}
.media-search__clear {
  position: absolute;
  right: 4px;
  top: 50%;
  transform: translateY(-50%);
  padding: 6px;
}
</style>
