# Configuration Reference

[← Back to README](../../README.md) · Full guide: [`documentation.md`](documentation.md) · Pricing detail: [`PLAN-COMPARISON.md`](PLAN-COMPARISON.md)

Canonical settings are owned by `src/Services/SettingsService.php` (prefix `cg_`), with migration from the legacy serialized option `certificate_generator_settings_email`. The main settings UI is `includes/Admin/settings.php` (**Certificate Generator → Settings**, tabs: General / Templates / Email / License / Rate Limits).

## Email / SMTP

| Option | Purpose |
|---|---|
| `certificate_generator_email_transport` | `wp_mail` or `smtp` |
| `certificate_generator_email_from_name` / `certificate_generator_email_from_email` | Sender identity — for SMTP, `certificate_generator_email_from_email` must exactly match the authenticated SMTP account or delivery bounces ("Sender address rejected") |
| `certificate_generator_email_subject` / `certificate_generator_email_body` | The email template (subject and HTML body with placeholders, see below), used for every recipient. The Pro add-on can replace it per recipient type or certificate type |
| `certificate_generator_smtp_host` / `certificate_generator_smtp_port` / `certificate_generator_smtp_username` / `certificate_generator_smtp_password` (encrypted) / `certificate_generator_smtp_encryption` | SMTP connection details, used by `src/Email/Transport/SmtpTransport.php` |

### Per-type and per-certificate-type email templates (Pro add-on, since 8.0.0)

Free builds every email from the template above and passes it through the `certificate_generator_email_template( $template, $context )` filter (keys `subject`, `title`, `message`, `attach_certificate`, `reply_to`, `cc`, `bcc`; context `entity_type`, `certificate_type`, `cg_id`). The Pro add-on 2.0.0 uses that filter for templates per recipient type (keys `{type}_email_*` in `certificate_generator_settings_email`) and per certificate type (the `wp_cg_email_templates` table, see [`DATABASE.md`](../dev/DATABASE.md)), in the order certificate type → recipient type → this template. Free keeps the stored values as they are, so they come back as soon as Pro 2.0.0 is active.

### Email placeholders

| Placeholder | Replaced with |
|---|---|
| `{name}` | Recipient's full name |
| `{certificate_title}` | Certificate type / title |
| `{email}` | Recipient's email address |
| `{serial_number}` | Certificate serial number |
| `{expires_at}` | Expiry date (or "Never") |
| `{certificate_count}` | Number of certificates in this send |
| `{result_link}` | Link to online results page |
| `{verify_link}` | Link to certificate verification page |
| `{zip_link}` | Download link (used when the ZIP attachment would exceed 25 MB) |
| `{verification_code}` | The certificate's verification code, as printed (`XXXX-XXXX-XXXX`) *(7.9.3)* |
| `{certificate_link}` | The verify page opened on this certificate: full details, Add to LinkedIn, share buttons *(7.9.3)*. `{verify_link}` is the blank verify page |

WordPress shortcodes (e.g. `[site_name]`) are processed *after* placeholder substitution, so both can be mixed in the template.

Rate limits for bulk sending (defaults: 60 emails/hour, 10 emails/minute) are configured under **Settings → Rate Limits** and enforced by `includes/Email/rate-limiter.php`.

## Serial numbers

| Option | Purpose |
|---|---|
| `certificate_generator_serial_prefix` | Prefix string, e.g. `CERT` |
| `certificate_generator_serial_length` | Sequence digit padding |
| `certificate_generator_serial_suffix` | Optional suffix |
| `certificate_generator_serial_reset_period` | When the sequence counter resets |
| `certificate_generator_serial_include_date` | Whether to embed the year, e.g. `CERT-2025-00142` |

## Licensing

| Option | Purpose |
|---|---|
| `cg_plan` | `free` \| `pro` \| `business` |
| `cg_license_key` / `cg_license_expiry` | License credentials |
| `cg_license_server_url` | License server URL, used only by the Pro add-on (`CG_License_Manager::remote_validate()`) |

### Plans

