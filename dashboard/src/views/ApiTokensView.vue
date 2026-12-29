<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhKey, PhPlus } from '@phosphor-icons/vue'
import { getAllPages } from '@/api/page'
import * as api from '@/api/tokens'
import TokenDialog from '@/components/tokens/TokenDialog.vue'
import TokenList from '@/components/tokens/TokenList.vue'
import TokenSetup from '@/components/tokens/TokenSetup.vue'
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import PageHeading from '@/components/ui/PageHeading.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import { useAuthStore } from '@/stores/auth'
import type { Page } from '@/types'

const { t } = useI18n()
const auth = useAuthStore()
const tokens = ref<api.ApiToken[]>([])
const mcpUrl = ref<string | null>(null)
const pages = ref<Page[]>([])
const loading = ref(true)
const loadFailed = ref(false)
const busy = ref(false)
const message = ref('')
const successOpen = ref(false)
const errorOpen = ref(false)

const dialogOpen = ref(false)
const editing = ref<api.ApiToken | null>(null)
const plainTextToken = ref<string | null>(null)
const revoking = ref<api.ApiToken | null>(null)
const createButton = ref<HTMLButtonElement | null>(null)
let opener: Element | null = null

const deletionCauses = computed(() =>
  ['sign_in', 'account_disabled', ...(auth.user?.role === 'employee' ? ['moved'] : [])].map((key) =>
    t(`api_tokens.deletion.${key}`),
  ),
)

async function refresh(): Promise<void> {
  const [list, available] = await Promise.all([api.getTokens(), getAllPages()])
  tokens.value = list.items
  mcpUrl.value = list.mcp_url
  pages.value = available
}

