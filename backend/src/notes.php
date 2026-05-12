<?php
declare(strict_types=1);

/**
 * Notes + share routes. Sharing lives here (not in a separate file) because
 * a "share" is kinda a property of a note. Every share endpoint
 * starts by asserting ownership of the parent note.
 *
 * Authorization rules:
 *   - read:   owner OR a user the note has been shared with
 *   - write:  owner only (edit / delete / manage shares)
 *
 * Never trust a user_id from the request body. Always read it from the
 * session via requireUser() / requireOwnedNote().
 */

// -----------------------------------------------------------------------------
// Notes CRUD
// -----------------------------------------------------------------------------

// GET /api/notes. Owned notes + notes shared with me.
function listNotes(): void
{
    $userId = requireUser();

    // Two queries instead of one UNION because the "shared" list also needs
    // the owner's username (for the "from <user>" label in the UI), and
    // shoehorning that into a UNION makes the query harder to read for
    // negligible gain.
    $owned = db()->prepare(
        'SELECT id, user_id, title, content, created_at, updated_at
         FROM notes WHERE user_id = :uid ORDER BY updated_at DESC'
    );
    $owned->execute([':uid' => $userId]);

    $shared = db()->prepare(
        'SELECT n.id, n.user_id, n.title, n.content, n.created_at, n.updated_at,
                u.username AS owner_username
         FROM notes n
         JOIN note_shares s ON s.note_id = n.id
         JOIN users u ON u.id = n.user_id
         WHERE s.shared_with_user_id = :uid
         ORDER BY n.updated_at DESC'
    );
    $shared->execute([':uid' => $userId]);

    jsonOut([
        'owned'  => $owned->fetchAll(),
        'shared' => $shared->fetchAll(),
    ]);
}

// GET /api/notes/:id. Owner or shared user can read.
function getNote(int $id): void
{
    $userId = requireUser();
    $note   = findNoteOr404($id);

    // Either the owner or a shared-with user can read. can_edit lets the
    // frontend disable the editor without making a separate permissions call.
    $isOwner = (int) $note['user_id'] === $userId;
    if (!$isOwner && !isSharedWith($id, $userId)) {
        jsonErr('Forbidden', 403);
    }

    jsonOut(['note' => $note, 'can_edit' => $isOwner]);
}

// POST /api/notes. Create a note owned by the session user.
function createNote(): void
{
    $userId  = requireUser();
    $body    = jsonIn();
    $title   = trim((string) ($body['title'] ?? ''));
    $content = (string) ($body['content'] ?? '');

    if ($title === '') {
        jsonErr('Title is required', 400);
    }

    // Insert note owned by the session user.
    $stmt = db()->prepare('INSERT INTO notes (user_id, title, content) VALUES (:uid, :t, :c)');
    $stmt->execute([':uid' => $userId, ':t' => $title, ':c' => $content]);
    $id = (int) db()->lastInsertId();

    jsonOut(['note' => findNoteOr404($id)], 201);
}

// PUT /api/notes/:id. Owner only.
function updateNote(int $id): void
{
    $userId = requireUser();
    $note   = findNoteOr404($id);
    if ((int) $note['user_id'] !== $userId) {
        jsonErr('Only the owner can edit this note', 403);
    }

    $body    = jsonIn();
    $title   = trim((string) ($body['title'] ?? $note['title']));
    $content = (string) ($body['content'] ?? $note['content']);

    if ($title === '') {
        jsonErr('Title is required', 400);
    }

    // Write the new title + content and bump updated_at.
    $stmt = db()->prepare(
        "UPDATE notes SET title = :t, content = :c, updated_at = datetime('now') WHERE id = :id"
    );
    $stmt->execute([':id' => $id, ':t' => $title, ':c' => $content]);

    jsonOut(['note' => findNoteOr404($id)]);
}

// DELETE /api/notes/:id. Owner only.
function deleteNote(int $id): void
{
    $userId = requireUser();
    $note   = findNoteOr404($id);
    if ((int) $note['user_id'] !== $userId) {
        jsonErr('Only the owner can delete this note', 403);
    }

    // CASCADE drops the note_shares rows.
    $stmt = db()->prepare('DELETE FROM notes WHERE id = :id');
    $stmt->execute([':id' => $id]);
    noContent();
}

// -----------------------------------------------------------------------------
// Shares. Every endpoint requires note ownership (requireOwnedNote).
// -----------------------------------------------------------------------------

