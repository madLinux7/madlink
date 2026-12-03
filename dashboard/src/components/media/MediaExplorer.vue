<script setup lang="ts">
import BorderHeadingCard from '@/components/ui/BorderHeadingCard.vue'
import { TabsRoot, TabsList, TabsTrigger, TabsContent } from 'reka-ui'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave } from 'vue-router'
import { useTemplateRef, watch, nextTick } from 'vue'
import type { MediaItem } from '@/api/media'
import { mediaCategories, type MediaCategory } from '@/api/media'
import { useMediaExplorer } from '@/composables/useMediaExplorer'
import { useMediaAccess } from '@/composables/useMediaAccess'
import MediaSearchField from './MediaSearchField.vue'
import MediaStorageCard from './MediaStorageCard.vue'
import MediaGallery from './MediaGallery.vue'
import MediaPreviewDialog from './MediaPreviewDialog.vue'
import MediaDeleteDialog from './MediaDeleteDialog.vue'
import SuccessToast from '@/components/ui/SuccessToast.vue'
import ErrorToast from '@/components/ui/ErrorToast.vue'
const { t } = useI18n()
const { canDeleteUnused } = useMediaAccess()
const {
  query,
  search,
  category,
  items,
  pagination,
  summary,
  selected,
  loading,
  loadError,
  busy,
  preview,
  previewItem,
  successOpen,
  errorOpen,
  errorMessage,
  allSelected,
  selectable,
  load,
  changeCategory,
  changePage,
  toggle,
  toggleAll,
  requestDeletion,
  closeDeletion,
  confirmDeletion,
} = useMediaExplorer()
const library = useTemplateRef<InstanceType<typeof BorderHeadingCard>>('library')
let returnFocus: HTMLElement | null = null
function rememberFocus() {
  returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null
}
function restoreFocus() {
  ;(returnFocus?.isConnected && !returnFocus.matches(':disabled')
    ? returnFocus
    : (library.value?.$el as HTMLElement | undefined)
  )?.focus()
}
watch(busy, async (value) => {
  if (!value && !preview.value && returnFocus) {
    await nextTick()
    restoreFocus()
  }
})
function openPreview(item: MediaItem) {
  if (busy.value || preview.value) return
  rememberFocus()
  previewItem.value = item
}
function openDeletion(unused = false) {
  rememberFocus()
  void requestDeletion(unused)
}
onBeforeRouteLeave(() => !busy.value)

function selectCategory(value: string | number) {
  if (mediaCategories.includes(value as MediaCategory)) changeCategory(value as MediaCategory)
}
</script>
<template>
  <div class="media-explorer v-stack">
    <Transition name="collapse"
      ><MediaStorageCard
        v-if="summary"
        :summary="summary"
    /></Transition>
    <BorderHeadingCard
      as="section"
      :title="t('media.search_label')"
      ref="library"
      class="media-explorer__library"
      tabindex="-1"
    >
      <Transition name="collapse"
        ><p
          v-if="busy && !preview"
          role="status"
        >
          {{ t('media.preparing') }}
        </p></Transition
      >
      <MediaSearchField
        v-model="query"
        :disabled="busy"
      />
      <TabsRoot
        :model-value="category"
        activation-mode="manual"
        @update:model-value="selectCategory"
      >
        <TabsList
          class="media-explorer__tabs"
          :aria-label="t('media.categories')"
        >
          <TabsTrigger
            v-for="tab in mediaCategories"
            :key="tab"
            :value="tab"
            :disabled="busy"
            class="media-explorer__tab"
            >{{ t(`media.category.${tab}`) }}</TabsTrigger
          >
        </TabsList>
        <TabsContent :value="category">
          <MediaGallery
            :items="items"
            :empty-message="search ? t('media.search_empty') : undefined"
            :selected="selected"
            :pagination="pagination"
            :loading="loading"
            :error="loadError"
            :busy="busy"
            :all-selected="allSelected"
            :selectable-count="selectable.length"
            @toggle="toggle"
            @toggle-all="toggleAll"
            @preview="openPreview"
            @page="changePage"
            @retry="load"
            @delete="openDeletion()"
          >
            <template #footer-actions>
              <Transition name="collapse">
                <div
                  v-if="category === 'unused' && canDeleteUnused"
                  class="media-explorer__actions"
                >
                  <button
                    class="btn btn-danger"
                    :disabled="loading || busy || loadError || (!search && pagination.total === 0)"
                    @click="openDeletion(true)"
                  >
                    {{ t('media.delete_unused') }}
                  </button>
                </div>
              </Transition>
            </template>
          </MediaGallery>
        </TabsContent>
      </TabsRoot>
    </BorderHeadingCard>
    <MediaPreviewDialog
      :item="previewItem"
      @close="previewItem = null"
      @restore-focus="restoreFocus"
    />
    <MediaDeleteDialog
      :preview="preview"
      :busy="busy"
      @close="closeDeletion"
      @confirm="confirmDeletion"
      @restore-focus="restoreFocus"
    />
    <SuccessToast
      v-model:open="successOpen"
      :msg="t('media.deleted')"
    />
    <ErrorToast
      v-model:open="errorOpen"
      :msg="errorMessage"
    />
  </div>
</template>
<style scoped>
.media-explorer {
  min-width: 0;
}
.media-explorer__library {
  display: grid;
  gap: 20px;
  min-width: 0;
}
.media-explorer__actions {
  display: flex;
  justify-content: flex-end;
}
.media-explorer__tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  border-bottom: 1px solid var(--border);
  margin-bottom: 20px;
  padding-bottom: 12px;
}
.media-explorer__tab {
  padding: 8px 12px;
  color: var(--muted-foreground);
  border-radius: var(--radius-sm);
}
.media-explorer__tab[data-state='active'] {
  background: var(--primary);
  color: var(--primary-foreground);
}
</style>
