# Database Schema

[← Back to README](../../README.md)

Schema owner: `src/Database/CustomTables.php` (all tables created via `dbDelta`). Legacy tables are created directly in the activation hook in `certificate-generator.php`.

## Modern schema (v7+), prefix `wp_cg_`

| Table | Purpose |
|---|---|
| `wp_cg_students` | Student records — linked to `wp_posts` via `wp_post_id`, `extra_fields` JSON column, status enum |
| `wp_cg_teachers` | Teacher records — same shape as students |
| `wp_cg_schools` | School records — same shape as students |
| `wp_cg_certificate_templates` | Template config: orientation, font, QR position/size, serial display position, expiration rules, `field_config` JSON, status (`draft` / `scheduled` / `published` / `archived`; Free 8.0.0+ offers `scheduled` only with the Pro add-on, and keeps a stored `scheduled` status on save) |
| `wp_cg_certificates` | Issued certificates: recipient info, serial number, `verification_code` (CHAR(12), unique — migration 011), `pdf_path` / `pdf_url`, `certificate_data` JSON, status, revoke columns. Since migration 012 also `revision` (bumped by each reissue) and `layout_snapshot` (the template row as it was at issue), so re-downloads render with the issued layout and later template edits don't change issued certificates |
| `wp_cg_certificate_events` | Per-certificate history (7.7.0): `certificate_serial`, `event_type` (`issued`, `name_corrected`, `revoked`, `reinstated`, `reissued`, `verified`), `actor_id`, `meta_json` (e.g. the reason), `created_at`. No IP addresses are stored. Written by `certificate_generator_record_event()` (`includes/Services/certificate-events.php`); `verified` rows are pruned on the email-log retention schedule |
| `wp_cg_email_logs` | Per-send delivery records (status, timestamp, error message) — feeds the Email Logs admin page and Analytics |
| `wp_cg_email_queue` | Background email queue — feeds the bulk-send processor |
| `wp_cg_student_certificates` | Join table: students ↔ certificates |
| `wp_cg_teacher_certificates` | Join table: teachers ↔ certificates |
| `wp_cg_settings` | Structured settings storage (newer alternative to scattered `wp_options` rows) |
| `wp_cg_migrations` | Tracks which versioned migrations have run (see below) |
| `wp_cg_lms_course_map` | v8: course → certificate-template mapping for LMS integrations. One row per `(lms_type, course_id)`: `template_id`, `trigger_event` (`course_complete`/`quiz_pass`/`both`), `quiz_id`, `enabled`. Shared by all five LMS/e-commerce integrations — used by the Pro add-on; see [`CONFIGURATION.md`](../guide/CONFIGURATION.md#lms--e-commerce-auto-issuance-v9). Created by the free plugin so mappings survive if Pro is deactivated |
| `wp_cg_lms_tracks` | v9: a "track" groups several courses under one certificate template — the certificate issues once **every** course in the track is complete for a user, instead of one certificate per course. Columns: `lms_type`, `track_name`, `template_id`. |
| `wp_cg_lms_track_courses` | v9: join table — which course IDs belong to which `wp_cg_lms_tracks` row. Unique on `(track_id, course_id)`. |
| `wp_cg_renewal_reminders_sent` | v9: tracks which renewal-reminder "stage" (e.g. 30/7/1 days before expiry) has already been sent per certificate, so `CertificateGenerator_Cron_Jobs::send_recipient_renewal_reminders()` never double-sends. Unique on `(certificate_id, stage)`. Free on every plan. |
| `wp_cg_custom_fonts` | v9: custom `.ttf` font uploads (`font_name`, `file_path`, `uploaded_by`), rendered via the bundled [tFPDF](../../lib/tfpdf) engine instead of classic FPDF. Uploading needs the Pro add-on; uploaded fonts keep rendering in Free. Managed from **Certificate Generator → Fonts** (`src/Admin/Pages/FontsPage.php`). |
| `wp_cg_email_templates` | Named, per-certificate-type email templates (`certificate_type` is unique) — subject, title, message, attach/cc/bcc/reply-to. Since 8.0.0 Free no longer reads it: the Pro add-on 2.0.0 applies these rows through the `certificate_generator_email_template` filter and manages them under **Settings → Email Templates**. The table and its rows stay in Free's schema; see [`PLAN-COMPARISON.md`](../guide/PLAN-COMPARISON.md). |

| `wp_cg_api_keys` | 7.9.3: scoped API keys for the Pro REST API — `key_prefix` (unique, public part), `key_hash` (SHA-256), `scopes`, `user_id`, `expires_at`, `revoked_at`, `last_used_at` |
| `wp_cg_message_log` | 7.9.2: one row per outgoing webhook delivery or WhatsApp message (Pro): channel, event, recipient, status, attempts, last error |
| `wp_cg_jobs` | 7.9.3: background jobs (`src/Services/Jobs.php`). `type` `certificate_generation` (items JSON `{ref, status, certificate_id, created, error}`, `params` `{entity, force}`, processed 25 per WP-Cron event) or `import` (an import run: counts in `params`, rows in `wp_cg_import_items`). `api_key_id` + `idempotency_key` unique, for the Pro API's Idempotency-Key |
| `wp_cg_import_items` | 7.9.3: import history — per run (`run_id`), one row per updated record (`changed` JSON `{col: [old, new]}`), flagged row (`file_values`) or undo outcome (`reverted` / `skipped` + `note`) |

`wp_cg_certificate_templates` also carries a `badge_template_url` column (v9, nullable) — an optional companion badge image. When set, `src/Listeners/BadgeGenerationListener.php` generates a PNG via `src/Services/BadgeGenerator.php` (GD) alongside every certificate issued from that template, and stores the result in the new `badge_path` column on `wp_cg_certificates`. Added by `Migration005_AddBadgeColumns.php`; gated by the `CG_USE_BADGES` flag, not plan-gated.

`wp_cg_certificate_templates`'s `field_config`/`extra_fields` JSON can also hold fields with `type: image` (v9) — e.g. a signature image — rendered independently of student data, alongside the existing text fields.

The legacy `wp_certificate_generator` table also carries `verification_code` (migration 011) and the revoke columns; revoke and reinstate write both tables.

`wp_cg_students`, `wp_cg_teachers`, `wp_cg_schools` also carry an `import_source` column (v8) — the uploaded CSV filename from Bulk Import, or a fixed tag like `tutor_lms`/`learndash`/`lifterlms`/`sensei`/`woocommerce` for LMS/e-commerce-auto-created records. Powers the Bulk Send "Source" filter. Migration 014 adds `external_id` (VARCHAR 191, indexed: an LMS / CRM / sheet id) and migration 015 `import_run_id` (indexed: the import that created the row) to the same three tables; 015 also adds `wp_cg_jobs.params`.

## Legacy tables (kept for back-compat)

Created directly in the `certificate-generator.php` activation hook, still referenced by legacy code and the in-app Troubleshooting guide:

| Table | Purpose |
|---|---|
| `wp_certificate_generator` | Original certificate records table (pre-`wp_cg_certificates`) |
| `wp_cert_email_logs` | Original email log table (pre-`wp_cg_email_logs`) — also what Analytics pulls from in `includes/Admin/documentation.php` |
| `wp_cert_email_queue` | Original email queue table (pre-`wp_cg_email_queue`) |

## Migration path (CPT → custom SQL tables)

The plugin's v7 rewrite moved primary certificate storage from WordPress posts (`wp_posts` / `wp_postmeta` on the `students`/`teachers`/`schools`/`certificates` CPTs) into the custom `wp_cg_*` tables. CPTs are kept only for admin-UI editing (meta boxes / ACF) and back-compat linkage via `wp_post_id`.

- `src/Database/CptToSqlMigration.php` — moves data from posts/postmeta into the new SQL tables.
- `src/Database/Migrations/MigrationRunner.php` — runs versioned schema migrations, tracked in `wp_cg_migrations`.
- Numbered migrations, current version **013**: `Migration001_AddTimeColumns`, `002_AddSendEmailColumn`, `003_BackfillYear`, `004_AddImportSourceColumn`, `005_AddBadgeColumns` (`badge_template_url`/`badge_path`), `006_AddEventIdColumns`, `007_AddStudentPhotoColumn`, `008_AddTemplateEntityType`, `009_AddLookupIndexes`, `010_PrefixRename` (moves stored names to the `certificate_generator_` prefix), `011_VerificationCode` (adds and backfills `verification_code` on both certificate tables), `012_TemplateSnapshot` (`revision`, `layout_snapshot`), `013_ShowName` (`show_name` on both certificate tables: the recipient's choice to show their name on the verify page, default 1). Never edit or delete an old migration; add a new one and bump `MigrationRunner::$current_version`.
- `src/Admin/Pages/MigrationPage.php` — admin UI (**Certificate Generator → Migration**) to trigger the migration manually.

If the bulk-send screen reports "Successfully queued 0 certificates" or "No certificate records found", it usually means this migration hasn't been run yet for existing CPT data — see the in-plugin Documentation → Troubleshooting tab.

## Uninstall behavior

Defined at the bottom of `certificate-generator.php`, gated by the `certificate_generator_keep_data_on_uninstall` option:
- Drops both legacy and every `wp_cg_*` table (including `wp_cg_certificate_events`).
- Deletes ~25 named options (see [`CONFIGURATION.md`](../guide/CONFIGURATION.md)).
- Clears all scheduled cron hooks.
