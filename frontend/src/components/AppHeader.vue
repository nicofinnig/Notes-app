<script setup>
// Topbar shown on every authenticated page. The "Notes" on the left
// doubles as the home link; the New note button works from any page (it
// navigates to /notes with a fresh `new` query so NotesView opens the
// editor in create mode).

import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useThemeStore } from '../stores/theme'

const router = useRouter()
const auth = useAuthStore()
const theme = useThemeStore()

// Navigate to /notes and open a fresh editor.
function newNote() {
  router.push({ path: '/notes', query: { new: Date.now() } })
}

// Sign out and bounce to /login.
async function onLogout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <header class="hdr">
    <div class="hdr-inner">
      <RouterLink to="/notes" class="brand">Notes</RouterLink>
      <nav>
        <RouterLink v-if="auth.isAdmin" to="/users">Users</RouterLink>
      </nav>
      <button class="primary" @click="newNote">New note</button>
      <div class="spacer"></div>
      <span class="user">{{ auth.user.username }}</span>
      <div class="spacer"></div>
      <div class="theme">
        <!-- <span class="theme-prefix">Theme:</span> -->
        <span class="theme-side" :class="{ active: theme.theme === 'light' }">Light</span>
        <label class="toggle" title="Toggle theme">
          <input
            type="checkbox"
            role="switch"
            aria-label="Toggle dark mode"
            :checked="theme.theme === 'dark'"
            @change="theme.toggle"
          />
          <span class="track"><span class="thumb"></span></span>
        </label>
        <span class="theme-side" :class="{ active: theme.theme === 'dark' }">Dark</span>
      </div>
      <button @click="onLogout">Logout</button>
    </div>
  </header>
</template>

<style scoped>
.hdr {
  background: var(--surface);
  border-bottom: 1px solid var(--border);
}
.hdr-inner {
  max-width: 900px;
  margin: 0 auto;
  padding: 0.75rem 1.5rem;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
.brand {
  font-weight: 600;
  margin-right: 1rem;
  color: var(--text);
  text-decoration: none;
}
nav {
  display: flex;
  gap: 0.25rem;
}
nav a {
  color: var(--muted);
  text-decoration: none;
  padding: 0.3rem 0.6rem;
  border-radius: 4px;
}
nav a:hover {
  color: var(--text);
}
nav a.router-link-active {
  color: var(--text);
  background: var(--bg);
}
.spacer {
  flex: 1;
}
.user {
  display: inline-flex;
  align-items: center;
  color: var(--text);
  font-size: 0.9rem;
  font-weight: 600;
  line-height: 1;
  padding: 0.25rem 0.6rem;
  border-radius: 4px;
  background: var(--bg);
}

.theme {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  font-size: 0.85rem;
  line-height: 1;
}
.theme-prefix {
  color: var(--muted);
}
.theme-side {
  color: var(--muted);
  line-height: 1;
  transition: color 0.15s ease;
}
.theme-side.active {
  color: var(--text);
  font-weight: 600;
}
.toggle {
  display: inline-flex;
  cursor: pointer;
  align-items: center;
}
.toggle input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
  width: 0;
  height: 0;
}
.track {
  display: block;
  width: 36px;
  height: 20px;
  border-radius: 999px;
  background: var(--border);
  position: relative;
  transition: background 0.15s ease;
}
.thumb {
  position: absolute;
  top: 2px;
  left: 2px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: var(--surface);
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
  transition: transform 0.15s ease;
}
.toggle input:checked + .track {
  background: var(--primary);
}
.toggle input:checked + .track .thumb {
  transform: translateX(16px);
}
.toggle input:focus-visible + .track {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}
</style>
