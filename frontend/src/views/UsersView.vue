<script setup>
// Admin user management. The router's admin guard runs before we get
// here, so we just trust auth.isAdmin === true. You can edit yourself,
// but the Delete button is hidden on your own row. Trickier cases like
// demoting the last admin get caught by the backend.

import { ref, onMounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import * as usersApi from '../api'

const auth = useAuthStore()
const users = ref([])
const editing = ref(null)
const draft = ref({ username: '', password: '', role: 'user' })
const error = ref('')

// Fetch all users.
async function load() {
  users.value = (await usersApi.listUsers()).users
}

// Open the form in create mode.
function startNew() {
  editing.value = { id: null }
  draft.value = { username: '', password: '', role: 'user' }
  error.value = ''
}

// Open the form populated with this user's current values.
function startEdit(u) {
  editing.value = u
  draft.value = { username: u.username, password: '', role: u.role }
  error.value = ''
}

// Close the form without saving.
function cancel() {
  editing.value = null
  error.value = ''
}

// POST or PUT depending on editing.id.
async function save() {
  error.value = ''
  try {
    if (editing.value.id === null) {
      await usersApi.createUser({
        username: draft.value.username,
        password: draft.value.password,
        role: draft.value.role,
      })
    } else {
      const payload = {
        username: draft.value.username,
        role: draft.value.role,
      }
      if (draft.value.password) payload.password = draft.value.password
      await usersApi.updateUser(editing.value.id, payload)
    }
    editing.value = null
    await load()
  } catch (e) {
    error.value = e.message
  }
}

// Delete one user (confirm first).
async function remove(u) {
  if (!confirm(`Delete user "${u.username}"?`)) return
  try {
    await usersApi.deleteUser(u.id)
    await load()
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <div class="users">
    <div class="head">
      <h1>Users</h1>
      <button class="primary" @click="startNew">New user</button>
    </div>

    <table>
      <thead>
        <tr>
          <th>Username</th>
          <th>Role</th>
          <th>Created</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="u in users" :key="u.id">
          <td>{{ u.username }}</td>
          <td>{{ u.role }}</td>
          <td>{{ new Date(u.created_at.replace(' ', 'T') + 'Z').toLocaleDateString() }}</td>
          <td class="row-actions">
            <button @click="startEdit(u)">Edit</button>
            <button
              v-if="u.id !== auth.user.id"
              class="danger"
              @click="remove(u)"
            >
              Delete
            </button>
          </td>
        </tr>
      </tbody>
    </table>

    <div v-if="editing" class="card">
      <h2>{{ editing.id === null ? 'New user' : `Edit ${editing.username}` }}</h2>
      <div>
        <label>Username</label>
        <input v-model="draft.username" autocomplete="off" />
      </div>
      <div>
        <label>
          Password
          <span v-if="editing.id !== null"> (leave blank to keep current)</span>
        </label>
        <input v-model="draft.password" type="password" autocomplete="new-password" />
      </div>
      <div>
        <label>Role</label>
        <select v-model="draft.role">
          <option value="user">user</option>
          <option value="admin">admin</option>
        </select>
      </div>
      <p v-if="error" class="err">{{ error }}</p>
      <div class="actions">
        <button class="primary" @click="save">Save</button>
        <button @click="cancel">Cancel</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.users {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}
.head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
h1 {
  margin: 0;
  font-size: 1.25rem;
}
table {
  width: 100%;
  border-collapse: collapse;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  overflow: hidden;
}
th,
td {
  text-align: left;
  padding: 0.6rem 0.8rem;
  border-bottom: 1px solid var(--border);
}
tr:last-child td {
  border-bottom: none;
}
th {
  background: var(--bg);
  color: var(--muted);
  font-weight: 500;
  font-size: 0.85rem;
}
td.row-actions {
  display: flex;
  gap: 0.5rem;
  justify-content: flex-end;
}
.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 1.25rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
  max-width: 420px;
}
h2 {
  margin: 0;
  font-size: 1rem;
}
.actions {
  display: flex;
  gap: 0.5rem;
}
.err {
  color: var(--danger);
  margin: 0;
  font-size: 0.9rem;
}
</style>
