<script setup>
// The main notes view. Two-pane layout: notes list on the left
// (your own first, then shared-with-you), editor on the right.
// Click a note to open it. Shared notes are read-only since
// only the owner can edit them.
//
// The topbar's "New note" button sends you here with ?new=<timestamp>.
// The watcher below explains why a timestamp instead of plain ?new=1.

import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import * as notesApi from '../api'
import ShareDialog from '../components/ShareDialog.vue'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const owned = ref([])
const shared = ref([])
const selectedId = ref(null)
const isNew = ref(false)
const draft = ref({ title: '', content: '' })
const error = ref('')
const sharingNoteId = ref(null)

// Fetch owned and shared notes lists.
async function load() {
  const data = await notesApi.listNotes()
  owned.value = data.owned
  shared.value = data.shared
}

// Look up the currently selected note in either list. Returns null when
// we're in "new note" mode or nothing is selected.
const selectedNote = computed(() => {
  if (isNew.value || selectedId.value === null) return null
  return (
    owned.value.find((n) => n.id === selectedId.value) ||
    shared.value.find((n) => n.id === selectedId.value) ||
    null
  )
})

const canEdit = computed(() => {
  if (isNew.value) return true
  if (!selectedNote.value) return false
  return selectedNote.value.user_id === auth.user.id
})

// Open the editor in create mode.
function startNew() {
  isNew.value = true
  selectedId.value = null
  draft.value = { title: '', content: '' }
  error.value = ''
}

// Switch the editor to an existing note.
function select(note) {
  isNew.value = false
  selectedId.value = note.id
  draft.value = { title: note.title, content: note.content }
  error.value = ''
}

// Create or update depending on isNew.
async function save() {
  error.value = ''
  try {
    if (isNew.value) {
      const { note } = await notesApi.createNote(
        draft.value.title,
        draft.value.content,
      )
      await load()
      isNew.value = false
      selectedId.value = note.id
    } else if (canEdit.value) {
      const { note } = await notesApi.updateNote(
        selectedId.value,
        draft.value.title,
        draft.value.content,
      )
      await load()
      draft.value = { title: note.title, content: note.content }
    }
  } catch (e) {
    error.value = e.message
  }
}

// Delete the selected note (confirm first).
async function remove() {
  if (!selectedNote.value) return
  if (!confirm(`Delete "${selectedNote.value.title}"?`)) return
  try {
    await notesApi.deleteNote(selectedNote.value.id)
    selectedId.value = null
    await load()
  } catch (e) {
    error.value = e.message
  }
}

// SQLite hands back dates like "2024-05-12 14:30:00" in UTC. JS can
// almost parse that, but the space and missing timezone aren't standard
// ISO format, so we patch it up before passing to Date.
function formatDate(s) {
  const d = new Date(s.replace(' ', 'T') + 'Z')
  return isNaN(d) ? s : d.toLocaleString()
}

// The topbar's "New note" button pushes /notes?new=<Date.now()>.
// Why a timestamp? If you're already on /notes and click the button
// again, ?new=1 wouldn't be a change and this watcher wouldn't fire.
// A fresh timestamp every time forces it to. We strip the query
// after it triggers so the URL stays clean.
watch(
  () => route.query.new,
  (v) => {
    if (v) {
      startNew()
      router.replace({ path: '/notes' })
    }
  },
  { immediate: true },
)

onMounted(load)
</script>

<template>
  <div class="notes">
    <section class="lists">
      <h2>Your notes</h2>

      <ul class="list">
        <li v-if="owned.length === 0" class="empty">No notes yet.</li>
        <li
          v-for="n in owned"
          :key="n.id"
          :class="{ active: !isNew && selectedId === n.id }"
          @click="select(n)"
        >
          <div class="title">{{ n.title }}</div>
          <div class="meta">{{ formatDate(n.updated_at) }}</div>
        </li>
      </ul>

      <h2>Shared with you</h2>
      <ul class="list">
        <li v-if="shared.length === 0" class="empty">Nothing shared with you.</li>
        <li
          v-for="n in shared"
          :key="n.id"
          :class="{ active: !isNew && selectedId === n.id }"
          @click="select(n)"
        >
          <div class="title">{{ n.title }}</div>
          <div class="meta">from {{ n.owner_username }}</div>
        </li>
      </ul>
    </section>

    <section v-if="isNew || selectedNote" class="editor">
      <div>
        <label for="title">Title</label>
        <input id="title" v-model="draft.title" :disabled="!canEdit" />
      </div>
      <div>
        <label for="content">Content</label>
        <textarea
          id="content"
          v-model="draft.content"
          rows="12"
          :disabled="!canEdit"
        ></textarea>
      </div>
      <p v-if="error" class="err">{{ error }}</p>
      <p v-if="!canEdit && !isNew" class="muted">
        Read-only - you can view this note but not edit it.
      </p>
      <div class="actions">
        <button v-if="canEdit" class="primary" @click="save">Save</button>
        <button v-if="!isNew && canEdit" class="danger" @click="remove">
          Delete
        </button>
        <button
          v-if="!isNew && canEdit"
          @click="sharingNoteId = selectedNote.id"
        >
          Share
        </button>
      </div>
    </section>
    <section v-else class="placeholder">
      Select a note or create a new one.
    </section>

    <ShareDialog
      v-if="sharingNoteId"
      :note-id="sharingNoteId"
      @close="sharingNoteId = null"
    />
  </div>
</template>

<style scoped>
.notes {
  display: grid;
  grid-template-columns: 320px 1fr;
  gap: 1.5rem;
  align-items: start;
}
@media (max-width: 720px) {
  .notes {
    grid-template-columns: 1fr;
  }
}

h2 {
  font-size: 0.95rem;
  margin: 1.25rem 0 0.5rem;
  color: var(--muted);
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.lists h2:first-child {
  margin-top: 0;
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
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 6px;
  padding: 0.6rem 0.8rem;
  cursor: pointer;
}
.list li:hover {
  background: var(--bg);
}
.list li.active {
  border-color: var(--primary);
  background: var(--bg);
}
.list li.empty {
  color: var(--muted);
  cursor: default;
  background: transparent;
  border-style: dashed;
}
.list li.empty:hover {
  background: transparent;
}
.title {
  font-weight: 500;
}
.meta {
  font-size: 0.8rem;
  color: var(--muted);
  margin-top: 0.1rem;
}

.editor {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 1.25rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}
.placeholder {
  color: var(--muted);
  padding: 2rem;
  text-align: center;
  border: 1px dashed var(--border);
  border-radius: 8px;
}
.actions {
  display: flex;
  gap: 0.5rem;
}
.err {
  color: var(--danger);
  margin: 0;
}
.muted {
  color: var(--muted);
  margin: 0;
  font-size: 0.9rem;
}
</style>