No plan has a certificate, email or import/export limit. Every plan gets the same 27 built-in fonts and prints every language.
The Pro add-on (separate plugin) adds the school bulk ZIP shortcode, the REST API and
custom `.ttf` font upload, documented under [LMS / e-commerce, badges & fonts](#lms--e-commerce-auto-issuance-v9) below.

REST API access (`/issue-certificate`) needs the Pro add-on — see [`REST-API.md`](../dev/REST-API.md). Full plan feature matrix: [`PLAN-COMPARISON.md`](PLAN-COMPARISON.md).

## LMS / e-commerce auto-issuance (v9)

Auto-issues a certificate when a student completes a course (or, for WooCommerce, completes an order) — no manual CSV import or admin action needed. Part of the **Pro add-on** (`certificate-generator-pro`, Pro license); each integration is off by default and enabled independently.

| Feature flag (`src/Core/Config.php`) | Platform | Admin mapping page |
|---|---|---|
| `CG_USE_TUTOR_LMS_INTEGRATION` | Tutor LMS | **Certificate Generator → Tutor LMS** (`cg-tutor-lms`) |
| `CG_USE_LEARNDASH_INTEGRATION` | LearnDash | **Certificate Generator → LearnDash** (`cg-learndash`) |
| `CG_USE_LIFTERLMS_INTEGRATION` | LifterLMS | **Certificate Generator → LifterLMS** (`cg-lifterlms`) |
| `CG_USE_SENSEI_INTEGRATION` | Sensei LMS | **Certificate Generator → Sensei LMS** (`cg-sensei`) |
| `CG_USE_WOOCOMMERCE_INTEGRATION` | WooCommerce (order completion) | **Certificate Generator → WooCommerce** (`cg-woocommerce`) |

Each mapping page lets an admin map a course (or, for WooCommerce, a product) to a certificate template and a trigger (`course_complete` / `quiz_pass` / `both`, where applicable), stored in the shared `wp_cg_lms_course_map` table. All of them share one implementation base in the Pro add-on — `AbstractLmsListener` / `AbstractLmsMapper` — that resolves the enrolled/purchasing WP user to a `wp_cg_students` row (auto-creating one and tagging `import_source` with the platform name if none exists), and checks for a pre-existing certificate to avoid duplicate issuance, through the same `certificate_generator_pre_generate_certificate` filter as every other issuance path.

**Multi-course "track" certificates:** group several courses under one certificate template via `wp_cg_lms_tracks` / `wp_cg_lms_track_courses` (see [`DATABASE.md`](../dev/DATABASE.md)) — the certificate issues once every course in the track is complete, instead of one per course. Available on all four course-based integrations (not WooCommerce, which is order-based).

## Digital badges & template signature images (v9)

| Option/flag | Purpose |
|---|---|
| `CG_USE_BADGES` (`src/Core/Config.php`) | When enabled, generates a companion badge PNG (via GD, `src/Services/BadgeGenerator.php`) alongside every certificate issued from a template that has a `badge_template_url` set. Not plan-gated. |
| Template field `type: image` | Certificate template fields can be `image` type (in addition to `text`) — e.g. a signature or seal — placed independently of student data. Configured in **Templates → Add/Edit** (`src/Admin/Pages/TemplatesPage.php`). Not plan-gated. |

A full verification result (by verification code) returns `issuer_name` and the code, powering a "LinkedIn — Add to Profile" button on the verification page; no PDF URL is returned — see [`REST-API.md`](../dev/REST-API.md).

## Recipient renewal reminders

| Option/flag | Purpose |
|---|---|
| `CG_USE_RENEWAL_REMINDERS` (`src/Core/Config.php`) | Enables `CertificateGenerator_Cron_Jobs::send_recipient_renewal_reminders()` (`includes/Cron/jobs.php`) — a daily cron that emails certificate **holders** (not just the admin) at configurable day-offsets before `expires_at` (default 30/7/1 days). Free on every plan. Distinct from the existing admin-only expiring-certificates digest. |

`wp_cg_renewal_reminders_sent` (see [`DATABASE.md`](../dev/DATABASE.md)) records which stage has already fired per certificate so a recipient is never reminded twice for the same stage. Only certificates with a `recipient_email` on file can receive one — some SQL-first issuance paths leave that column blank. There is no self-serve "renew" purchase flow in the plugin, so the reminder email links to the existing certificate PDF rather than a renewal page.

## Misc

| Option | Purpose |
|---|---|
| `certificate_generator_version` | Installed version tracking |
| `certificate_generator_settings` | Installation mode, max memory usage, etc. |
| `certificate_generator_api_key` / `certificate_generator_api_key_enabled` | REST API key + enable flag |
| `certificate_generator_keep_data_on_uninstall` | If false, uninstall drops all custom tables and deletes plugin options |
| `certificate_generator_extra_fields_{cert_type_key}` | Per-certificate-type custom field registry (max 15 extra slots), managed by `CertificateGenerator_Field_Schema` (`includes/Core/field-schema.php`) |

## Verification and history

| Option | Purpose |
|---|---|
| `certificate_generator_verify_serial_full_details` | `1` shows full details (unmasked name, revoke reason) when a certificate is verified by serial number alone. Default `0`: serials are sequential, so only the verification code (in the QR) gets the full answer |
| `certificate_generator_log_retention_days` | Days to keep email logs, sent email-queue rows and `verified` certificate-history events. Default 90; cleaned by the weekly `certificate_generator_cleanup_logs` cron. Issued, revoked, reinstated, reissued and name-change events are kept |

Hooks: `certificate_generator_certificate_revoked` (`$serial, $reason`) and `certificate_generator_certificate_reinstated` (`$serial`) fire on revoke / reinstate; `certificate_generator_certificate_generated` fires on issue. Each writes to the certificate's history (`wp_cg_certificate_events`).

## Recipients and sharing

Settings → General → Recipients & sharing.

| Option | Purpose |
|---|---|
| `certificate_generator_search_requires_link` | `1`: `[certificate_generator_student_search]` shows the My Certificates form (an emailed sign-in link) instead of listing certificates for any typed email, and its ZIP download only works for the signed-in address. Default `0` |
| `certificate_generator_verify_page_id` | The verification page that QR codes and `{verify_link}` point to. Set automatically (an existing page with `[certificate_generator_verify_certificate]`, or a new "Verify Certificate" page) and re-created daily if it's deleted |
| `certificate_generator_linkedin_org_id` | LinkedIn organization ID (digits only). "Add to LinkedIn Profile" then links the certificate to your organization's page. Default empty |

Filters: `certificate_generator_wallet_email_subject` (`$subject, $email`), `certificate_generator_wallet_email_body` (`$html, $email, $link`), `certificate_generator_share_text` (`$text`: the text posted with a shared verify link; `{certificate_type}` and `{issuer}` are filled in). Action `certificate_generator_settings_sharing_fields` adds rows to the Recipients & sharing card. With the Pro add-on, option `certificate_generator_share_text` (the **Share text** field there) replaces the default. Personal data export and erasure register with WordPress's privacy tools under the key `certificate-generator`.

## Required CSV columns (Bulk Import)

Students: `student_name`, `email`, `school_name`, `certificate_type`, `issue_date`. Teachers use `teacher_name`; schools need `school_name`, `place`, `issue_date`, `certificate_type`. Headers are matched ignoring case and spaces, plus common aliases (`Name`, `Email Address`, `School`, `Date`, `Type`, …), and can be mapped by hand in the import check. Comma, semicolon or tab; UTF-8, UTF-16 or Windows-1252. Ready-to-edit samples for students, teachers, schools and templates: [`assets/samples/`](../../assets/samples/) (see [Sample files](documentation.md#sample-files)); each import tab also offers **Download a sample CSV**. There is no row limit on any plan. Details: [`documentation.md`](documentation.md#required-csv-columns).

## Uninstall

See [`DATABASE.md`](../dev/DATABASE.md#uninstall-behavior).
