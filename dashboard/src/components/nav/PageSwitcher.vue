<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { getAccountQuota, type AccountQuota } from '@/api/quota'
import { quotaErrorMessage } from '@/api/quotaError'
import { validateNewPageSlug } from '@/api/page'
import { isAxiosError } from 'axios'
import AccountQuotaSummary from '@/components/accounts/AccountQuotaSummary.vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { usePageStore } from '@/stores/page'
import { DialogPortal, DialogOverlay, DialogContent, DialogTitle } from 'reka-ui'
import DialogCloseButton from '@/components/ui/DialogCloseButton.vue'
import NewPageThemeDialog from '@/components/nav/NewPageThemeDialog.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
import { useAuthStore } from '@/stores/auth'
import { usePageDraftStore } from '@/stores/pageDraft'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{
  close: []
  deleted: []
}>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const pageStore = usePageStore()
const pageDraftStore = usePageDraftStore()
const auth = useAuthStore()

const quota = ref<AccountQuota | null>(null)
const quotaLoadError = ref('')
watch(
  () => props.open,
  async (open) => {
    if (!open) return
    quota.value = null
    quotaLoadError.value = ''
    try {
      quota.value = await getAccountQuota()
    } catch {
      quotaLoadError.value = t('quota.load_failed')
    }
  },
  { immediate: true },
)

const newPageSlug = ref('')
const newPageError = ref('')
const themeDialogOpen = ref(false)
const checkingSlug = ref(false)
const deletingSlug = ref<string | null>(null)
const deleteConfirmText = ref('')
const deleteError = ref('')
const deleteErrorOpen = ref(false)
const editingSlug = ref<string | null>(null)
const editSlugText = ref('')
const editSlugError = ref('')

function navigateToPage(slug: string) {
  router.push({
    name: 'dashboard',
    params: { slug, section: route.params.section ?? 'profile' },
    query: route.query,
    hash: route.hash,
  })
}

async function saveEditSlug(oldSlug: string) {
  if (oldSlug === pageStore.page?.slug && pageDraftStore.isDirty) return
  editSlugError.value = ''
  const newSlug = editSlugText.value.trim()
  if (!newSlug || newSlug === oldSlug) {
    editingSlug.value = null
    return
  }

  try {
    await pageStore.update(oldSlug, { slug: newSlug })
    editingSlug.value = null
    emit('close')
    navigateToPage(newSlug)
  } catch (error: unknown) {
    editSlugError.value = getErrorMessage(error) || t('page_switcher.error_update')
  }
}

function startEditSlug(slug: string) {
  editingSlug.value = slug
  editSlugText.value = slug
  editSlugError.value = ''
}

async function chooseTheme() {
  newPageError.value = ''
  const slug = newPageSlug.value.trim()
  if (!slug || checkingSlug.value) return

  checkingSlug.value = true
  try {
    await validateNewPageSlug(slug)
    themeDialogOpen.value = true
  } catch (e: unknown) {
    newPageError.value =
      isAxiosError(e) && e.response?.status === 422 && e.response.data?.errors?.slug
        ? t('page_switcher.slug_taken')
        : (quotaErrorMessage(e) ?? t('page_switcher.error_create'))
  } finally {
    checkingSlug.value = false
  }
}

async function createPage(theme: string) {
  const slug = newPageSlug.value.trim()
  if (!slug || pageStore.saving) return

  try {
    await pageStore.create(slug, theme)
    themeDialogOpen.value = false
    emit('close')
    newPageSlug.value = ''
    router.push({
      name: 'dashboard',
      params: { slug, section: 'profile' },
      query: { fresh: 'true' },
    })
  } catch (e: unknown) {
    themeDialogOpen.value = false
    newPageError.value = quotaErrorMessage(e) ?? t('page_switcher.error_create')
  }
}

async function startDelete(slug: string): Promise<void> {
  deletingSlug.value = slug
  deleteConfirmText.value = ''
  await nextTick()
  document.getElementById(`delete-page-${slug}`)?.focus()
}

async function deletePage(slug: string) {
  if (pageStore.saving || deleteConfirmText.value !== slug) return
  if (slug === pageStore.page?.slug && pageDraftStore.isDirty) return

  deleteErrorOpen.value = false
  try {
    await pageStore.remove(slug)
    emit('deleted')
    emit('close')
    deletingSlug.value = null
    deleteConfirmText.value = ''

    // Redirect to first available page
    const nextSlug = pageStore.pages[0]?.slug
    if (nextSlug) {
      router.push({ name: 'dashboard', params: { slug: nextSlug, section: 'profile' } })
    } else {
      router.push({ name: 'dashboard-root' })
    }
  } catch (error: unknown) {
    deleteError.value = getErrorMessage(error) || t('page_switcher.error_delete')
    deleteErrorOpen.value = true
  }
}

