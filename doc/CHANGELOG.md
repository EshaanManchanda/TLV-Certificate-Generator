# Changelog

[← Back to README](../README.md)

All notable changes to this plugin should be documented here. Format loosely follows [Keep a Changelog](https://keepachangelog.com/).

## 8.0.0 — unreleased

Ships together with **Certificate Generator Pro 2.0.0**, which needs Free 8.0.0 or later. The move follows the 7.6.0 LMS move: the data stays in Free's options and tables, Free shows no upsell, and Pro brings the UI back.

### Changed (moved to Pro 2.0.0; owner decision 2026-11-16)
- **Email templates per recipient type and per certificate type.** Free builds the email from the global template only (**Settings → Email Templates → Email Template**) and passes it through the new `certificate_generator_email_template( $template, $context )` filter. The "Priority 0 / 1" cards, `certificate_generator_email_template_render()` and the per-type sanitizer block are gone. That block reset `{type}_email_attach_certificate` to off on every save, which would have switched off Pro's attachments. `SettingsService` no longer seeds per-type defaults. The stored per-type keys in `certificate_generator_settings_email` and the `wp_cg_email_templates` rows are untouched.
- **Scheduled template status.** The statuses come from `CertificateGenerator\Admin\Pages\TemplatesPage::statuses()`, which is filterable through `certificate_generator_template_statuses`; Free offers Draft, Published and Archived. A template's stored status is kept on save even when it isn't offered. Validation can be extended through `certificate_generator_template_validation_errors`. The Scheduling tab and the Publish Now AJAX moved to Pro. The hourly `certificate_generator_publish_scheduled_templates` event is still scheduled by Free (`Jobs::resume_stale` runs on it); Pro attaches the publish callback. The pending screen shows "Expected availability" only when Scheduled is offered.
- **Shortcode Text settings tab.** Labels passed to the three search shortcodes go through `certificate_generator_shortcode_text( $text, $key, $atts_value )` and are **escaped with `esc_html()`** (this was an XSS gap for attribute values).
- **Recipient filter fields** (school, certificate type, source, …) on Bulk Send, Download and Export. Free fires `certificate_generator_recipient_filter_fields( $context )` (`bulk_send`, `download`, `export`). The filter engine stays in Free, including the School Coordinator scope, and still honours `filter_*` request values. Without Pro: Bulk Send keeps Recipients and Email status (the default still skips already-emailed recipients), Download keeps "Certificates For", and exports cover every record of the type.

### Changed
- Admin menu icon: `dashicons-welcome-learn-more` (graduation cap) instead of `dashicons-award`.
- The plugin header no longer carries `Tested up to` (Plugin Check 2.2.0 wants it only in `readme.txt`).

### Added
- Hook `certificate_generator_settings_tab_content_after( $active_tab )`.
- **Notice for an older Pro add-on:** when an installed Pro is older than 2.0.0, administrators see a dismissible notice asking them to update it. It reads only the Pro version constant.
- **Opt-in usage ping** (`includes/Admin/usage-optin.php`). Off until an administrator clicks **Allow** on the notice shown on the plugin's screens, or ticks **Settings → General → Usage data**. While on, it sends site details to `https://tlvapi.techlovev.in/api/sites/ping` when you allow it, weekly (cron `certificate_generator_usage_ping`) and on deactivation: site URL and name, admin email, WP/PHP/plugin versions, locale, time zone, certificate count, Pro yes/no, and yes/no per supported LMS/form/WooCommerce plugin. No recipient data is sent. Unticking it sends an `optout` request that deletes the record. Documented in readme `== External services ==`. Option `certificate_generator_usage_optin` (removed on uninstall). Filter `certificate_generator_usage_endpoint`.

### Removed
- `certificate_generator_get_unique_emails()`, `certificate_generator_get_email_status_for_posts()` and `certificate_generator_parse_email_list()` had no callers.

### Fixed
- **PHP 8.4+:** CSV export and import passed no `$escape` argument to `fputcsv()`/`fgetcsv()`, which logged a deprecation per row (1,996 entries from one export). The arguments are now explicit, and behaviour is unchanged.
- **PHP 8.5:** `imagedestroy()` (deprecated in 8.5, a no-op since 8.0) is replaced by `unset()` in `BadgeGenerator` and `PngGenerator`; `tests/Unit/Php85DeprecatedCallsTest.php` guards against 8.5-deprecated calls.
- **Analytics** (overview, charts, both CSV exports) read the older `wp_certificate_generator` log, which keeps certificates deleted since and knows nothing of revocations. They now read `wp_cg_certificates`, count one certificate per serial number (older versions added a row each time a certificate was generated again: the dev site has 3,032 rows for 1,738 certificates) and leave out `generated_via = 'preview'`. Stat tiles (`certificate_generator_ui_stat()`) keep one decimal for a fractional value, so "Avg Per Day" shows 0.7 instead of 1. `tests/Integration/AnalyticsCountsTest.php`.
- **Settings → Clear Cache** deleted only transient names used before 7.6.0, with `_` acting as a LIKE wildcard. The new `certificate_generator_clear_cache_transients()` clears the current caches (filter dropdown lists, result / verify page URLs, notice flags) and the old names, with `esc_like()`, through `delete_transient()` so an object cache is cleared too. Bulk Send batches, download jobs, import resume points, rate limits and analytics counters are kept. `tests/Integration/ClearCacheTransientsTest.php`.
- **375px screens:** the Send Test Email field (Settings → Email Templates) overflowed by 52px; `.cg-row` children can now shrink.
- **WordPress 6.0–7.0:** `MpdfCanvas` no longer calls `mb_ord()` (WordPress polyfills it only from 7.1); a code-point helper tested against `mb_ord()` for every code point replaces it.

## 7.10.0 — 2026-10-30

### Added
- **`certificate_generator_certificates_viewed( $email, $serials )`** action: fires when the student result shortcode or My Certificates lists a recipient's certificates (not when nothing is shown). Add-ons use it as an engagement signal; Pro 1.9.0's email automations branch on it. Listed in `doc/dev/ARCHITECTURE.md`.

## 7.9.4 — 2026-10-21

### Changed
- **QR code and Serial number are Field Slot types** (template editor → Field Slots → *Type*). A Serial number slot prints the serial with the slot's own font, size, colour, alignment and UPPERCASE, after optional text ("Certificate No."); the serial is now resolved before the slots are drawn, so it prints on a certificate's first render, and `{serial_number}` works in custom-text slots. A QR code slot is always square (Size = width = height, 10–50 mm), placed by its top-left corner; the canvas shows it as a square of its real size, and the debug preview outlines it. The separate *QR Code Settings* and *Serial Number Display* sections are gone: an older template shows them as slots when opened and moves them there on save; until then the PDF, preview and PNG still draw the template-level settings.

## 7.9.3 — 2026-10-21

### Added
- **Lifecycle actions** for add-ons (listed in `doc/dev/ARCHITECTURE.md`): `certificate_generator_certificate_issued` (end of `certificate_generator_insert_certificate_record()`, so every issuing path), `_certificate_reissued`, `_certificate_expired` (daily cron, once each, bounded by the `certificate_generator_expired_checked_at` option), `_recipient_saved`, `_recipients_deleted`, `_import_completed` and `_email_logged`.
- **`external_id` on students, teachers and schools** (schema 1.3.6): an LMS / CRM / sheet id. Optional import column (aliases `external_ref`, `reference`, `ref_id`, `lms_id`, `crm_id`), a field on the student edit page; integrations find records by it.
- **Bulk jobs** (`src/Services/Jobs.php`, table `wp_cg_jobs`): "Generate certificates" on the Students / Teachers / Schools lists runs in the background (25 per WP-Cron batch, no 200-row cap) with a progress page (Certificate Generator → Bulk Jobs), failed items with their errors, and Retry failed. One worker per job (option-row lock); a retry never issues a second certificate or a new serial (`certificate_generator_generate_for_row()` reuses the row's serial and cached PDF). A job no worker touched for 15 minutes shows as stalled; the hourly cron reschedules it and the open progress page runs it. New bulk action **Regenerate PDFs** re-renders up-to-date PDFs (same serials). Action `certificate_generator_job_finished`, filter `certificate_generator_job_max_items` (5,000). Pro 1.8.0's REST `/jobs` uses this engine.
- **PDF status filter** on the Students / Teachers / Schools lists: no PDF yet, PDF file missing (checked on disk), has PDF.
- **Import history** (Bulk Import → Import history, `includes/Services/import-history.php`, table `wp_cg_import_items`, column `import_run_id` via Migration 015): every import is a run; a resumed import stays one run. New choice for rows matching an existing record: **flag for review** (apply the file's values, add as a new record, or dismiss). **Undo import** previews, then deletes the rows the import created and restores the fields it changed — except records that got a certificate or an email, or were edited since, which are kept and listed with the reason. Undo runs in batches of 500 and continues after an interruption.
- **Diagnostics** (Tools → Cert Gen Diagnostics, `certificate_generator_diagnostics()`): folders, fonts, PDF and image libraries, database version, overdue cron events, email queue, mail transport and stalled bulk jobs, each failing check with its fix.
- **WP-CLI**: `wp certificate-generator generate` (`--ids`, `--certificate-type`, `--missing-pdf`, `--force`), `import <file>` (`--existing=update|keep|flag`, `--dry-run`), `jobs list|status|retry|run`, `diagnostics` (exit 1 on a failing check).
- **Email tags** `{verification_code}` (XXXX-XXXX-XXXX) and `{certificate_link}` (the verify page opened on the certificate); `{serial_number}` is now listed in the tag reference.
- **LinkedIn "Add to Profile"** sends the expiry month/year, and the verify page explains how to attach the PDF with LinkedIn's Add media.
- **`certificate_generator_certificate_verified`** and **`certificate_generator_import_failed`** actions.
- **`wp_cg_api_keys` table** (`CustomTables` schema 1.3.5): hashed, scoped API keys for add-ons (Pro 1.8.0's REST API). Uninstall drops it.
- **`certificate_generator_save_recipient()`** (`includes/Services/recipients.php`): the Students / Teachers / Schools edit pages save through it; add-ons reuse it.
- **`certificate_generator_result_page_url()`**: `{result_link}` opens the first page with the student search shortcode, created on activation and on update when missing.

### Fixed
- **Expiry was never stored**: `expires_at` was computed from the template but only saved to post meta. `certificate_generator_template_expires_at()` now feeds both certificate tables, on the PDF and the email path.
- **Re-render reset status**: re-rendering a PDF set `wp_cg_certificates.status` back to `generated`, un-revoking revoked rows there. Only `pending`/`failed` move now; a sent email moves `generated` to `sent`.
- **Bulk Send "start now"** was rejected by WP-Cron as a duplicate of the 5-minute event; it now uses distinct args (`certificate_generator_kick_email_queue()`). The legacy start-bulk-send AJAX no longer sends a batch inside the request.
- **Rate limiter time zone**: log rows store `sent_at` in site time and the limiter compares in site time.
- `{result_link}` button added twice when the URL had `&`; pluralizer skipped when any digit matched the count; `bulk_queue` wasn't a valid `generated_via`; the legacy table migrator ran its schema checks on every request (now once per version); the missing-files notice never cleared; activation errors showed raw HTML; My Certificates link form doubled the subdirectory; the QR verify URL ignored plain permalinks.
- Deactivation and uninstall clear every cron event and option the plugin creates.
- Removed dead code (`columns.php` `if ( false )` block, an unused background branch in the school search, a meta box for a callback that doesn't exist).

## 7.9.2 — 2026-10-17

### Added
- **`wp_cg_message_log` table** (`src/Database/CustomTables.php`, schema 1.3.4): one row per outgoing WhatsApp message or webhook delivery, for add-ons (Certificate Generator Pro 1.7.0). The free plugin doesn't write it; uninstall drops it.
- **`certificate_generator_certificate_generated` passes the certificate row id** as a 4th argument (0 when there is none), so listeners can find the recipient. Existing listeners with fewer arguments are unaffected.

### Fixed
- **"Translation loading … triggered too early" notice** (`includes/Services/bulk-email-sender.php`): the 5-minute cron schedule's label was translated whenever another plugin scheduled an event on `plugins_loaded`. It's now translated only after `init`.

## 7.9.1 — 2026-10-16

### Fixed
- **Serial numbers for namesakes** (`includes/Services/certificate-search.php`): when the caller passes `_template_id` (Pro's LMS auto-issue), the lookup no longer borrows the serial of another row with the same name and issue date, so two same-name students finishing the same day get their own serials. `recipient_type` is mapped to the column's ENUM (`student` / `teacher` / `other`) instead of the entity name.
- **Resend LMS emails** (`src/Email/EmailResender.php`, `includes/Admin/email-logs.php`): rows logged with `certificate_id` 0 (LMS auto-issue, sent through `Mailer`) now show Resend and are included in "Resend all failed". They resolve the address's anchor (`EmailResender::anchor_id()`, shared with the student row's Send Email), so a resend sends every certificate that address has. An address with no certificate left says so instead.
- **"View Certificate" in Email Logs** linked to `post.php?post=<certificate_id>`, but that id is a `wp_certificate_generator` row, not a post. It now opens `cg-students` searched by the recipient's email.

## 7.9.0 — 2026-10-12

### Added
- **Capabilities** (`includes/Core/capabilities.php`): `certificate_generator_view`, `_issue`, `_manage_templates`, `_manage_settings`. Every user with `manage_options` has all four (a `user_has_cap` filter, nothing stored), so admins see no change; role editors can grant them to other roles. The plugin's ~100 `manage_options` checks now use them.
- **School Coordinator role** (`certificate_generator_school_coordinator`: `read`, `view_admin_dashboard`, view, issue), created on first `init`. An admin picks the coordinator's school on **Users → Edit user → Certificate Generator → School** (user meta `certificate_generator_school`). A coordinator sees Students, Teachers, Bulk Import (students/teachers only), Download Certs, Bulk Send and Documentation, all limited to that school: lists, counts, filter dropdowns, "select all matching", ids posted to bulk actions and AJAX, the edit forms (school locked), Bulk Send recipients and email picker, download jobs and single downloads, and imports (every row saved to their school). The Dashboard sends them to Students. A coordinator with no school assigned sees nothing and can't add records. Templates, schools, events, revoke, analytics, logs, export and settings stay with admins.
- **Template import: `field_N_name`** — what each field shows, as the template editor saves it.
- **My Certificates** (`[certificate_generator_my_certificates]`, `includes/Public/my-certificates.php`): a recipient types their email and gets a signed sign-in link (email | expiry | HMAC with `wp_salt( 'auth' )`, 30 minutes, nothing stored). Opening it moves the token into an HttpOnly, SameSite=Lax cookie and redirects to the clean URL. The list (students and teachers) has Download, Verify & share, Download all (ZIP) and a per-certificate "Show my name when someone verifies this" switch (AJAX `certificate_generator_wallet_show_name`, ownership checked against the cookie's email, recorded as a `name_visibility` event). The form redirects with the same message for known and unknown addresses; 5 requests per IP per 10 minutes, one link per address per 2 minutes. Requests are handled on `template_redirect`, so hide-login plugins don't break it. Mail goes through `Mailer`; filters `certificate_generator_wallet_email_subject` and `_body`.
- **Migration 013** adds `show_name TINYINT(1) NOT NULL DEFAULT 1` to `wp_certificate_generator` and `wp_cg_certificates`. When 0, `SerialNumberService::verify()` returns an empty name and `name_hidden: true` (full and masked answers alike) and the verify page shows "Hidden by the recipient".
- **Sharing** on full verify results: X, WhatsApp and copy-link next to LinkedIn, all sharing the `?code=` link. Option `certificate_generator_linkedin_org_id` adds `organizationId` to LinkedIn's Add to Profile link. Open Graph and Twitter-card tags for a shared `?code=` link (well-formed code, within the verify rate limit, masked or no name, not recorded as a verification; skipped when Yoast, Rank Math or AIOSEO is active).
- **Share text** for X and WhatsApp is translatable and filterable: `certificate_generator_share_text()` (default "My {certificate_type} certificate from {issuer} — verify it here:"), filter `certificate_generator_share_text`. Action `certificate_generator_settings_sharing_fields` adds rows to Settings → General → Recipients & sharing (options registered in the `certificate_generator_recipients` group). The Pro add-on uses both for an editable **Share text** setting.
- **Personal data export and erasure** (`includes/Core/privacy.php`) for Tools → Export / Erase Personal Data: student and teacher rows, both certificate tables, email logs and queue rows, 50 rows per table per page. Erase deletes records, logs, queue rows and cached PDFs, and anonymises certificates (`[erased]`, no email, `certificate_data`, `extra_fields` or PDF path; history `meta_json` cleared) so they still verify.
- **Certificate Register** (Certificate Generator → Register, `cg-register`, `includes/Admin/register.php`, capability `certificate_generator_view`): every issued certificate from `wp_certificate_generator` with serial, verification code, recipient, email, school, type, event (template of the latest `wp_cg_certificates` row), issued, expires, status and revoke reason. Filters: type, school, event, issue dates, status (valid / expired / revoked, by the verify page's rules). Downloads: CSV (UTF-8 BOM, formula-escaped) and an A4 landscape PDF through mPDF (header row on every page, non-Latin names shaped; `MpdfCanvas::config()` and `MpdfCanvas::html()`). School Coordinators get only their own school.
- **Verify page created automatically**: `certificate_generator_ensure_verify_page()` adopts a published page with `[certificate_generator_verify_certificate]` or creates "Verify Certificate", on activation and daily (with the QR cleanup cron), and stores it in option `certificate_generator_verify_page_id`. QR codes and `{verify_link}` use `certificate_generator_verify_page_url()`. Before this, a site without the page got QR codes pointing at the home page and emails pointing at `/verify-certificate/`.
- **Setup checklist** has 6 steps: publish the verification page (one-click "Create it now"), template, test certificate, records (links to Bulk Import and its sample CSVs), issue, and verify a certificate (done at the first `verified` event). Each user can hide it (user meta `certificate_generator_checklist_hidden`) and show it again from Documentation → Getting Started. The welcome banner links to it.
- **Sample CSVs** for students, teachers, schools and templates in `assets/samples/`, linked from the Documentation page, the Templates import tab and the guide. They fit together (a template for every certificate type) and import cleanly (`SampleCsvTest`).

### Changed
- **Text sits where the template editor shows it.** The editor centres each field on its Y position, but the PDF drew the text's baseline there, so text printed about a third of its height too high. Each line is now centred on Y (`certificate_generator_line_baselines()`: baseline 0.35 em below the line's middle, lines 1.2 em apart; wrapped lines are centred as a block). The debug boxes on previews now match the text. Regenerated certificates move down slightly; check templates that were nudged up to compensate.
- **PNG downloads match the PDF.** `PngGenerator` treated X as the field's left edge and drew text a third too large (GD renders at 96 dpi, the size was scaled for 72), and never shrank or wrapped long text. It now uses the PDF's fit-to-width, wrapping and placement, measured with GD (`PngGenerator::gd_size()`); the serial number gets the size fix too.
- The single-certificate download links (`action=download_certificate[_png]`, used by the Pro school ZIP shortcode) also accept School Coordinators, for their own school only.
- Option `certificate_generator_search_requires_link` (Settings → General → Recipients & sharing, default off): `[certificate_generator_student_search]` renders the My Certificates form instead of listing certificates for any typed email, and its ZIP endpoint answers 403 unless the email is the signed-in one.
- `certificate_generator_student_certificates_for_email()` takes an `$entity` (`students` or `teachers`) and returns each certificate's `serial_number`.
- The unfiltered "send to every record" AJAX (`certificate_generator_start_bulk_send`, not used by the current Bulk Send page) is admin-only.

## 7.8.0 — not released on its own, shipped in 7.9.0

### Added
- **Reissue** (Revoke page → History → Reissue): keeps the serial and verification code, bumps `revision`, records a `reissued` event with the reason; the verify result shows "Corrected on …". AJAX `certificate_generator_reissue_certificate` (`includes/Admin/revoke-certificate.php`).
- **Template snapshots**: **Migration 012** adds `revision` and `layout_snapshot` to `wp_cg_certificates`. The template layout is stored on first issue (the values still come from the record), and re-downloads render from the snapshot, so later template edits don't change issued certificates.
- **Per-field font, size, colour and UPPERCASE** in the template editor; fields without overrides use the template font.
- **Custom-text slots** mixing literal text with `{field}` tags.
- **Import check step** (Bulk Import → Students / Teachers / Schools): upload → check → import. The three importers now share one pipeline (`certificate_generator_import_run()` + `certificate_generator_import_entities()` in `includes/Services/bulk-import.php`); the check is a dry run of that same code (`CertificateGenerator_Import_Writer` `$dry_run`), so its counts are the import's. It shows the column mapping with a per-column override, required columns still unmapped (Import disabled), the date order (asked when values like 03/04/2026 fit both), update-or-leave for existing records, the first 5 rows as stored, and names too wide for their field (`PreSendCheck::name_too_long`). Uploads are kept in `cg_certificates/private/import-*.csv` between steps and deleted after the import, or by the daily cron after 2 hours.
- **Delimiter and encoding detection**: comma, semicolon or tab; UTF-8 (with or without BOM), UTF-16 and Windows-1252 converted; undecodable text stops the import. Header aliases ("Name", "Email Address", "School", "Date", "Type", …) and a fixed header normaliser — upper-case letters used to be stripped, so "Email" became "mail".
- **Sample CSV** per tab, built from the importer's own field lists plus registered extra fields. The issues CSV now has a UTF-8 BOM.
- **Preview with a real record**: Preview Certificate can use one of the 50 newest records of the template's type, with its existing serial so the QR verifies; nothing is issued.
- **Non-Latin text on certificates** (`src/Services/MpdfCanvas.php`): a certificate with any character outside Latin-1 renders through mPDF behind the slice of FPDF's API the renderers use, so positions, fit-to-width and wrapping are unchanged. Each line is split into script runs: Latin keeps the field font (its TTF via `get_ttf_path_for_gd()`), Indic and Arabic runs use bundled fonts (`assets/fonts/unicode`: FreeSerif; Lohit Telugu/Kannada; Noto Sans Oriya — today's Noto builds use OpenType lookups mPDF 8.3 can't read). Widths are measured after shaping. Latin-1 certificates stay on FPDF (`PdfCacheTest` unchanged); `CERTIFICATE_GENERATOR_PDF_RENDER_REV` 4 re-renders cached PDFs that printed "????". Text for tFPDF with a TTF is now passed as UTF-8 (`certificate_generator_pdf_text()`), fixing non-Latin characters with uploaded fonts. PNG downloads of Indic/Arabic certificates return the PDF. `bin/build-zip.ps1` drops mPDF's own 88 MB `ttfonts`.
- **Fix:** `get_ttf_path_for_gd()` returned nothing for Helvetica/Times/Courier (FPDF core fonts) and five definitions without an embedded file, so PNG downloads of those templates had no text. They now use the bundled metric-compatible twin (Arimo, Tinos).
- The old one-step POST (`submit_students` etc.) still imports directly, for scripts and `bin/bench-bulk-import.php` (10,000 rows: check 0.7 s, import 2.1 s, re-import 4.8 s, 27 MB peak).

## 7.7.0 — 2026-10-11

### Added
- Unguessable 12-character verification codes (Crockford Base32 + check character, **Migration 011**); new QR codes link to `?code=`. Serial-only lookups mask the name unless `certificate_generator_verify_serial_full_details` is 1.
- Per-certificate history (`wp_cg_certificate_events`): issued, name corrected, revoked, reinstated, verified.
- Hooks `certificate_generator_certificate_revoked` / `certificate_generator_certificate_reinstated`.

### Fixed
- Revoke/reinstate update both certificate tables; certificates only in `wp_cg_certificates` verify.
- Sent emails are pruned from the queue on the email-log schedule (90 days default).
- "Delete data on uninstall" removes every plugin table.

## 7.6.0 — 2026-10-09

### Changed
- **Unique `certificate_generator_` prefix everywhere (WordPress.org review requirement).** About 300 global names moved off the 2-letter `cg_` / unprefixed names: functions (`cg_*`, `_cg_*`, `bulk_import_*`, `generate_certificate_pdf*`, …), classes (`CG_*` → `CertificateGenerator_*`), plugin-defined constants (`CG_QUEUE_*`, `CG_PDF_RENDER_REV`, … → `CERTIFICATE_GENERATOR_*`), options, transients, hooks (`cg_settings_tabs`, `cg_feature_flags`, `cg_email_sent`, … → `certificate_generator_*`), AJAX actions (incl. the old `cert_*`), cron hooks and shortcodes. Feature-flag names (`CG_USE_*`), nonces, form fields, CSS classes and `wp_cg_*` table names are unchanged. **Migration 010** (`src/Database/Migrations/Migration010_PrefixRename.php`) renames stored options and persistent counters in place (serial-number counters included), drops caches, and re-schedules queued cron events under the new hooks; the runner falls back to the old `cg_db_version` so earlier migrations never re-run, and migrations now run before any settings code in `Plugin::boot()`.
- **Shortcodes renamed** (old names removed): `[certificate_generator_student_search]`, `[certificate_generator_teacher_search]`, `[certificate_generator_school_search]`, `[certificate_generator_verify_certificate]`. Migration 010 rewrites the old tags in post content and Elementor data, so existing pages — including the verification page that printed QR codes link to — keep working.
- **WordPress.org guideline test**: `tests/Compliance/wporg-guidelines.json` lists the 18 Detailed Plugin Guidelines plus review-team rules; `WpOrgGuidelinesTest` (unit suite) checks every automated item against the shipped files.
- **LMS and WooCommerce integrations moved to the Pro add-on.** The listeners, mappers, "Issue to past completions" and the six mapping pages now live in `certificate-generator-pro/src/` and need a Pro license. The free plugin keeps email sending (wp_mail, SMTP, Sender.net, Mandrill) and email templates. The mapping tables stay in the free plugin's schema, so existing mappings come back when the add-on is activated. New extension points: `cg_feature_flags` (filter) and `cg_admin_menu_integrations` (action).
- **Custom font (.ttf) upload is now part of Pro**, not only Business (`certificate-generator-pro/includes/custom-fonts.php`).

### Added
- **LearnPress integration** (`src/Integrations/LearnPress/`, **Certificate Generator → LearnPress**): issue a certificate when a student finishes a mapped LearnPress course, with track certificates. Off until enabled under Settings → Tools (`CG_USE_LEARNPRESS_INTEGRATION`).
- **Issue to past completions** (`src/Integrations/LmsBackfill.php`): a button on each course mapping (Tutor LMS, LearnDash, LifterLMS, Sensei, LearnPress) that issues the certificate to students who finished before the course was mapped. Runs in WP-Cron batches of 25 and skips anyone who already has it.

- **Built-in font library on the Fonts page** (`src/Admin/Pages/FontsPage.php`): every plan now sees the 27 bundled fonts, how many templates use each, and a note on fonts that print as Helvetica. **Download sample PDF** renders one line per font through the same FPDF path certificates use.
- **Email me a test certificate** (template editor, every plan): renders the saved template with your name and emails the PDF to your admin address. It isn't logged, so it doesn't use the monthly email allowance (`src/Admin/TestCertificate.php`).
- **One setup checklist**: the Dashboard and Documentation → Getting Started now show the same four steps (`cg_setup_steps()`), including the test certificate. Removed the "Run migration" step for new installs, and fixed the WP Mail SMTP link (`wp-mail-smtp`).
- **`{site_name}` email placeholder**. The default email is now signed with the site name instead of "The GEMA Team" (new installs; saved templates are unchanged).
- **Resend all failed** (Email Logs): one button queues every failed email that hasn't since been delivered, one per certificate and address (`src/Email/EmailResender.php`).

### Fixed
- `secure_log()` sanitized messages through a helper that no longer exists after the security-helper cleanup; it now uses `sanitize_text_field()` directly.
- The certificate-generation progress poll (`check_certificate_progress`) now requires `manage_options`; both progress handlers unslash and sanitize their nonce. Bulk-edit input is unslashed before use. Settings field labels, the email-log pagination and the bulk-download counter are escaped.
- Removed the global admin `$_POST`/`$_GET` rewrite and the security headers sent from `admin_head` (too late to take effect).
- (Pro add-on) The school bulk ZIP list called a `cg_format_date()` function that doesn't exist, so it crashed for any student with an issue date. Removed two unused REST helpers, one of which called `generate_certificate_pdf()` with the wrong arguments.
- **Accented names lost their accents when they wrapped** ("José" printed as "Jos?"): wrapped lines were converted to Latin-1 a second time.
- **Email Logs → Resend did nothing**: it called an AJAX action that had been removed. It now sends again immediately through the normal send path and shows the reason if it fails. Rows logged by LMS auto-issue say to resend from the student's row instead.
- **Bulk Send skipped new certificates for anyone already emailed.** "Already sent" was decided per email address, so a second certificate for the same person never appeared under "Not sent yet". It is now per address + certificate type (`cg_recipient_set_sql()` in `includes/Admin/filters-api.php`). Log rows from older versions with no type still count for the whole address, so upgrading doesn't re-send anything.
- **Corrected names now reach the verification page.** Fixing a recipient's name and sending again re-rendered the PDF with the same serial, but `/verify` kept the old name, because the record for that serial was never updated. It now follows the corrected name (`cg_sync_certificate_record_name()` in `includes/Services/certificate-search.php`). Teacher and school records no longer get a blank name from an empty student field.
- **LMS auto-issue emails** left `{result_link}`, `{verify_link}` and `{email}` unreplaced. They now use the same placeholders as every other send.
- **Large imports could stall forever on retry.** After a time-limit stop, re-uploading re-updated every earlier row, which is slower than inserting, so each retry stopped sooner. The stop row is now remembered for that exact file, and the next upload continues from it (`CG_Import_Writer::resume()`).
- **Re-importing duplicated rows that have no email.** They now match on name + school (+ type and date) against existing rows without an email.
- **Plan-gating bypass closed.** Blanking the license-server URL switched on offline `PRO-`/`BIZ-` prefix keys, so `BIZ-anything-LIFETIME` gave a free Business plan. Offline keys now need the `CG_LICENSE_LOCAL_KEYS` constant (development only), and a blank URL falls back to the default server. Licenses already activated offline keep working.
- **Certificate PDFs could be found by counting.** Files were named `certificate_students_row_1000.pdf`, `…1001.pdf` and so on, and the folder could be listed. Names now end in a 12-character keyed hash (`cg_certificate_file_stem()`), and `cg_certificates/` has an `index.php`. Each certificate's old file is deleted the next time it renders. **After updating, run Settings → Tools → Clear Cache once** to remove the rest.
- **Rate limits could be dodged with a fake `X-Forwarded-For` header.** Forwarded headers are now trusted only when the request comes from a proxy on a private network. Sites behind Cloudflare without real-IP restoration can return the visitor IP through the new `cg_client_ip` filter.
- **School bulk download showed a school's student list for a partial name** (one letter was enough). It now needs the exact school name, and the ZIP link carries a nonce and `rel="nofollow"`, so a guessed or crawled URL can't start rendering every PDF.
- **Email Logs → Export CSV** failed with an SQL error (`LIMIT -1`).

### Changed
- **Moved to techlovev.in**: the license server default is now `https://tlvapi.techlovev.in` and Upgrade links go to `https://techlovev.in/certificate-generator/pricing`. Sites that saved the old `tlvapi.myimage.fun` host are switched to the new one automatically. The Business "Contact us" link now opens an email to techlovev@gmail.com.
- **Free plugin + Pro add-on (WordPress.org).** The plugin no longer has plan limits or license code: the 250 certificates/month, 250 emails/month, 500-row import/export and 10-template caps are gone on every plan, and the free plugin never contacts the license server. Email templates and recipient renewal reminders are now free. The paid features moved to a separate **Certificate Generator Pro** plugin (`certificate-generator-pro/`): the License and API Settings tabs, `CG_License_Manager`, the REST API (`certificate-generator/v1`), the `[school_bulk_certificate_download]` shortcode, and custom font upload (Business). Uploaded fonts still render and can be removed without it. Usage counting and its monthly reset cron are removed; the multisite plan notice is gone. New hooks for the add-on: `cg_settings_tabs`, `cg_settings_tab_{key}`, `cg_fonts_page_message`, `cg_fonts_page_upload_card`.
- **GEMA integration removed from the plugin.** The integration-status dashboard widget moved to a private add-on (`certificate-generator-gema/`). The one-time v7 migration from `cg_gema_api_url` and the unused `cg_gema_api_key` bearer header (Pro) are gone. License options are now cleaned up by the Pro add-on's `uninstall.php`, not the free plugin.
- Plugin header: `Requires PHP: 8.2` (the bundled QR library needs it), `License: GPL-2.0-or-later`, Plugin/Author URI on techlovev.in. Dropped the unused `Domain Path` and `load_plugin_textdomain()` (WordPress.org loads translations itself).
- **Open-licensed fonts replace the commercial ones** (needed for WordPress.org). Arial, Times New Roman, Georgia, Verdana Bold, Comic Sans, Garamond and Rumble Brave Script were bundled without a redistribution license. They're now Arimo, Tinos, Gelasio, Noto Sans Bold, Comic Neue, EB Garamond and Great Vibes (Apache 2.0 / OFL, `lib/fpdf/font/FONTS-LICENSE.txt`). Saved templates keep their font setting (`FONT_FILE_ALIASES` in `includes/Core/font-manager.php`). Arimo, Tinos and Gelasio share the old fonts' metrics, so layouts don't move. Georgia used to print as Helvetica; it now prints as Gelasio. Cached PDFs re-render once (`CG_PDF_RENDER_REV` 3).
- **No third-party requests in the admin**: Chart.js 4.4.0 is bundled in `assets/vendor/chart.js/` instead of loading from jsDelivr. The QR code no longer falls back to `api.qrserver.com`, which received certificate data; the bundled QR library is always used.
- **`SECURITY.md`**: how to report a vulnerability privately. `bin/build-zip.ps1` now writes a `.sha256` checksum next to each release ZIP.
- **Long names shrink to fit their field.** Text wider than its field is drawn smaller, down to 60% of the template's font size (never below 8 pt). Only text that still doesn't fit wraps onto more lines (`cg_fit_font_size()`). Cached PDFs re-render once (`CG_PDF_RENDER_REV` 2).
- The Business plan's "19,000+ Font Library" label is now "Custom Font Upload (.ttf)". Every plan already gets the same 27 built-in fonts, so custom upload is the only font feature that is Business-only.

## 7.5.2

Admin UI refresh. Every admin screen now uses one shared, WordPress-native component kit, so pages look the same and give the same cues: what the page does, what is happening, what to do next, and what a destructive action will do.

### Added
- **Admin UI kit** (`assets/css/cg-ui.css`, `assets/js/cg-ui.js` → `window.CGUI`, `includes/Admin/ui.php` → `cg_ui_*()` helpers): page header with a one-line explanation, cards, stat tiles, tables, badges, empty states with a next-step button, notices, native `<progress>` (including an indeterminate mode), spinner, native `<dialog>`, tabs with status pills, and busy buttons. Loaded on every plugin screen; colour tokens scoped to a `cg-admin` body class.
- **Confirmation dialog for destructive actions** (`data-cg-confirm` or `CGUI.confirm()`) replaces all browser `confirm()` pop-ups. Messages say what will happen, e.g. "Revoke CG-123? Verification will show it as revoked." Esc cancels and focus returns to the button.
- **Double-submit protection**: long-running forms (bulk import, ZIP download, Test Center, test email) and AJAX buttons show a busy state until the request finishes.
- **Empty states** on every list: "No students yet → Import CSV", "No email logs match these filters → Clear filters", and so on.
- **Clear Cache** (Settings → Tools) now asks for confirmation. It deletes every generated PDF/ZIP and previously ran on a single click.

### Changed
- Migrated every admin screen: Dashboard, Students, Teachers, Schools, Templates (list and editor), Events, Bulk Import, Bulk Export, Bulk Serials, Download Certificates, Bulk Send, Email Logs, Analytics, Revoke, Serial Settings, Custom Fonts, LMS mappings, SQL Migration, Test Center, Documentation, Feedback/Contact, Server Compatibility, License, and all seven Settings tabs.
- The uninstall "keep data?" prompt on the Plugins screen is a native `<dialog>`: Esc and Cancel both cancel, and the page behind it is inert.
- Over 400 inline `style=""` attributes moved into stylesheets. Deleted `analytics-style.css` and `bulk-serial-style.css`.

### Fixed
- **Bulk Serials** results table showed "undefined" IDs, wrote 5 cells into a 6-column table, and inserted recipient names as raw HTML.
- **Revoke Certificate** inserted server messages as HTML; they are now shown as text.
- **Download Certificates without JavaScript**: the duplicate-click guard disabled the clicked "Part N" button inside `submit`, so `cg_zip_part` was not sent.
- **Documentation and Settings pages** redefined shared CSS classes (`.cg-badge`, `.cg-card`, `.cg-grid`), which broke the shared styling on those pages.
- **Server Compatibility** page had two buttons that did nothing ("Re-run Activation" had no handler; "View Activation Status" linked to a page that does not exist). Both removed.
- **Analytics** no longer throws a JavaScript error when there are no certificates yet.
- Bulk Send assets are versioned by file time, so browsers pick up changes without a hard refresh.

### Tests
- E2E: `confirmKit()` fixture helper for the kit dialog; specs 03, 10 and 12 confirm through it. Spec 03 locators fixed (list dates shown as d-m-Y; notice assertions scoped to `.notice-success`).
- PHPUnit assertions updated for the new markup (Events linked records, bulk-import issue table). PHPStan baseline is one entry smaller.

## 7.5.1

- **Bulk Send shows accurate numbers.** "Certificates matched" was capped at the preview page size (100), identical rows were merged by `UNION`, and the count query errored to 0. List, count and statistics now share one recipient set (`cg_recipient_set_sql()` in `includes/Admin/filters-api.php`). The email-status ticks no longer overlap, unticking every recipient type now shows nothing instead of everyone, and filter values with apostrophes match again (`wp_unslash`).
- **Bulk Send redesign** (`includes/Admin/bulk-email.php`, `assets/js/admin-filters.js`, `assets/css/admin-filters.css`): queue and sending-rate cards that refresh in place (no 30-second page reload), a filter sidebar, summary tiles (certificates matched, emails to send, no email, already emailed), "Showing X of Y", a full CSV export, and a "Queue N emails" send bar. "Already sent" is now unticked by default to avoid duplicate emails.
- **Bulk Send emails only what matched.** Each queued email stores a `scope` (new `wp_cert_email_queue.scope` column, `cg_migrate_queue_scope_column()`) and attaches only those certificates. Before, it attached every certificate for the address. The 5,000-row cap per send is removed.
- **Correct email template for bulk sends.** The certificate-type template (Priority 0) and the `{certificate_title}`/`{serial_number}` placeholders now come from the certificate being sent, not the address's oldest record.
- **Download Certificates page:** new "Certificates For" (Students / Teachers / Schools) and "Event" filters.
- **PDFs for records with no WordPress post** are named `certificate_{type}_row_{id}.pdf` and no longer read or write postmeta on an unrelated post with the same ID.
- E2E: `11-bulk-send.spec.js` (stats accuracy) and `12-bulk-send-scope.spec.js` (scope and template priority, checked via Mailpit).

## [Unreleased] — folder version V7.5

- **v9 feature set added** (competitor-parity pass, no drag-and-drop template builder):
  - **Multi-LMS/ecommerce auto-issuance**: extracted a shared `AbstractLmsListener`/`AbstractLmsMapper` base from the existing Tutor LMS integration (`src/Integrations/`), then added **LearnDash**, **LifterLMS**, **Sensei LMS**, and **WooCommerce** (order-completion) integrations on the same pattern — each behind its own `CG_USE_*_INTEGRATION` flag and admin mapping page. Tutor's behavior is unchanged (refactored onto the shared base, not rewritten).
  - **Multi-course "track" certificates**: new `wp_cg_lms_tracks` / `wp_cg_lms_track_courses` tables let an admin group several courses under one certificate template, issued once every course in the track is complete for a student. Available on all four course-based integrations (not WooCommerce).
  - **E-signature / image fields on templates**: certificate template fields now support `type: image` (in addition to the existing text fields) for placing a static image — e.g. a signature — independent of student data. `src/Admin/Pages/TemplatesPage.php` field panel updated; both PDF render paths in `includes/Services/certificate-search.php` updated.
  - **Digital badge PNGs**: optional per-template `badge_template_url`; when set, a companion badge image is generated via GD (`src/Services/BadgeGenerator.php`) alongside every certificate, through a new `CG_USE_BADGES`-gated listener on the existing `cg_certificate_generated` action.
  - **LinkedIn "Add to Profile" button** on the public verification result, using the certificate's PDF URL/issuer/dates (verify endpoints enriched with `pdf_url`/`issuer_name`).
  - **Recipient-facing renewal reminders**: new `CG_Cron_Jobs::send_recipient_renewal_reminders()` (daily cron, `CG_USE_RENEWAL_REMINDERS`-gated, Pro/Business) emails certificate holders at configurable day-offsets before expiry — distinct from the existing admin-only expiring-certificates digest. New `wp_cg_renewal_reminders_sent` table prevents duplicate sends.
  - **Custom font upload (Business)**: bundled [tFPDF](https://github.com/Setasign/tFPDF) (`lib/tfpdf/`) alongside the existing classic FPDF engine; new **Certificate Generator → Custom Fonts** page (`src/Admin/Pages/FontsPage.php`) lets a Business-plan admin upload a `.ttf`, which then renders via tFPDF while every bundled font keeps using the unmodified classic FPDF path.
  - **Fixed the known duplicate `/verify/{serial}` REST route registration** (see [`ARCHITECTURE.md`](dev/ARCHITECTURE.md#known-cleanup-items)) — removed the legacy `includes/Services/serial-generator.php` registration call so `src/Services/SerialNumberService.php` is the single source of truth.
  - New migration `Migration005_AddBadgeColumns.php` (`badge_template_url` on templates, `badge_path` on certificates); `wp_cg_lms_tracks`, `wp_cg_lms_track_courses`, `wp_cg_renewal_reminders_sent`, `wp_cg_custom_fonts` added directly in `CustomTables.php` (same precedent as `wp_cg_lms_course_map`). `Config::DB_TARGET_VERSION` bumped to `005`.
  - Multisite: verified the existing Business-plan exemption in `cg_multisite_plan_notice()` already satisfies "allow network activation for Business" — no code change needed.
- **Known discrepancy:** the plugin folder is named `Certificate-Generator-V7.5`, but the `certificate-generator.php` header and `certificate_generator_version` constant still report **7.0.0**. Reconcile these before the next tagged release, or document the intended difference (e.g. V7.5 as a working/beta label ahead of a 7.5.0 version bump).
- Documentation added: root `README.md` and `/doc` folder (`ARCHITECTURE.md`, `DATABASE.md`, `REST-API.md`, `SHORTCODES.md`, `CONFIGURATION.md`, `ROADMAP-V8.md`, this file) — no prior documentation existed.
- **Tutor LMS auto-issuance (v8, Part A) added and verified locally.** New `src/Integrations/TutorLms/` module hooks `tutor_course_complete_after` / `tutor_quiz_finished`, a new **Certificate Generator → Tutor LMS** admin page maps courses to templates, and a new `wp_cg_lms_course_map` table stores the mapping. Gated behind the `CG_USE_TUTOR_LMS_INTEGRATION` flag (off by default; on in this local `wp-config.php`). See `ROADMAP-V8.md`.
- Added `import_source` column to `wp_cg_students`/`teachers`/`schools` (`Migration004_AddImportSourceColumn.php`) and wired Bulk Import to populate it with the uploaded CSV filename.
- **Bulk Send "Source" filter (v8, Part B) added and verified.** New "Filter by Source" multi-select on the Bulk Send screen (`includes/Admin/bulk-email.php`) lets admins narrow recipients to a specific CSV import batch or LMS-tagged origin (e.g. `tutor_lms`). Backed by `certificate_generator_get_unique_import_sources()` and a new `sources` fragment in `cg_build_recipient_filter_sql()` (`includes/Admin/filters-api.php`). Verified live in-browser: selecting a source correctly narrowed the recipient preview. See `ROADMAP-V8.md`.

## 7.0.0

- Baseline documented version per plugin header (`certificate-generator.php`). Introduced the custom `wp_cg_*` SQL schema (`src/Database/CustomTables.php`) alongside the legacy CPT-based storage, plus the in-progress `src/` OOP migration behind feature flags in `src/Core/Config.php`. See [`ARCHITECTURE.md`](dev/ARCHITECTURE.md) for details.

---

*This file was seeded retroactively — earlier version history was not tracked in a changelog before this point. Add new entries above `[Unreleased]` going forward, newest first.*
