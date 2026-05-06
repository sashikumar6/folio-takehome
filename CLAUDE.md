# Folio – Agent Context

This file gives AI coding assistants the context needed to work on this repo effectively.
Read this before making any changes.

## What this app does

Folio is a staff-facing document-sharing tool. Staff create documents, generate 
per-recipient share links, and optionally schedule when recipients can access them. 
Built on PHP 8.3 + SQLite, no frameworks, no Composer.

## How to run

```bash
docker compose up                                    # seeds DB and starts server at localhost:8000
docker compose exec app php tests/test.php          # run tests
docker compose down && docker compose up            # reset DB and restart
```

## Key files

| File | Purpose |
|---|---|
| `schema.sql` | Base schema — do NOT edit |
| `migrations/` | Schema changes — add numbered .sql files here |
| `seed.php` | Wipes DB, applies schema + migrations, inserts seed data |
| `lib/bootstrap.php` | DB connection, helpers: db(), audit_log(), generate_slug() |
| `lib/layout.php` | HTML shell: render_header() / render_footer() |
| `public/admin.php` | Staff: create docs, search, view list |
| `public/share.php` | Staff: generate share link, set publish schedule |
| `public/view.php` | Recipient: view doc via token |
| `tests/test.php` | Test suite |

## Conventions

- Never edit `schema.sql` — all schema changes go in `migrations/`
- New migrations are applied in `seed.php` via `$pdo->exec(file_get_contents(...))`
- Always log actions to `audit_log` via `audit_log($action, $entity_type, $entity_id, $details)`
- Use `h()` for all HTML output to prevent XSS
- Use prepared statements — no string interpolation in SQL
- Current user is always staff id=1 (auth is stubbed)

## Design decisions

- `FOLIO-XXXXXX` slugs are staff-side identifiers only — never exposed in recipient URLs
- Tokens remain the access control mechanism for recipients
- `publish_at` lives on the document — one publish time applies to all recipients
- Search uses LIKE %term% — simple, sufficient for an internal tool

## What NOT to do

- Do not add auth — it is intentionally stubbed
- Do not install Composer packages — keep it dependency-free
- Do not edit `schema.sql` directly
- Do not expose slugs in recipient-facing URLs
- Do not create public routes that bypass the token mechanism

## When to restart Docker

- PHP/CSS file changes → just refresh browser
- `schema.sql` or migration changes → `docker compose down && docker compose up`
- `seed.php` changes → `docker compose down && docker compose up`

## Adding a new feature checklist

1. Create a migration file in `migrations/` if schema changes are needed
2. Add the migration to `seed.php`
3. Update relevant PHP files
4. Add at least one test in `tests/test.php`
5. Log all actions to `audit_log`
6. Run tests before committing: `docker compose exec app php tests/test.php`

## AI workflow notes

- Used Claude (claude.ai) for scaffolding, reasoning through tradeoffs, and code generation
- Key decisions were made collaboratively — slug format, publish_at placement, search approach
- Pushed back on AI suggestions where they added unnecessary complexity (e.g. full migration 
  runner, fuzzy search, per-share scheduling)
- All code was reviewed and tested before committing
- Chat transcript available on request