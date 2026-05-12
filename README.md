# Notes app

Sign in, write notes, share them with other users. Admin can manage users.
PHP + SQLite backend, Vue 3 + Vite frontend.

## Requirements

- PHP 8.1+ with `pdo_sqlite`
- Node 18+ and npm

## Setup

```bash
# Backend — initialise the database
cd backend
php migrations/migrate.php
php migrations/seed.php
cd ..

# Frontend — install dependencies
cd frontend
npm install
```

## Run

Two terminals:

```bash
# Terminal 1 — backend
cd backend && php -S localhost:8000 -t public
```

```bash
# Terminal 2 — frontend
cd frontend && npm run dev
```

Open <http://localhost:5173>.

## Default credentials

| Username | Password   | Role  |
| -------- | ---------- | ----- |
| admin    | admin      | admin |
| alice    | alice123   | user  |
| bob      | bob123     | user  |

The seed also creates a couple of notes and shares one of Alice's notes with Bob,
so sharing is visible right after login.

## Reset the database

```bash
rm backend/db/notes.sqlite
cd backend && php migrations/migrate.php && php migrations/seed.php
```

## Architecture

**Backend** is one PHP front controller (`public/index.php`) that does
bootstrap + regex-based routing. Each route maps to a plain function in
`src/{auth,users,notes}.php`. No ORM, no controller hierarchy. Sessions
use the standard PHP session machinery. Owner / admin checks happen
per route on the server.

**Frontend** is a Vue 3 SPA with three views (login, notes, users) and
two Pinia stores (auth, theme). API calls live in `src/api.js`. Vite
proxies `/api` to the PHP server in dev, so the frontend looks
same-origin to the browser.

## Layout

```
backend/
  public/index.php           bootstrap + routing
  src/{auth,users,notes}.php route handlers
  migrations/                001_init.sql, migrate.php, seed.php
  config/.env(.example)      CORS_ORIGIN, SESSION_NAME, DB_PATH, APP_ENV
  db/notes.sqlite            created on first migrate

frontend/
  src/
    main.js, App.vue, style.css
    router/index.js          routes + auth/admin guards
    stores/{auth,theme}.js   Pinia
    api.js                   fetch wrapper + endpoint functions
    components/{AppHeader,ShareDialog}.vue
    views/{LoginView,NotesView,UsersView}.vue
  vite.config.js             dev proxy /api -> :8000
```
