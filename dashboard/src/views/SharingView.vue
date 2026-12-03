<script setup lang="ts">
import { computed } from 'vue'
import { IdCardLanyard, UserRoundPlus, UserRoundArrowLeft } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import PageHeading from '@/components/ui/PageHeading.vue'
import EmployeeSharing from '@/components/accounts/EmployeeSharing.vue'
import InvitationManagement from '@/components/invitations/InvitationManagement.vue'
const props = defineProps<{ section: 'employee' | 'invite' | 'invites' | 'all-invites' }>()
const emit = defineEmits<{ invited: [] }>()
const { t } = useI18n()
const headings = computed(() => ({
  employee: {
    icon: IdCardLanyard,
    title: t('sharing.employees'),
    description: t('sharing.description'),
  },
  invite: {
    icon: UserRoundPlus,
    title: t('sharing.invite'),
    description: t('invitations.create_description'),
  },
  invites: {
    icon: UserRoundArrowLeft,
    title: t('invitations.title'),
    description: t('invitations.description'),
  },
  'all-invites': {
    icon: UserRoundArrowLeft,
    title: t('nav.all_invites'),
    description: t('invitations.all_description'),
  },
}))
</script>
<template>
  <div class="sharing-view v-stack">
    <PageHeading
      :icon="headings[props.section].icon"
      :eyebrow="props.section === 'all-invites' ? t('nav.administration') : t('sharing.title')"
      :title="headings[props.section].title"
      :description="headings[props.section].description"
    />
    <EmployeeSharing v-if="props.section === 'employee'" />
    <InvitationManagement
      v-else
      :key="props.section"
      :show-form="props.section === 'invite'"
      :show-list="props.section === 'invites' || props.section === 'all-invites'"
      :own-only="props.section !== 'all-invites'"
      standalone-form
      @created="emit('invited')"
    />
  </div>
</template>
<style scoped>
.sharing-view {
  width: 100%;
  max-width: 980px;
  margin-inline: auto;
  min-width: 0;
}
</style>
