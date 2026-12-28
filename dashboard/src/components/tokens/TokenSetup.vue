<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PhCopy } from '@phosphor-icons/vue'

const props = defineProps<{ url: string; token: string; busy: boolean }>()
const emit = defineEmits<{ copy: [text: string] }>()
const { t } = useI18n()

const blocks = computed(() => [
  {
    key: 'claude_code',
    text: `claude mcp add --transport http --scope user madlink ${props.url} --header "Authorization: Bearer ${props.token}"`,
  },
  {
    key: 'json',
    text: JSON.stringify(
      {
        mcpServers: {
          madlink: {
            type: 'http',
            url: props.url,
            headers: { Authorization: `Bearer ${props.token}` },
          },
        },
      },
      null,
      2,
    ),
  },
])
</script>

<template>
  <div class="token-setup">
    <div
      v-for="block in blocks"
      :key="block.key"
      class="token-setup__block"
    >
      <div class="token-setup__header">
        <span class="madlink-dense-label">{{ t(`api_tokens.setup.${block.key}`) }}</span>
        <button
          class="btn btn-icon"
          type="button"
          :disabled="busy"
          :title="t(`api_tokens.setup.${block.key}_copy`)"
          :aria-label="t(`api_tokens.setup.${block.key}_copy`)"
          @click="emit('copy', block.text)"
        >
          <PhCopy
            :size="16"
            aria-hidden="true"
          />
        </button>
      </div>
      <pre
        tabindex="0"
        :aria-label="t(`api_tokens.setup.${block.key}`)"
      ><code>{{ block.text }}</code></pre>
    </div>
  </div>
</template>

<style scoped>
.token-setup {
  display: grid;
  gap: 12px;
  min-width: 0;
}
.token-setup__block {
  min-width: 0;
}
.token-setup__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.token-setup pre {
  margin: 0;
  padding: 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--muted);
  font-size: 13px;
  line-height: 1.5;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.token-setup pre:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
</style>
