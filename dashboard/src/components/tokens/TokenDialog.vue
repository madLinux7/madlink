<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCopy } from '@phosphor-icons/vue'
import {
  DialogContent,
  DialogDescription,
  DialogOverlay,
  DialogPortal,
  DialogRoot,
  DialogTitle,
} from 'reka-ui'
import type { ApiToken, TokenPayload } from '@/api/tokens'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import type { Page, User } from '@/types'
import TokenForm from './TokenForm.vue'
import TokenSetup from './TokenSetup.vue'

const props = defineProps<{
  token: ApiToken | null
  /** Set once the token exists. It cannot be shown again after the dialog closes. */
  plainTextToken: string | null
  mcpUrl: string | null
  user: User
  pages: Page[]
  busy: boolean
}>()
const open = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{
  submit: [payload: TokenPayload, expiresAt: string | null]
  copy: [text: string]
  closeAutoFocus: [event: Event]
}>()
const { t } = useI18n()

const title = computed(() =>
  props.plainTextToken !== null
    ? t('api_tokens.created_title')
    : props.token
      ? t('api_tokens.edit_title')
      : t('api_tokens.new'),
)
const description = computed(() =>
  props.plainTextToken !== null
    ? t('api_tokens.created_help')
    : props.token
      ? t('api_tokens.edit_help')
      : t('api_tokens.new_help'),
)

function keepOpen(event: Event): void {
  if (props.busy || props.plainTextToken !== null) event.preventDefault()
}
</script>

<template>
  <DialogRoot v-model:open="open">
    <DialogPortal>
      <DialogOverlay class="dialog-overlay" />
      <DialogContent
        id="api-token-dialog"
        class="dialog-content token-dialog"
        @escape-key-down="keepOpen"
        @interact-outside="keepOpen"
        @close-auto-focus="emit('closeAutoFocus', $event)"
      >
        <div class="token-dialog__header">
          <div>
            <DialogTitle class="token-dialog__title">{{ title }}</DialogTitle>
            <DialogDescription class="token-dialog__desc">{{ description }}</DialogDescription>
          </div>
          <DialogCloseButton :disabled="busy" />
        </div>
        <Transition
          name="collapse"
          mode="out-in"
        >
          <div
            v-if="plainTextToken !== null"
            class="token-dialog__created"
          >
            <div class="form-field">
              <label
                class="madlink-dense-label"
                for="token-value"
                >{{ t('api_tokens.value') }}</label
              >
              <div class="token-dialog__value">
                <input
                  id="token-value"
                  :value="plainTextToken"
                  readonly
                  @focus="($event.target as HTMLInputElement).select()"
                />
                <button
                  class="btn btn-primary btn-icon"
                  type="button"
                  :disabled="busy"
                  :title="t('api_tokens.copy_value')"
                  :aria-label="t('api_tokens.copy_value')"
                  @click="emit('copy', plainTextToken)"
                >
                  <PhCopy
                    :size="16"
                    aria-hidden="true"
                  />
                </button>
              </div>
            </div>
            <TokenSetup
              v-if="mcpUrl !== null"
              :url="mcpUrl"
              :token="plainTextToken"
              :busy="busy"
              @copy="emit('copy', $event)"
            />
          </div>
          <TokenForm
            v-else
            :token="token"
            :user="user"
            :pages="pages"
            :busy="busy"
            @submit="(payload, expiresAt) => emit('submit', payload, expiresAt)"
          />
        </Transition>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>

<style scoped>
.token-dialog {
  width: min(680px, calc(100vw - 32px));
}
.token-dialog__header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}
.token-dialog__title {
  font-size: 18px;
  font-weight: 600;
}
.token-dialog__desc {
  margin-top: 4px;
  color: var(--muted-foreground);
  font-size: 14px;
  line-height: 1.5;
}
.token-dialog__created {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}
.token-dialog__value {
  display: flex;
  gap: 8px;
}
.token-dialog__value input {
  flex: 1;
  min-width: 0;
  font-family: var(--font-mono), monospace;
}
</style>
