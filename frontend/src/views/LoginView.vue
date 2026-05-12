<script setup>
// Login form. The router leaves a ?redirect= in the URL when it kicks
// someone out of a protected page, so after login we send them back
// there. No redirect = just /notes.

import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const username = ref('')
const password = ref('')
const error = ref('')
const submitting = ref(false)

// Submit the login form. Redirect to ?redirect target or /notes.
async function submit() {
  error.value = ''
  submitting.value = true
  try {
    await auth.login(username.value, password.value)
    router.push(route.query.redirect || '/notes')
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="login">
    <form class="card" @submit.prevent="submit">
      <h1>Sign in</h1>
      <div>
        <label for="username">Username</label>
        <input
          id="username"
          v-model="username"
          autocomplete="username"
          autofocus
        />
      </div>
      <div>
        <label for="password">Password</label>
        <input
          id="password"
          v-model="password"
          type="password"
          autocomplete="current-password"
        />
      </div>
      <p v-if="error" class="err">{{ error }}</p>
      <button class="primary" type="submit" :disabled="submitting">
        {{ submitting ? 'Signing in...' : 'Sign in' }}
      </button>
    </form>
  </div>
</template>

<style scoped>
.login {
  display: flex;
  justify-content: center;
  margin-top: 4rem;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 1.5rem;
  width: 320px;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  box-shadow: var(--shadow);
}
h1 {
  margin: 0;
  font-size: 1.25rem;
}
.err {
  color: var(--danger);
  margin: 0;
  font-size: 0.9rem;
}
</style>