function getErrorMessage(error: unknown): string | undefined {
  if (typeof error !== 'object' || error === null || !('response' in error)) return undefined
  const response = error.response
  if (typeof response !== 'object' || response === null || !('data' in response)) return undefined
  const data = response.data
  if (typeof data !== 'object' || data === null || !('message' in data)) return undefined
  return typeof data.message === 'string' ? data.message : undefined
}

function switchPage(slug: string) {
  emit('close')
  navigateToPage(slug)
}
</script>

<template>
  <ErrorToast
    v-model:open="deleteErrorOpen"
    :msg="deleteError"
  />
  <DialogPortal>
    <DialogOverlay class="dialog-overlay" />
    <DialogContent class="dialog-content">
      <DialogTitle class="dialog-title">{{ t('page_switcher.title') }}</DialogTitle>

      <Transition name="collapse"
        ><AccountQuotaSummary
          v-if="quota"
          :quota="quota"
          compact
          style="margin-bottom: 16px"
        />
      </Transition>
      <Transition name="collapse"
        ><p
          v-if="quotaLoadError"
          role="alert"
        >
          {{ quotaLoadError }}
        </p></Transition
      >

      <div class="page-list">
        <div
          v-for="p in pageStore.pages"
          :key="p.id"
          class="page-item"
        >
          <button
            v-if="editingSlug !== p.slug"
            type="button"
            class="page-item-info"
            :aria-label="t('page_switcher.switch_to', { title: p.title || p.slug, slug: p.slug })"
            :aria-current="p.slug === pageStore.page?.slug ? 'page' : undefined"
            @click="switchPage(p.slug)"
          >
            <img
              v-if="p.image_url"
              :src="p.image_url"
              class="small-avatar"
              alt=""
            />
            <span class="page-item-title">{{ p.title }}</span>
            <span class="page-item-slug">/{{ p.slug }}</span>

            <span
              v-if="p.slug === pageStore.page?.slug"
              class="badge"
              >{{ t('page_switcher.active') }}</span
            >
          </button>
          <div
            v-else
            class="page-item-info-edit"
          >
            <input
              v-model="editSlugText"
              class="input input-sm"
              @keyup.enter="saveEditSlug(p.slug)"
            />
            <button
              class="btn btn-primary btn-sm"
              :disabled="pageStore.saving"
              @click="saveEditSlug(p.slug)"
            >
              {{ t('common.save') }}
            </button>
            <button
              class="btn btn-ghost btn-sm"
              @click="editingSlug = null"
            >
              {{ t('common.cancel') }}
            </button>
            <div
              v-if="editSlugError"
              class="error-msg text-xs"
            >
              {{ editSlugError }}
            </div>
          </div>

          <div
            v-if="editingSlug !== p.slug"
            class="page-item-actions"
          >
            <button
              v-if="deletingSlug !== p.slug && p.permissions.change_slug"
              class="btn btn-secondary btn-sm"
              :disabled="p.slug === pageStore.page?.slug && pageDraftStore.isDirty"
              @click="startEditSlug(p.slug)"
            >
              {{ t('page_switcher.edit_url') }}
            </button>

            <template v-if="p.permissions.delete">
              <button
                v-if="deletingSlug !== p.slug"
                class="btn btn-ghost btn-sm text-danger"
                :disabled="pageStore.saving"
                @click="startDelete(p.slug)"
              >
                {{ t('page_switcher.delete') }}
              </button>
              <Transition name="collapse">
                <div
                  v-if="deletingSlug === p.slug"
                  class="delete-confirm"
                  :aria-busy="pageStore.saving"
                >
                  <p class="delete-confirm__title">
                    {{ t('page_switcher.delete_title', { title: p.title || p.slug }) }}
                  </p>
                  <p
                    :id="`delete-page-desc-${p.id}`"
                    class="delete-confirm__desc"
                  >
                    {{ t('page_switcher.delete_consequences', { slug: p.slug }) }}
                  </p>
                  <label :for="`delete-page-${p.slug}`">
                    {{ t('page_switcher.type_to_confirm', { slug: p.slug }) }}
                  </label>
                  <input
                    :id="`delete-page-${p.slug}`"
                    v-model="deleteConfirmText"
                    :aria-describedby="`delete-page-desc-${p.id}`"
                    :disabled="pageStore.saving"
                    autocomplete="off"
                    spellcheck="false"
                    class="input input-sm"
                  />
                  <Transition name="collapse">
                    <p
                      v-if="p.slug === pageStore.page?.slug && pageDraftStore.isDirty"
                      class="delete-confirm__desc"
                    >
                      {{ t('page_switcher.delete_dirty') }}
                    </p>
                  </Transition>
                  <div class="delete-confirm__actions">
                    <button
                      class="btn btn-ghost btn-sm"
                      :disabled="pageStore.saving"
                      @click="deletingSlug = null"
                    >
                      {{ t('common.cancel') }}
                    </button>
                    <button
                      class="btn btn-danger btn-sm"
                      :disabled="
                        pageStore.saving ||
                        deleteConfirmText !== p.slug ||
                        (p.slug === pageStore.page?.slug && pageDraftStore.isDirty)
                      "
                      @click="deletePage(p.slug)"
                    >
                      {{
                        t(pageStore.saving ? 'page_switcher.deleting' : 'page_switcher.delete_page')
                      }}
                    </button>
                  </div>
                </div>
              </Transition>
            </template>
          </div>
        </div>
      </div>

      <div
        v-if="auth.user?.permissions.create_page"
        class="create-page"
      >
        <h4 class="create-page-title">{{ t('page_switcher.create_title') }}</h4>
        <form
          @submit.prevent="chooseTheme"
          class="create-page-form"
          :data-theme-dialog-open="themeDialogOpen ? '' : undefined"
        >
          <input
            v-model="newPageSlug"
            :placeholder="t('page_switcher.new_slug_placeholder')"
            class="input"
            required
            pattern="[a-z0-9\-]+"
          />
          <button
            type="submit"
            class="btn btn-primary"
            :disabled="pageStore.saving || checkingSlug || !newPageSlug"
          >
            {{ t('page_switcher.create') }}
          </button>
        </form>
        <div
          v-if="newPageError"
          class="error-msg"
        >
          {{ newPageError }}
        </div>
        <NewPageThemeDialog
          v-model:open="themeDialogOpen"
          :busy="pageStore.saving"
          @select="createPage"
        />
      </div>

      <DialogCloseButton class="dialog-close" />
    </DialogContent>
  </DialogPortal>
