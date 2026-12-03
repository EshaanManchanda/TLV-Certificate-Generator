# Certificate Generator — Plan Comparison

[← Back to README](../../README.md) · Full guide: [`documentation.md`](documentation.md) · [`FAQ.md`](FAQ.md#licensing--pricing)

Since 7.6 the plugin comes in two parts:

- **Certificate Generator** (free, WordPress.org): the complete plugin. Nothing in it is capped
  or locked, and it never contacts the license server.
- **Certificate Generator Pro** (paid add-on, separate plugin `certificate-generator-pro`): adds
  the Pro and Business features below and holds the license code
  (`certificate-generator-pro/includes/license-manager.php`, `CG_License_Manager::get_plan_features()`).
  If you change what a plan includes, update that method and this file.

No plan has a monthly certificate, email or import/export limit.

## Pricing

| Plan         | Price          | How to get it |
|--------------|----------------|---------------|
| **Free**     | $0             | Install Certificate Generator. No license key. |
| **Pro**      | **$3.5/month** ($35/year) | Install the Pro add-on and activate a key starting `PRO-` on **Settings → License** |
| **Business** | Custom — contact for pricing | [Contact us](mailto:techlovev@gmail.com). Pro add-on with a key starting `BIZ-` |

Pricing page: [`https://techlovev.in/certificate-generator/pricing`](https://techlovev.in/certificate-generator/pricing).
Inside the Pro add-on every "Upgrade" link uses `CG_License_Manager::get_upgrade_url()`
(filter `cg_upgrade_url`). The free plugin only links there from its row on the Plugins screen,
and hides that link once the add-on is active. The license server (`cg_license_server_url`,
default `https://tlvapi.techlovev.in`) is the backend API and has no pricing page.

## Feature matrix

✔ = included, — = not included.

| Feature | Free | Pro | Business |
|---|:---:|:---:|:---:|
| PDF generation, manual issue, 27 built-in fonts | ✔ | ✔ | ✔ |
| Names in any language (Indian scripts, Urdu / Arabic, Ł, Cyrillic, …) | ✔ | ✔ | ✔ |
| Per-field fonts, custom-text fields with `{field}` tags | ✔ | ✔ | ✔ |
| Students / teachers / schools, CSV import & export (no row limit) | ✔ | ✔ | ✔ |
| Import check before saving: column mapping, counts, date order, encoding / delimiter detection, sample CSV | ✔ | ✔ | ✔ |
| Certificate email, bulk send and queue (no monthly limit) | ✔ | ✔ | ✔ |
| Email template with placeholders, used for every recipient | ✔ | ✔ | ✔ |
| Bulk Send by recipient type and email status; Download and Export of every record of a type | ✔ | ✔ | ✔ |
| Template statuses Draft / Published / Archived | ✔ | ✔ | ✔ |
| Email templates per recipient type and per certificate type (reply-to, CC/BCC) *(Pro since 8.0.0 / 2.0.0)* | — | ✔ | ✔ |
| Scheduled templates that publish on their Event Date, Scheduling tab *(Pro since 8.0.0 / 2.0.0)* | — | ✔ | ✔ |
| Recipient filters (school, certificate type, source) on Bulk Send, Download, Export *(Pro since 8.0.0 / 2.0.0)* | — | ✔ | ✔ |
| Shortcode Text tab (sitewide search-form text) *(Pro since 8.0.0 / 2.0.0)* | — | ✔ | ✔ |
| Email automations, WhatsApp delivery, signed webhooks, n8n / Zapier templates | — | ✔ | ✔ |
| Recipient renewal reminders (`CG_USE_RENEWAL_REMINDERS`) | ✔ | ✔ | ✔ |
| Search shortcodes (`[certificate_generator_student_search]`, `[certificate_generator_teacher_search]`, `[certificate_generator_school_search]`) | ✔ | ✔ | ✔ |
| Verification / QR lookup with unguessable codes (`[certificate_generator_verify_certificate]`) | ✔ | ✔ | ✔ |
| Certificate history, revoke / reinstate, reissue, issued certificates keep their layout | ✔ | ✔ | ✔ |
| Analytics, serial numbers | ✔ | ✔ | ✔ |
| Digital badges, image / e-signature fields | ✔ | ✔ | ✔ |
| Admin "Download Certificates" ZIP page | ✔ | ✔ | ✔ |
| Rendering and removing uploaded custom fonts | ✔ | ✔ | ✔ |
| LMS / e-commerce auto-issue (Tutor, LearnDash, LifterLMS, Sensei, LearnPress, WooCommerce), incl. "Issue to past completions" | — | ✔ | ✔ |
| School bulk ZIP shortcode `[school_bulk_certificate_download]` | — | ✔ | ✔ |
| REST API (`certificate-generator/v1`) and the API Settings tab | — | ✔ | ✔ |
| Priority support | — | ✔ | ✔ |
| Custom font upload (.ttf) | — | ✔ | ✔ |

## How the add-on plugs in

The free plugin exposes these hooks; the Pro add-on uses them and nothing else:

| Hook | Free plugin | Pro add-on |
|---|---|---|
| `certificate_generator_settings_tabs` (filter) | Settings page tab list | Adds **API Settings** and **License** |
| `certificate_generator_settings_tab_{key}` (action) | Renders any tab it doesn't own | Renders the API and License tabs |
| `certificate_generator_fonts_page_message` (filter) | Fonts page notice | Handles a .ttf upload, returns the result |
| `certificate_generator_fonts_page_upload_card` (action) | Fonts page, above the lists | Upload form (Pro) |
| `certificate_generator_feature_flags` (filter) | Feature toggles on Settings → Features | Adds the six integration toggles (Pro license) |
| `certificate_generator_admin_menu_integrations` (action) | Fires in the plugin menu, before the Advanced items | Adds the LMS / WooCommerce mapping pages (Pro license) |
| `certificate_generator_shortcode_text` (filter) | Search-form labels | Shortcode Text tab defaults |
| `certificate_generator_email_template` (filter) | The email template for each send | Templates per recipient type and per certificate type |
| `certificate_generator_settings_tab_content_after` (action) | After a built-in settings tab | Template cards under Email Templates |
| `certificate_generator_template_statuses` / `certificate_generator_template_validation_errors` (filters) | Template editor, list and bulk actions | The Scheduled status and its Event Date rule |
| `certificate_generator_recipient_filter_fields` (action) | Bulk Send, Download, Export forms | School / certificate type / source dropdowns |
| `CG_PRO_VERSION` (constant) | Hides the "Pro add-on" link on the Plugins screen; below 2.0.0 shows administrators a notice to update the add-on | Defined when the add-on loads |

## License keys (local/offline fallback — development only)

Keys are always checked against the license server (default `https://tlvapi.techlovev.in`).
Clearing the server URL in the admin no longer switches to offline keys; it falls back to
the default server. Offline prefix keys work only when `define( 'CG_LICENSE_LOCAL_KEYS', true );`
is set in `wp-config.php`, for development. Licenses already activated offline before this
change keep working. In that mode, keys are validated locally by prefix:

| Prefix | Plan | Expiry |
|---|---|---|
| `PRO-...` | Pro | +1 year from activation (or `2099-12-31` if key ends `-LIFETIME`/`-LOCAL`) |
| `BIZ-...` | Business | +1 year from activation (or `2099-12-31` if key ends `-LIFETIME`/`-LOCAL`) |

When a remote license server *is* configured, keys are validated against
`POST {server}/api/payments/activate-remote` instead, and the plan/expiry come from that response.
The add-on re-checks the key twice a day (`cg_license_heartbeat` cron, with a 12-hour
`admin_init` fallback). It no longer reports usage counts to the server.