// GET /api/notes/:id/shares. List shares (owner only).
function listShares(int $noteId): void
{
    requireOwnedNote($noteId);

    // Users this note is shared with.
    $stmt = db()->prepare(
        'SELECT u.id, u.username
         FROM note_shares s
         JOIN users u ON u.id = s.shared_with_user_id
         WHERE s.note_id = :nid
         ORDER BY u.username ASC'
    );
    $stmt->execute([':nid' => $noteId]);
    jsonOut(['shares' => $stmt->fetchAll()]);
}

/**
 * Add a single share. Accepts either { username } or { user_id }.
 *
 * Username is the one the UI uses. Non-admins can't list users (admin-only
 * endpoint), so they need a way to share without knowing user IDs. Looking
 * up by username server-side avoids exposing the user list.
 */
function addShare(int $noteId): void
{
    $userId   = requireOwnedNote($noteId);
    $body     = jsonIn();
    $username = isset($body['username']) ? trim((string) $body['username']) : '';
    $targetId = isset($body['user_id']) ? (int) $body['user_id'] : 0;

    if ($username !== '') {
        // Resolve user by username.
        $stmt = db()->prepare('SELECT id, username FROM users WHERE username = :u');
        $stmt->execute([':u' => $username]);
        $target = $stmt->fetch();
    } elseif ($targetId > 0) {
        // Resolve user by id.
        $stmt = db()->prepare('SELECT id, username FROM users WHERE id = :id');
        $stmt->execute([':id' => $targetId]);
        $target = $stmt->fetch();
    } else {
        jsonErr('username or user_id is required', 400);
    }

    if (!$target) {
        jsonErr('User not found', 404);
    }
    $targetId = (int) $target['id'];

    if ($targetId === $userId) {
        jsonErr('Cannot share a note with yourself', 400);
    }

    // INSERT OR IGNORE: UNIQUE index drops duplicate shares silently.
    // rowCount > 0 = newly inserted (201). 0 = already shared (200).
    $stmt = db()->prepare(
        'INSERT OR IGNORE INTO note_shares (note_id, shared_with_user_id) VALUES (:nid, :uid)'
    );
    $stmt->execute([':nid' => $noteId, ':uid' => $targetId]);
    $created = $stmt->rowCount() > 0;

    jsonOut(
        ['share' => ['user_id' => $targetId, 'username' => $target['username']]],
        $created ? 201 : 200
    );
}


// Share a note with every other user. 

function shareWithAll(int $noteId): void
{
    $userId = requireOwnedNote($noteId);
    $stmt = db()->prepare(
        'INSERT OR IGNORE INTO note_shares (note_id, shared_with_user_id)
         SELECT :nid, id FROM users WHERE id != :owner'
    );
    $stmt->execute([':nid' => $noteId, ':owner' => $userId]);
    noContent();
}

// DELETE /api/notes/:id/shares/:user_id. Remove a share (owner only).
function removeShare(int $noteId, int $targetId): void
{
    requireOwnedNote($noteId);
    // Remove one share row.
    $stmt = db()->prepare(
        'DELETE FROM note_shares WHERE note_id = :nid AND shared_with_user_id = :uid'
    );
    $stmt->execute([':nid' => $noteId, ':uid' => $targetId]);
    noContent();
}

// -----------------------------------------------------------------------------
// Internal helpers
// -----------------------------------------------------------------------------

// Fetch a note by id, or 404.
function findNoteOr404(int $id): array
{
    // Fetch the note by id.
    $stmt = db()->prepare(
        'SELECT id, user_id, title, content, created_at, updated_at FROM notes WHERE id = :id'
    );
    $stmt->execute([':id' => $id]);
    $note = $stmt->fetch();
    if (!$note) {
        jsonErr('Note not found', 404);
    }
    return $note;
}

// Is this note shared with this user?
function isSharedWith(int $noteId, int $userId): bool
{
    // Does a share row exist for this note + user?
    $stmt = db()->prepare(
        'SELECT 1 FROM note_shares WHERE note_id = :nid AND shared_with_user_id = :uid'
    );
    $stmt->execute([':nid' => $noteId, ':uid' => $userId]);
    return (bool) $stmt->fetchColumn();
}

// Require the session user to own the note; return their id (or 403).
function requireOwnedNote(int $noteId): int
{
    $userId = requireUser();
    $note   = findNoteOr404($noteId);
    if ((int) $note['user_id'] !== $userId) {
        jsonErr('Only the owner can manage shares', 403);
    }
    return $userId;
}
