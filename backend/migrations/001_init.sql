-- Initial schema. IF NOT EXISTS on every CREATE means running this file
-- a second time does nothing instead of failing.

-- Users. role is constrained to admin/user via CHECK.
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('admin', 'user')),
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Notes. CASCADE drops a user's notes when the user is deleted.
CREATE TABLE IF NOT EXISTS notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    content TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_notes_user_id ON notes(user_id);

-- Note shares. UNIQUE prevents duplicate share rows for the same (note, user).
-- CASCADE drops shares when either the note or the target user is deleted.
CREATE TABLE IF NOT EXISTS note_shares (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    note_id INTEGER NOT NULL REFERENCES notes(id) ON DELETE CASCADE,
    shared_with_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE(note_id, shared_with_user_id)
);

CREATE INDEX IF NOT EXISTS idx_note_shares_user ON note_shares(shared_with_user_id);
