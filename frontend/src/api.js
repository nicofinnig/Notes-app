// Single API module. Fetch wrapper at the top, endpoint functions grouped
// by resource below. credentials: 'include' is what makes the session cookie
// ride along on every request; without it the backend never sees us as
// logged in. In dev, requests go through Vite's proxy (see vite.config.js)
// so they look same-origin from the browser's point of view.

async function request(method, path, body) {
  const opts = {
    method,
    credentials: 'include',
    headers: {},
  }
  if (body !== undefined) {
    opts.headers['Content-Type'] = 'application/json'
    opts.body = JSON.stringify(body)
  }

  const res = await fetch(`/api${path}`, opts)
  // 204 = the backend told us "done, nothing to send back".
  if (res.status === 204) return null

  // Read as text first so an empty body doesn't blow up JSON.parse.
  const text = await res.text()
  const data = text ? JSON.parse(text) : null

  if (!res.ok) {
    // Surface the backend's error string when available so the UI can show
    // something meaningful ("Username already taken", "Forbidden", etc).
    const err = new Error(data?.error || `Request failed (${res.status})`)
    err.status = res.status
    throw err
  }
  return data
}

// Auth
export const login = (username, password) => request('POST', '/login', { username, password })
export const logout = () => request('POST', '/logout')
export const me = () => request('GET', '/me')

// Users (admin)
export const listUsers = () => request('GET', '/users')
export const createUser = (data) => request('POST', '/users', data)
export const updateUser = (id, data) => request('PUT', `/users/${id}`, data)
export const deleteUser = (id) => request('DELETE', `/users/${id}`)

// Notes
export const listNotes = () => request('GET', '/notes')
export const getNote = (id) => request('GET', `/notes/${id}`)
export const createNote = (title, content) => request('POST', '/notes', { title, content })
export const updateNote = (id, title, content) => request('PUT', `/notes/${id}`, { title, content })
export const deleteNote = (id) => request('DELETE', `/notes/${id}`)

// Note shares
export const listShares = (noteId) => request('GET', `/notes/${noteId}/shares`)
export const addShareByUsername = (noteId, username) => request('POST', `/notes/${noteId}/shares`, { username })
export const shareWithAll = (noteId) => request('POST', `/notes/${noteId}/shares/all`)
export const removeShare = (noteId, userId) => request('DELETE', `/notes/${noteId}/shares/${userId}`)
