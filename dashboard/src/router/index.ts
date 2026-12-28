import { dashboardBase } from '@/utils/dashboardBase'
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useSaveStore } from '@/stores/save'
import { useMediaAccess } from '@/composables/useMediaAccess'
import { usePageDraftStore } from '@/stores/pageDraft'
import { usePageStore } from '@/stores/page'
import LoginView from '@/views/LoginView.vue'
import DashboardView from '@/views/DashboardView.vue'
import SetupView from '@/views/SetupView.vue'

const router = createRouter({
  history: createWebHistory(dashboardBase),
  routes: [
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/views/ForgotPasswordView.vue'),
      meta: { requiresAuth: false },
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordView.vue'),
      meta: { requiresAuth: false },
    },
    {
      path: '/settings/global',
      name: 'settings-global',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/invitation',
      name: 'invitation',
      component: () => import('@/views/InvitationView.vue'),
      meta: { requiresAuth: false },
    },
    {
      path: '/setup',
      name: 'setup',
      component: SetupView,
      meta: { requiresAuth: false },
    },
    {
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { requiresAuth: false },
    },
    {
      path: '/settings',
      name: 'settings-root',
      redirect: () => {
        const auth = useAuthStore()

        return auth.user?.navigation.pages || auth.user?.role === 'superadmin'
          ? '/settings/user'
          : auth.user?.navigation.infrastructure
            ? '/settings/legal/infrastructure'
            : '/settings/legal/imprint'
      },
    },
    {
      path: '/settings/about-and-licenses',
      name: 'settings-about-and-licenses',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/media',
      name: 'settings-media',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/user',
      name: 'settings-user',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/api-tokens',
      name: 'settings-api-tokens',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/employee',
      name: 'settings-employee',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/invite',
      name: 'settings-invite',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/invites',
      name: 'settings-invites',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/page-assignment',
      name: 'settings-page-assignment',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/account-management',
      name: 'settings-account-management',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/all-invites',
      name: 'settings-all-invites',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/security-audit',
      name: 'settings-security-audit',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/legal',
      name: 'settings-legal',
      redirect: () => ({
        name: useAuthStore().user?.navigation.legal
          ? 'settings-legal-imprint'
          : 'settings-legal-infrastructure',
      }),
    },
    {
      path: '/settings/legal/infrastructure',
      name: 'settings-legal-infrastructure',
      component: DashboardView,
      meta: { requiresAuth: true, legalSection: 'legal-infrastructure' },
    },
    {
      path: '/settings/legal/imprint',
      name: 'settings-legal-imprint',
      component: DashboardView,
      meta: { requiresAuth: true, legalSection: 'legal-imprint' },
    },
    {
      path: '/settings/legal/privacy',
      name: 'settings-legal-privacy',
      component: DashboardView,
      meta: { requiresAuth: true, legalSection: 'legal-privacy' },
    },
    {
      path: '/settings/legal/terms',
      name: 'settings-legal-terms',
      component: DashboardView,
      meta: { requiresAuth: true, legalSection: 'legal-terms' },
    },
    {
      path: '/settings/legal/cancellation',
      name: 'settings-legal-cancellation',
      component: DashboardView,
      meta: { requiresAuth: true, legalSection: 'legal-cancellation' },
    },
    {
      path: `${dashboardBase === '/' ? '/pages' : ''}/:slug/:section(profile|links|design|support|analytics|legal)`,
      name: 'dashboard',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/',
      name: 'dashboard-root',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
})

router.beforeEach(async (to, from) => {
  const saveStore = useSaveStore()
  if (usePageDraftStore().uploadCount > 0) return false

  if (saveStore.isDirty) {
    const staysOnSamePage =
      from.name === 'dashboard' && to.name === 'dashboard' && from.params.slug === to.params.slug

    if (!staysOnSamePage) {
      saveStore.pendingRoute = to
      saveStore.showUnsavedDialog = true
      return false
    }
  }

  const auth = useAuthStore()

  await auth.checkSetup()

  // First run — force setup regardless of destination
  if (auth.needsSetup && to.name !== 'setup') {
    return { name: 'setup' }
  }

  // Setup done — setup route is no longer accessible
  if (!auth.needsSetup && to.name === 'setup') {
    return auth.authenticated ? { name: 'dashboard-root' } : { name: 'login' }
  }

  if (to.meta.requiresAuth && !auth.authenticated) {
    return { name: 'login' }
  }

  if (to.name === 'login' && auth.authenticated) {
    return { name: 'dashboard-root' }
  }

  if (!auth.authenticated || !auth.user) return

  if (
    ['settings-employee', 'settings-invite', 'settings-invites'].includes(String(to.name)) &&
    !auth.user.navigation.sharing
  ) {
    return { name: 'settings-user' }
  }

  if (to.name === 'settings-account-management' && !auth.user.navigation.account_management) {
    return { name: auth.user.navigation.legal ? 'settings-legal-imprint' : 'settings-user' }
  }

  if (
    [
      'settings-security-audit',
      'settings-all-invites',
      'settings-global',
      'settings-page-assignment',
    ].includes(String(to.name)) &&
    auth.user.role !== 'superadmin'
  ) {
    return { name: auth.user.navigation.legal ? 'settings-legal-imprint' : 'settings-user' }
  }

  if (to.name === 'settings-media') {
    if (auth.user.role === 'employee') await usePageStore().fetchAll()
    if (!useMediaAccess().canReadMedia.value) return { name: 'settings-user' }
  }

  const isLegalSettings = typeof to.name === 'string' && to.name.startsWith('settings-legal')
  if (
    to.name === 'settings-legal-infrastructure' &&
    !auth.user.global_infrastructure_capabilities.edit
  )
    return { name: 'settings-user' }
  if (
    isLegalSettings &&
    to.name !== 'settings-legal-infrastructure' &&
    !auth.user.navigation.legal
  ) {
    return { name: 'settings-user' }
  }

  const isPageRoute = to.name === 'dashboard' || to.name === 'dashboard-root'
  if (isPageRoute && !auth.user.navigation.pages) {
    return {
      name: auth.user.navigation.legal
        ? 'settings-legal-imprint'
        : auth.user.navigation.infrastructure
          ? 'settings-legal-infrastructure'
          : 'settings-user',
    }
  }
})

export default router
