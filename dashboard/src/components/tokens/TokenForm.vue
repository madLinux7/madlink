<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { GlobalPermissions, PageAccessRecord } from '@/api/accounts'
import {
  ownGlobalPermissions,
  ownPageAccess,
  toAbilities,
  toGlobalPermissions,
  withinOwnAccess,
  type ApiToken,
  type TokenAbility,
  type TokenPayload,
} from '@/api/tokens'
import GlobalPermissionsTable from '@/components/accounts/GlobalPermissionsTable.vue'
import PageGrantEditor from '@/components/accounts/PageGrantEditor.vue'
import MadlinkSelectField from '@/components/ui/MadlinkSelectField.vue'
import MadlinkSwitch from '@/components/ui/MadlinkSwitch.vue'
import PermissionCheckbox from '@/components/ui/PermissionCheckbox.vue'
import type { Page, User } from '@/types'
import { formatLocalDateTime } from '@/utils/formatDateTime'

const props = defineProps<{ token: ApiToken | null; user: User; pages: Page[]; busy: boolean }>()
const emit = defineEmits<{ submit: [payload: TokenPayload, expiresAt: string | null] }>()
const { t } = useI18n()

const POPUP_LAYER = 202
const isAccountOwner = props.user.role !== 'employee'
const ownPermissions = ownGlobalPermissions(props.user)
const ownAbilities: TokenAbility[] = [
  ...toAbilities(ownPermissions),
  ...(isAccountOwner ? (['create_pages', 'delete_pages', 'manage_employees'] as const) : []),
  ...(props.user.role === 'superadmin' ? (['manage_instance'] as const) : []),
]
/** Off on every token until ticked, whether or not it mirrors the user's permissions. */
const tickable = (['delete_pages', 'manage_employees', 'manage_instance'] as const).filter(
  (ability) => ownAbilities.includes(ability),
)
const stored = (props.token?.abilities ?? []).filter((ability) => ownAbilities.includes(ability))
const ownAccess = props.pages.map(ownPageAccess)

const name = ref(props.token?.name ?? '')
const lifetime = ref('90')
const endDate = ref('')
const mirrorsGlobal = ref(props.token?.mirrors_global_permissions ?? true)
const permissions = ref<GlobalPermissions>(toGlobalPermissions(stored))
const createsPages = ref(
  isAccountOwner && (mirrorsGlobal.value || stored.includes('create_pages')),
)
const ticks = ref<TokenAbility[]>(tickable.filter((ability) => stored.includes(ability)))
const mirrorsPages = ref(props.token?.mirrors_page_access ?? true)
const pageAccess = ref<PageAccessRecord[]>(
  (props.token?.page_access ?? []).flatMap((access) => {
    const own = ownAccess.find((candidate) => candidate.page_id === access.page_id)
    return own ? [withinOwnAccess(access, own)] : []
  }),
)

const lifetimes = computed(() => [
  ...['30', '90', '365'].map((value) => ({ value, label: t(`api_tokens.lifetimes.${value}`) })),
  { value: 'date', label: t('api_tokens.lifetimes.date') },
  { value: 'unlimited', label: t('api_tokens.lifetimes.unlimited') },
])
const selectablePages = computed(() =>
  props.user.role === 'superadmin' && !ticks.value.includes('manage_instance')
    ? props.pages.filter((page) => page.owner_user_id === props.user.id)
    : props.pages,
)
const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60_000)
  .toISOString()
  .slice(0, 10)

function tick(ability: TokenAbility, enabled: boolean): void {
  ticks.value = enabled
    ? [...ticks.value, ability]
    : ticks.value.filter((candidate) => candidate !== ability)
  pageAccess.value = pageAccess.value.filter((access) =>
    selectablePages.value.some((page) => page.id === access.page_id),
  )
}

function expiresAt(): string | null {
  if (lifetime.value === 'unlimited') return null
  if (lifetime.value === 'date') return new Date(`${endDate.value}T23:59:59`).toISOString()
  const end = new Date()
  end.setDate(end.getDate() + Number(lifetime.value))
  return end.toISOString()
}

function submit(): void {
  if (props.busy) return
  emit(
    'submit',
    {
      name: name.value,
      mirrors_global_permissions: mirrorsGlobal.value,
      abilities: [
        ...(mirrorsGlobal.value ? [] : toAbilities(permissions.value)),
        ...(!mirrorsGlobal.value && createsPages.value ? (['create_pages'] as const) : []),
        ...ticks.value,
      ],
      mirrors_page_access: mirrorsPages.value,
      page_access: mirrorsPages.value ? [] : pageAccess.value,
    },
    props.token ? null : expiresAt(),
  )
}
</script>

