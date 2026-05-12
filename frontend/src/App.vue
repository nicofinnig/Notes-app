<script setup>
import { useAuthStore } from './stores/auth'
import AppHeader from './components/AppHeader.vue'

const auth = useAuthStore()
</script>

<template>
  <div v-if="!auth.ready" class="loading">Loading...</div>
  <template v-else>
    <AppHeader v-if="auth.user" />
    <main class="container">
      <RouterView />
    </main>
  </template>
</template>

<style scoped>
.container {
  max-width: 900px;
  margin: 0 auto;
  padding: 1.5rem;
}
.loading {
  padding: 2rem;
  text-align: center;
  color: var(--muted);
}
</style>
