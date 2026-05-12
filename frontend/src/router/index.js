// Router with auth + admin guards. Two protected routes (notes, users)
// and one public one (login). The beforeEach asks the backend who we
// are on first navigation, so a page refresh doesn't kick you to /login
// when your session is actually still valid.

import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const routes = [
  { path: '/', redirect: '/notes' },
  {
    path: '/login',
    component: () => import('../views/LoginView.vue'),
    meta: { public: true },
  },
  {
    path: '/notes',
    component: () => import('../views/NotesView.vue'),
  },
  {
    path: '/users',
    component: () => import('../views/UsersView.vue'),
    meta: { admin: true },
  },
  { path: '/:pathMatch(.*)*', redirect: '/notes' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // First navigation after a page load: ask the backend who we are. After
  // that, auth.ready is true and we trust the in-memory state.
  if (!auth.ready) {
    await auth.fetchMe()
  }

  // Not signed in and going somewhere protected -> bounce to login, but keep
  // the original target so we can come back to it after a successful login.
  if (!to.meta.public && !auth.user) {
    return { path: '/login', query: { redirect: to.fullPath } }
  }

  // Non-admins can never reach /users, even by typing the URL directly.
  if (to.meta.admin && !auth.isAdmin) {
    return { path: '/notes' }
  }

  // Already signed in and they hit /login (e.g. via the back button), skip.
  if (to.path === '/login' && auth.user) {
    return { path: '/notes' }
  }
})

export default router
