<script setup>
// Modal for managing a single note's shares. Two ways to add:
//   - Type a username. Non-admins can't list users, so the backend
//     accepts a username here instead of just a user_id.
//   - "Share with all users" button, which hits /shares/all.

import { ref, onMounted } from 'vue'
import * as notesApi from '../api'

const props = defineProps({
  noteId: { type: Number, required: true },
})
const emit = defineEmits(['close'])

const shares = ref([])
const username = ref('')
const error = ref('')
const submitting = ref(false)

// Load the current shares for this note.
async function load() {
  shares.value = (await notesApi.listShares(props.noteId)).shares
}

// Add a share by typed username.
async function add() {
  error.value = ''
  const name = username.value.trim()
  if (!name) return
  submitting.value = true
  try {
    await notesApi.addShareByUsername(props.noteId, name)
    username.value = ''
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}

// Share with every other user (confirm first).
async function addAll() {
  if (!confirm('Share this note with every other user?')) return
  error.value = ''
  submitting.value = true
  try {
    await notesApi.shareWithAll(props.noteId)
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    submitting.value = false
  }
}

// Remove one share.
async function remove(userId) {
  error.value = ''
  try {
    await notesApi.removeShare(props.noteId, userId)
    await load()
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div class="overlay" @click.self="emit('close')">
    <div class="dialog">
      <div class="head">
        <h2>Share note</h2>
        <button @click="emit('close')">Close</button>
      </div>

      <form class="row" @submit.prevent="add">
        <input
          v-model="username"
          placeholder="Username to share with"
          autofocus
          :disabled="submitting"
        />
        <button class="primary" type="submit" :disabled="submitting || !username.trim()">
          Add
        </button>
      </form>
      <button class="all-btn" :disabled="submitting" @click="addAll">
        Share with all users
      </button>
      <p v-if="error" class="err">{{ error }}</p>

      <h3>Shared with</h3>
      <ul v-if="shares.length" class="list">
        <li v-for="s in shares" :key="s.id">
          <span>{{ s.username }}</span>
          <button class="danger" @click="remove(s.id)">Remove</button>
        </li>
      </ul>
      <p v-else class="muted">Not shared with anyone yet.</p>
    </div>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
  padding: 1rem;
}
.dialog {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 1.25rem;
  width: 420px;
  max-width: 100%;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  box-shadow: var(--shadow);
}
.head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
h2 { margin: 0; font-size: 1.1rem; }
h3 { margin: 0; font-size: 0.95rem; color: var(--muted); }
.row {
  display: flex;
  gap: 0.5rem;
}
.row input { flex: 1; }
.all-btn {
  width: 100%;
}
.list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.5rem 0.7rem;
  border: 1px solid var(--border);
  border-radius: 6px;
}
.err { color: var(--danger); margin: 0; font-size: 0.9rem; }
.muted { color: var(--muted); margin: 0; font-size: 0.9rem; }
</style>
