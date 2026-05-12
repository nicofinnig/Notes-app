// Auth store. Holds the currently signed-in user (or null) and exposes
// login/logout/fetchMe. The `ready` flag lets the router differentiate
// "we haven't asked the backend yet" from "we asked and there's no user".

import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import * as authApi from '../api'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const ready = ref(false)
  const isAdmin = computed(() => user.value?.role === 'admin')

  // Called once on the first router navigation. Swallows the 401 that comes
  // back when there's no session. That's the expected case for a fresh tab.
  async function fetchMe() {
    try {
      const { user: u } = await authApi.me()
      user.value = u
    } catch {
      user.value = null
    } finally {
      ready.value = true
    }
  }

  async function login(username, password) {
    const { user: u } = await authApi.login(username, password)
    user.value = u
  }

  async function logout() {
    await authApi.logout()
    user.value = null
  }

  return { user, ready, isAdmin, fetchMe, login, logout }
})