async function load(): Promise<void> {
  loading.value = true
  loadFailed.value = false
  try {
    await refresh()
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

async function run(
  action: () => Promise<void>,
  success: string | null,
  failure: string,
): Promise<boolean> {
  if (busy.value) return false
  busy.value = true
  successOpen.value = false
  errorOpen.value = false
  try {
    await action()
    if (success !== null) {
      message.value = success
      successOpen.value = true
    }
    return true
  } catch {
    message.value = failure
    errorOpen.value = true
    return false
  } finally {
    busy.value = false
  }
}

function openDialog(token: api.ApiToken | null): void {
  opener = document.activeElement
  editing.value = token
  plainTextToken.value = null
  dialogOpen.value = true
}

function askToRevoke(token: api.ApiToken): void {
  opener = document.activeElement
  revoking.value = token
}

function returnFocus(event: Event): void {
  event.preventDefault()
  plainTextToken.value = null
  const target = opener?.isConnected ? opener : createButton.value
  if (target instanceof HTMLElement) target.focus()
}

async function submit(payload: api.TokenPayload, expiresAt: string | null): Promise<void> {
  const token = editing.value
  const saved = await run(
    async () => {
      if (token) {
        const updated = await api.updateToken(token.id, payload)
        tokens.value = tokens.value.map((item) => (item.id === updated.id ? updated : item))
        dialogOpen.value = false
      } else {
        plainTextToken.value = (await api.createToken(payload, expiresAt)).plain_text_token
      }
    },
    token ? t('api_tokens.saved') : null,
    t('api_tokens.save_failed'),
  )
  if (saved) await reload()
}

async function revoke(): Promise<void> {
  const token = revoking.value
  if (!token) return
  await run(
    async () => {
      await api.revokeToken(token.id)
      tokens.value = tokens.value.filter((candidate) => candidate.id !== token.id)
      revoking.value = null
    },
    t('api_tokens.revoked'),
    t('api_tokens.revoke_failed'),
  )
}

/** The change is already saved, so a failure must not look like a failed save. */
async function reload(): Promise<void> {
  try {
    await refresh()
  } catch {
    loadFailed.value = true
  }
}

function copy(text: string): void {
  void run(
    () => navigator.clipboard.writeText(text),
    t('api_tokens.copied'),
    t('api_tokens.copy_failed'),
  )
}

onMounted(load)
</script>

<template>
  <div class="settings-content v-stack">
    <PageHeading
      class="settings-page-heading"
      :icon="PhKey"
      :eyebrow="t('page_heading.settings')"
      :title="t('api_tokens.title')"
      :description="t('api_tokens.description')"
    />

    <Transition
      name="collapse"
      mode="out-in"
    >
      <p
        v-if="loading"
        class="settings-stack text-muted"
        role="status"
      >
        {{ t('common.loading') }}
      </p>
      <section
        v-else-if="loadFailed"
        class="card settings-stack"
        role="alert"
      >
        <p>{{ t('api_tokens.load_failed') }}</p>
        <button
          class="btn btn-secondary"
          type="button"
          @click="load"
        >
          {{ t('security_audit.retry') }}
        </button>
      </section>
      <div
        v-else
        class="settings-stack"
      >
        <BorderHeadingCard
          as="section"
          class="token-card"
          :title="t('api_tokens.list_title')"
          grouped
        >
          <TransitionGroup name="collapse">
            <p
              v-if="tokens.length === 0"
              key="empty"
              class="section-desc"
              role="status"
            >
              {{ t('api_tokens.empty') }}
            </p>
            <TokenList
              v-else
              key="list"
              :tokens="tokens"
              :editing-id="dialogOpen ? (editing?.id ?? null) : null"
              :revoking-id="revoking?.id ?? null"
              :busy="busy"
              @edit="openDialog"
              @revoke="askToRevoke"
            />
          </TransitionGroup>
          <button
            ref="createButton"
            class="btn btn-primary"
            type="button"
            :disabled="busy"
            aria-haspopup="dialog"
            :aria-expanded="dialogOpen && editing === null"
            :aria-controls="dialogOpen && editing === null ? 'api-token-dialog' : undefined"
            @click="openDialog(null)"
          >
            <PhPlus
              :size="16"
              aria-hidden="true"
            />
            {{ t('api_tokens.new') }}
          </button>
        </BorderHeadingCard>

        <BorderHeadingCard
          as="section"
          v-if="mcpUrl !== null"
          class="token-card"
          :title="t('api_tokens.connect_title')"
          :description="t('api_tokens.connect_help')"
          grouped
        >
          <div>
            <span class="madlink-dense-label">{{ t('api_tokens.mcp_url') }}</span>
            <p class="token-card__url">
              <code>{{ mcpUrl }}</code>
            </p>
          </div>
          <TokenSetup
            :url="mcpUrl"
            :token="t('api_tokens.placeholder')"
            :busy="busy"
            @copy="copy"
          />
        </BorderHeadingCard>

        <BorderHeadingCard
          as="section"
          class="token-card"
          :title="t('api_tokens.behavior_title')"
          grouped
        >
          <div class="section-desc">
            <p>{{ t('api_tokens.deletion.title') }}</p>
            <ul class="token-card__causes">
              <li
                v-for="cause in deletionCauses"
                :key="cause"
              >
                {{ cause }}
              </li>
            </ul>
          </div>
          <p class="section-desc">{{ t('api_tokens.running_assistant') }}</p>
        </BorderHeadingCard>
      </div>
    </Transition>

    <TokenDialog
      v-if="auth.user"
      v-model:open="dialogOpen"
      :token="editing"
      :plain-text-token="plainTextToken"
      :mcp-url="mcpUrl"
      :user="auth.user"
      :pages="pages"
      :busy="busy"
      @submit="submit"
      @copy="copy"
      @close-auto-focus="returnFocus"
    />
    <ConfirmDialog
      id="api-token-revoke-dialog"
      :open="revoking !== null"
      :title="t('api_tokens.revoke_title')"
      :description="t('api_tokens.revoke_help', { name: revoking?.name })"
      :confirm-text="t('api_tokens.revoke')"
      :loading="busy"
      danger
      @update:open="
        (open) => {
          if (!open) revoking = null
        }
      "
      @confirm="revoke"
      @close-auto-focus="returnFocus"
    />
    <SuccessToast
      v-model:open="successOpen"
      :msg="message"
    />
    <ErrorToast
      v-model:open="errorOpen"
      :msg="message"
    />
  </div>
</template>

<style scoped>
.settings-content {
  min-width: 0;
}
.settings-page-heading,
.settings-stack {
  width: 100%;
  max-width: 980px;
  margin-inline: auto;
}
.settings-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}
.token-card {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}
.token-card > .section-desc {
  margin: 0;
}
.token-card__url {
  overflow-wrap: anywhere;
}
.token-card__causes {
  margin: 4px 0 0;
  padding-left: 20px;
}
</style>
