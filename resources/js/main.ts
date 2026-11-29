import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import SignIn from './views/SignIn.vue'
import Workspace from './views/Workspace.vue'
import '../css/app.css'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', component: SignIn },
    { path: '/forgot-password', component: SignIn, props: { mode: 'forgot' } },
    { path: '/reset-password/:token', component: SignIn, props: { mode: 'reset' } },
    { path: '/', component: Workspace },
    { path: '/settings', component: Workspace },
    { path: '/account', component: Workspace },
  ],
})

createApp(App).use(createPinia()).use(router).mount('#app')