</template>

<style scoped>
/* Dialog Styles */
.dialog-overlay {
  background-color: var(--overlay);
  position: fixed;
  inset: 0;
  z-index: 50;
  backdrop-filter: blur(2px);
}

.dialog-content {
  background-color: var(--card);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-lg);
  position: fixed;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 90vw;
  max-width: 500px;
  max-height: 85vh;
  padding: 16px;
  z-index: 51;
  overflow-y: auto;
  border: 1px solid var(--border);
}

.dialog-title {
  margin: 0 0 16px;
  font-weight: 600;
  font-size: 18px;
  color: var(--foreground);
}

.dialog-close {
  position: absolute;
  top: 16px;
  right: 16px;
  background: none;
  border: none;
  padding: 4px;
  cursor: pointer;
  color: var(--muted-foreground);
  border-radius: 4px;
  transition:
    background var(--transition-smooth),
    color var(--transition-smooth);
}

.dialog-close:hover {
  background: var(--muted);
  color: var(--foreground);
}

.page-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 24px;
}

.page-item {
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: 12px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.page-item-info {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  width: 100%;
  min-height: 39px;
  padding: 4px;
  border-radius: var(--radius-sm);
  text-align: left;
}

.page-item-info:hover {
  background: var(--muted);
}

.page-item-info-edit {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.page-item-title {
  font-weight: 500;
}

.page-item-slug {
  color: var(--muted-foreground);
  font-size: 14px;
}

.badge {
  background: var(--primary);
  color: var(--primary-foreground);
  font-size: 10px;
  padding: 2px 6px;
  border-radius: 10px;
  font-weight: 600;
}

.page-item-actions {
  display: flex;
  justify-content: space-between;
}

.delete-confirm {
  display: flex;
  gap: 8px;
  flex-direction: column;
  align-items: stretch;
  width: 100%;
  min-width: 0;
  overflow-wrap: anywhere;
}

.delete-confirm__title {
  margin: 0;
  font-weight: 600;
}

.delete-confirm__desc {
  margin: 0;
  color: var(--muted-foreground);
  font-size: 13px;
}

.delete-confirm__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}

.create-page {
  border-top: 1px solid var(--border);
  padding-top: 16px;
}

.create-page-title {
  font-size: 14px;
  font-weight: 600;
  margin: 0 0 12px;
}

.create-page-form {
  display: flex;
  gap: 8px;
}

.create-page-form .input {
  flex: 1;
}

.error-msg {
  color: var(--destructive);
  font-size: 14px;
  margin-top: 8px;
}
</style>