<template>
  <form
    class="token-form"
    @submit.prevent="submit"
  >
    <div class="form-field">
      <label
        class="madlink-dense-label"
        for="token-name"
        >{{ t('api_tokens.name') }}</label
      >
      <input
        id="token-name"
        v-model.trim="name"
        required
        maxlength="255"
        autocomplete="off"
        :placeholder="t('api_tokens.name_placeholder')"
      />
    </div>

    <p
      v-if="token"
      class="section-desc"
    >
      {{
        token.expires_at
          ? t('api_tokens.lifetime_fixed', { date: formatLocalDateTime(token.expires_at) })
          : t('api_tokens.lifetime_fixed_unlimited')
      }}
    </p>
    <div
      v-else
      class="token-form__lifetime"
    >
      <div class="form-field">
        <label
          class="madlink-dense-label"
          for="token-lifetime"
          >{{ t('api_tokens.lifetime') }}</label
        >
        <MadlinkSelectField
          id="token-lifetime"
          v-model="lifetime"
          :options="lifetimes"
          :placeholder="t('api_tokens.lifetime')"
          :content-layer="POPUP_LAYER"
        />
      </div>
      <Transition name="collapse">
        <div
          v-if="lifetime === 'date'"
          class="form-field"
        >
          <label
            class="madlink-dense-label"
            for="token-end-date"
            >{{ t('api_tokens.end_date') }}</label
          >
          <input
            id="token-end-date"
            v-model="endDate"
            type="date"
            required
            :min="today"
            max="9999-12-31"
          />
        </div>
      </Transition>
    </div>

    <section class="token-form__section">
      <div class="token-form__switch">
        <div>
          <label for="token-mirrors-global">{{ t('api_tokens.mirror_global') }}</label>
          <p class="form-hint">{{ t('api_tokens.mirror_global_help') }}</p>
        </div>
        <MadlinkSwitch
          id="token-mirrors-global"
          v-model="mirrorsGlobal"
        />
      </div>
      <Transition name="collapse">
        <div
          v-if="!mirrorsGlobal"
          class="token-form__section"
        >
          <GlobalPermissionsTable
            v-model="permissions"
            id-prefix="token"
            :limit="ownPermissions"
            :tooltip-layer="POPUP_LAYER"
          />
          <div
            v-if="isAccountOwner"
            class="token-form__tick"
          >
            <PermissionCheckbox
              id="token-create-pages"
              v-model="createsPages"
            />
            <label for="token-create-pages">{{ t('api_tokens.abilities.create_pages') }}</label>
          </div>
        </div>
      </Transition>
    </section>

    <section class="token-form__section">
      <div class="token-form__switch">
        <div>
          <label for="token-mirrors-pages">{{ t('api_tokens.mirror_pages') }}</label>
          <p class="form-hint">{{ t('api_tokens.mirror_pages_help') }}</p>
        </div>
        <MadlinkSwitch
          id="token-mirrors-pages"
          v-model="mirrorsPages"
        />
      </div>
      <Transition name="collapse">
        <PageGrantEditor
          v-if="!mirrorsPages"
          v-model="pageAccess"
          id-prefix="token"
          :pages="selectablePages"
          :limits="ownAccess"
          :content-layer="POPUP_LAYER"
        />
      </Transition>
    </section>

    <fieldset
      v-if="tickable.length"
      class="token-form__section token-form__extra"
    >
      <legend>{{ t('api_tokens.extra_rights') }}</legend>
      <p class="form-hint">{{ t('api_tokens.extra_rights_help') }}</p>
      <div
        v-for="ability in tickable"
        :key="ability"
        class="token-form__tick"
      >
        <PermissionCheckbox
          :id="`token-${ability}`"
          :model-value="ticks.includes(ability)"
          :aria-describedby="`token-${ability}-help`"
          @update:model-value="tick(ability, $event)"
        />
        <div>
          <label :for="`token-${ability}`">{{ t(`api_tokens.abilities.${ability}`) }}</label>
          <p
            :id="`token-${ability}-help`"
            class="form-hint"
          >
            {{ t(`api_tokens.abilities.${ability}_help`) }}
          </p>
        </div>
      </div>
    </fieldset>

    <button
      class="btn btn-primary token-form__submit"
      type="submit"
      :disabled="busy"
    >
      {{ token ? t('common.save') : t('api_tokens.create') }}
    </button>
  </form>
</template>

<style scoped>
.token-form {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 18px;
}
.token-form > .section-desc {
  margin: 0;
}
.token-form__lifetime {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px 12px;
}
.token-form__section {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}
.token-form__switch {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}
.token-form__switch label,
.token-form__tick label,
.token-form__extra legend {
  font-size: 14px;
  font-weight: 500;
}
.token-form__extra {
  margin: 0;
  padding: 0;
  border: 0;
}
.token-form__tick {
  display: flex;
  align-items: flex-start;
  gap: 10px;
}
.token-form__submit {
  justify-self: end;
}
@media (max-width: 480px) {
  .token-form__lifetime {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
