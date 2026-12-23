import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import { prepareWorkspace } from './workspace-session'
import '../css/app.css'
import '../css/staff-theme.css'
import '../css/entry-redesign.css'
import '../css/staff-shell.css'
import '../css/staff-components.css'
import '../css/staff-feedback.css'
import '../css/staff-casework.css'

const SignIn = () => import('./views/SignIn.vue')
const Workspace = () => import('./views/Workspace.vue')
const Invitation = () => import('./views/Invitation.vue')
const CustomerPortal = () => import('./views/CustomerPortal.vue')
const PublicFeedback = () => import('./views/PublicFeedback.vue')

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior(to, from, savedPosition) {
    return savedPosition ?? (to.path !== from.path ? { top: 0 } : undefined)
  },
  routes: [
    { path: '/login', component: SignIn },
    { path: '/sso/challenge', component: SignIn, props: { mode: 'sso' } },
    { path: '/forgot-password', component: SignIn, props: { mode: 'forgot' } },
    { path: '/reset-password/:token', component: SignIn, props: { mode: 'reset' } },
    { path: '/', component: Workspace },
    { path: '/settings', component: Workspace },
    { path: '/account', component: Workspace },
    { path: '/organisation', component: Workspace },
    { path: '/staff', component: Workspace },
    { path: '/accept-invitation', component: Invitation },
    { path: '/track', component: CustomerPortal },
    { path: '/feedback', component: PublicFeedback },
    { path: '/feedback/channel/:key', component: PublicFeedback },
    { path: '/feedback/widget/:key', component: PublicFeedback },
    { path: '/feedback-inbox', component: Workspace },
    { path: '/reports', component: Workspace },
    { path: '/dashboards', component: Workspace },
    { path: '/report-builder', component: Workspace },
    { path: '/integration-connections', component: Workspace },
    { path: '/operations', component: Workspace },
    { path: '/notification-templates', component: Workspace },
    { path: '/setup', component: Workspace },
    { path: '/management-assistant', component: Workspace },
    { path: '/scheduled-reports', component: Workspace },
    { path: '/improvement', component: Workspace },
    { path: '/recognition', component: Workspace },
    { path: '/casework', component: Workspace },
    { path: '/workflow-policies', component: Workspace },
    { path: '/workflow-notices', component: Workspace },
    { path: '/feedback-analysis', component: Workspace },
    { path: '/feedback-channels', component: Workspace },
  ],
})

// Start authentication while Vue Router is resolving the staff shell.
const staffRoutes = new Set(router.getRoutes().filter(route => route.components?.default === Workspace))
router.beforeEach((to, from) => {
  if (to.path !== from.path || !from.matched.length) {
    if (to.matched.some(record => staffRoutes.has(record))) {
      prepareWorkspace(to.meta)
      // Fetch only the component during sign-in checks. Scoped data waits for access.
      if (to.path === '/reports') void import('./views/Reports.vue').catch(() => undefined)
    }
  }
})

createApp(App).use(createPinia()).use(router).mount('#app')
