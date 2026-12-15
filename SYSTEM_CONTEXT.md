 # BIBMS System Context

This document is a technical handoff for an AI agent or developer starting work on BIBMS. Read it together with `AGENTS.md` (project rules), then inspect the relevant code before changing behavior. The code and tests are the final source of truth; this document summarizes the current design and known operational context.

## 1. What the system is

**BIBMS** means **Balutakay Integrated Barangay Management System**. It is a Laravel web application for Barangay Balutakay, Davao del Sur. It has two connected workspaces:

- A role-based staff dashboard for barangay records, emergency response, health services, finance, and administration.
- A resident portal for communicating with the barangay, requesting services, and seeing public community information.

The application handles personally identifiable information and health-related records. Treat database exports, `.env`, logs, uploads, and production data as sensitive. Never print, commit, or share their contents.

## 2. Technology and runtime

- PHP `^8.3`; Laravel framework `^13.17` (currently installed APIs must be checked before use).
- MySQL/MariaDB for normal installations; the example environment uses SQLite until configured.
- Blade views, Laravel UI authentication, Bootstrap 5, custom CSS/JavaScript, and Vite 8 / Tailwind 4 build tooling.
- PhpSpreadsheet `~5.11` supports Excel (`.xlsx`) imports; PHP ZIP support is required for Excel files.
- PHPUnit 12 is the test framework.
- Local development is on Windows with Laragon. The project path used by the owner is `C:\laragon\www\bibms`.
- Application timezone is intended to be `Asia/Manila`; user-facing dates, activity times, appointment dates, and import datetime interpretation must follow it.

Check `composer.json`, `package.json`, and installed package versions before relying on package behavior. Do not add or change dependencies without the owner's approval.

## 3. Roles and access boundaries

Roles are string values on `users.role`: `admin`, `emergency`, `health`, `finance`, `resident`, and `pending`.

| Role | Access and responsibilities |
| --- | --- |
| `admin` | All staff modules; manage staff and resident accounts; household/resident records; deletion review and execution; announcements and activities; all message requests and broadcasts. |
| `emergency` | Emergency module; view household/resident register; announcements for its department; communications allowed by the messaging rules. |
| `health` | Health records and appointments; view household/resident register; announcements for its department; communications allowed by the messaging rules. |
| `finance` | Budgets, transactions, and projects; department announcements; can participate in approved resident conversations and staff conversations. No household/resident register access by default. |
| `resident` | Resident portal only when the account has an active linked `resident_id`; personal reports, appointments, messages, and resident-visible information. |
| `pending` | Restricted while resident self-registration/access request awaits administrator review. |

Authorization is enforced in Laravel Gates and route middleware, not just by hiding navigation links. See `app/Providers/AppServiceProvider.php` and `routes/web.php`. Preserve both route-level checks and object ownership/visibility checks when adding a feature.

Public `/register` is disabled. Residents can request portal access through `/resident-register`; staff can create a resident-linked account for an existing record. Administrators review access requests. Staff account create/edit screens are protected by a current-admin-password confirmation step before entering the form; the write endpoints still require admin authorization.

## 4. Main feature areas

### Household and resident register

- Households belong to a purok/sitio and have a household number, contact number, and **survey date**. The former address field is no longer part of the current UI because the system is for one barangay; legacy storage may remain for compatibility.
- Household register has search/filter, profile view, household members, and resident registration links.
- Resident records belong to a household. Resident registration uses a searchable household selector (`HouseholdOptionController`, `public/js/bibms-household-selector.js`) to avoid loading a large unfiltered list.
- Household/resident list and profile routes are role-limited. Admin is required to create/edit these records; emergency and health staff may view them.
- A migration adds household `survey_date`; old rows may have no date and should display a clear “not recorded” state rather than inventing a date.

Key files: `app/Http/Controllers/HouseholdController.php`, `HouseholdOptionController.php`, `ResidentController.php`, `app/Models/Household.php`, `Resident.php`, `resources/views/households/`, `resources/views/residents/`.

### Emergency reporting

- Residents submit emergency reports with category/details/location/contact information and can track their own reports in the portal.
- Emergency staff and administrators review incidents, update their status/priority and log response updates.
- Updates have resident-visible reply content separate from staff-only/internal information. Residents must only see their own incident and fields intended for them.

Key files: `EmergencyIncidentController`, `EmergencyIncidentUpdateController`, `PortalEmergencyController`, `EmergencyIncident`, `EmergencyIncidentUpdate`; dashboard views under `resources/views/emergency/` and `resources/views/portal/emergencies/`.

### Health center

- Health staff maintain health visit records and follow-ups. Health record notes are encrypted by Laravel model casts; do not expose clinical notes in generic listings, exports, logs, or exception flashes.
- Residents request an appointment with a service, preferred date/period, and optional reason. Health staff review, confirm, decline, complete, or cancel requests as allowed by the appointment state transitions. Residents see their own requests and staff replies.
- Appointment reasons are encrypted and excluded from flashed validation input. Keep those protections when changing forms or error handling.

Key files: `HealthRecordController`, `HealthFollowUpController`, `HealthAppointmentController`, `PortalAppointmentController`, models `HealthRecord`, `HealthAppointment`, and their update/history models.

### Finance and projects

- Finance staff and admins manage budget allocations by fiscal year and post collections/expenses in a ledger.
- Money is represented in integer cents; use the existing `app/Money.php` helpers instead of floating-point arithmetic.
- Expenses link to a budget and must not exceed its remaining posted allocation. Collections are tracked separately.
- Posted transactions are not hard-edited to erase history; an incorrect transaction can be voided with a reason. Finance changes retain audit snapshots/history.
- Finance staff can manage projects, link projects to budgets, and publish project summaries/progress for residents. Resident project views must not expose internal payer/payee details or private finance notes.
- Staff can attach one optional proof photo (JPG, PNG, or WebP, up to 5 MB) to a project, replace or remove it, and residents can view it on published project cards and details. The image is stored privately and delivered through role-checked routes.

Key files: `BudgetController`, `FinanceTransactionController`, `FinanceTransactionVoidController`, `BarangayProjectController`, `app/Money.php`, `app/Models/Budget.php`, `FinanceTransaction.php`, `FinanceAuditLog.php`, `BarangayProject.php`; `resources/views/finance/`, `projects/`, `portal/projects/`.

### Activities and announcements

- Admins create and remove community activities. Upcoming activities are shown in staff and resident workspaces; display times in Manila time.
- Admin and departmental staff can post announcements for staff, residents, or both. A staff author can manage their own department posts; admins manage all posts. Audience filtering is enforced in `Announcement` scopes/policy.
- Announcements support image uploads. Image requests use an authenticated controller and must preserve the same audience permissions as the parent announcement. Do not expose private announcement images as unrestricted static files.

Key files: `ActivityController`, `AnnouncementController`, `AnnouncementImageController`, `AnnouncementPolicy`, `app/Models/Activity.php`, `Announcement.php`, and `resources/views/activities/`, `announcements/`.

### Resident messaging and notifications

- Conversations are between two user accounts and are only visible to their participants (with admin authority to manage requests as implemented).
- A resident requesting a new staff contact creates a pending conversation request. The selected recipient approves/declines; admin can manage all requests. Messages must not be sent until approval.
- Staff-to-staff conversations follow role rules. Emergency and health staff may communicate with residents reporting incidents / requesting health services as provided by the feature. Finance staff may reply to residents only in approved resident conversations.
- Admin can start a broadcast to everyone. Broadcast recipients/replies are separate from regular one-to-one conversations.
- In-app notifications cover messages/requests, announcements, resident emergency or health replies, and upcoming activities. Notification feed/read endpoints are throttled and private/no-store.
- Notifications have a scheduled delivery worker command; they are not guaranteed to send if the host scheduler is not running.

Key files: `ConversationController`, `ConversationRequestController`, `MessageController`, `MessageBroadcastController`, `NotificationController`, `app/Messaging.php`, `app/UserNotifications.php`, models `Conversation`, `Message`, `MessageBroadcast`, `BarangayNotification`; `resources/views/messages/`, `notifications/`, and JS `bibms-messages.js`, `bibms-notifications.js`.

### Bulk import

- Admin/staff can import the sections allowed by their role: households, residents, emergency incidents, health visits, budget allocations, and finance ledger entries.
- CSV and XLSX templates are available. Import first validates and previews rows; it does not write records until explicit confirmation.
- Invalid rows or duplicates block the whole batch. Confirmation revalidates references and uses a database transaction so partial imports are rolled back. Existing data is never overwritten.
- Batch payloads are encrypted, scoped to the uploading user, expire after 30 minutes, and are cleared on completion/cancel/expiry. The expiry command runs on the scheduler.
- Keep template columns and validation rules in `app/ImportRecords.php`; parser constraints are in `app/SpreadsheetFile.php`. `DataImportController` enforces per-section Gates and user ownership.

### Deletion and reports

- Record deletion is admin-only. The UI uses an explicit select mode, warning/review step, and requires current admin password before deletion. Preserve impact checks and audit/snapshot behavior; avoid adding distracting bulk-delete controls to list pages.
- Financial entries are normally voided to retain audit history; other records may use soft deletes or protected deletion workflows.
- Reports include date-filtered summaries/previews/print views/CSV exports for household/resident registrations, emergency incidents, health visits, and finance. Health exports must omit clinical notes; finance totals should exclude voided transactions.

Key files: `RecordDeletionController`, `app/DeleteRecords.php`, `ReportController`, `app/Report.php`, views `resources/views/deletions/` and `reports/`.

### Resident portal community information

- Main portal: `/portal`. It includes resident emergency reports, health appointments, published projects, messages, notifications, announcements, activities, and resident account access.
- Local news targets Davao del Sur / Mindanao. Feed acquisition and thumbnail matching are external integrations and can be unavailable; a fallback image/layout should remain usable. News is informational content, not a system of record.
- Geohazard pages display the supplied DENR–MGB XI landslide/flood susceptibility maps for Digos City and Hagonoy. Static JPGs currently live in `public/geohazards/`; keep attribution/source and the map date (printed March 2024) visible. These are susceptibility maps, not live warnings or current road/flood status.
- The evacuation map is intentionally a placeholder until the barangay supplies an official map. Do not fabricate evacuation sites or routes.
- Mobile news cards are intended to scroll horizontally. Keep map/news images responsive and provide links to open/download full maps.

Key files: `PortalController`, `PortalNewsController`, `NewsThumbnailController`, `PortalProjectController`, `app/LocalNews.php`, `app/NewsThumbnail.php`, `resources/views/portal/`, `public/js/bibms-news.js`, `bibms-geohazards.js`, `public/css/bibms-portal.css`.

## 5. Data and security notes

- The `users` table has role and optional `resident_id` linkage; `residents` belong to `households`. Service and finance tables have creator/updater references and histories where relevant.
- Sensitive health fields, appointment reasons, conversation request metadata, and staged import data use encrypted casts/storage. Passwords use Laravel's hashed cast; never log or reveal submitted credentials.
- Private/role-limited pages use `auth`, `auth.session`, Gate middleware, and private/no-store cache headers where appropriate. Mutating/feed endpoints often have explicit throttles. Preserve these protections.
- Never trust a hidden form field or client-supplied record ID for authorization. Re-check participant, owner, resident linkage, role, and current state on the server.
- Do not include production credentials, SMTP app passwords, AWS keys, DuckDNS tokens, private key filenames/content, database records, health notes, or resident data in docs or output.
- Root-level `bibms-database.sql` and `bibms-full.sql` are untracked database dumps and may contain real data and credential hashes. Do not inspect, print, commit, copy into a release, or send them anywhere. `.gitignore` currently does not list `*.sql`; do not assume exports are ignored.
- Keep the original `APP_KEY` when moving an existing database: Laravel needs it to decrypt encrypted fields. Never rotate it casually on a populated installation.

## 6. Useful code map

| Location | Purpose |
| --- | --- |
| `routes/web.php` | Named web routes and route-level role/Gate protection. |
| `routes/console.php` | Scheduled cleanup and notification commands. |
| `app/Http/Controllers/` | Feature controllers, including portal-specific controllers. |
| `app/Models/` | Eloquent records, encrypted casts, relationships, scopes, and transitions. |
| `app/Providers/AppServiceProvider.php` | Gate definitions and model event hooks for notifications. |
| `app/` root classes | Domain helpers: `Money`, `ImportRecords`, `SpreadsheetFile`, `Messaging`, `Report`, `LocalNews`, etc. |
| `resources/views/` | Blade pages, grouped by feature; shared dashboard/auth layouts and components. |
| `public/css`, `public/js` | Custom UI styling and small feature scripts. |
| `database/migrations/` | Schema history. Add changes with new migrations; do not rewrite already-applied migrations for production. |
| `database/factories/`, `database/seeders/` | Test/development record factories and seeders. |
| `tests/Feature/` | Role, workflow, validation, import, and route behavior tests. |
| `tests/Unit/` | Domain/helper and JavaScript behavior tests. |
| `README.md` | User-facing feature description. |
| `START_UP.md`, `INITIAL_SETUP.md` | Local startup and fresh-machine setup. |

## 7. Local development and verification

For the already configured Windows/Laragon install:

1. Start Laragon services (especially MySQL).
2. In PowerShell, from `C:\laragon\www\bibms`, run `php artisan serve --host=127.0.0.1 --port=8000`.
3. Open `http://127.0.0.1:8000` in a browser. Use the configured local account; do not copy production credentials into chat or docs.
4. If frontend assets changed, run `npm run build` or keep `npm run dev` running. See `START_UP.md` for the owner's detailed steps and optional showcase tunnel.

Follow `AGENTS.md` for project workflow. In particular: inspect sibling conventions, use `php artisan make:* --no-interaction` for generated Laravel files, use installed package APIs, add no dependencies without approval, run Pint after PHP changes, and run focused tests when appropriate. The current test suite is PHPUnit; feature tests cover most access and workflow behavior. Do not run destructive migration reset commands against the owner's database.

Common checks after code changes:

```powershell
php artisan route:list
php artisan test --compact
npm run build
```

Only run checks that fit the change and the owner's instructions. Do not run `migrate:fresh` or reset/import a SQL dump into the configured local or production database.

## 8. Scheduled tasks and email

`routes/console.php` schedules:

- `imports:expire` every 15 minutes.
- `notifications:send-due` every minute.

Laravel's scheduler must be invoked by the host (for Linux, normally cron running `php artisan schedule:run` each minute). A web request alone does not run these background schedules.

Password recovery uses Laravel UI's password broker and mail configuration. The local environment can be configured for Gmail SMTP, and AWS needs its own mail settings in the server's `.env` plus a cached config refresh and PHP-FPM reload. Keep SMTP app passwords outside the repo; never put them in this file. Confirm outgoing email with an account the owner controls before relying on recovery in production.

## 9. AWS deployment context (last known; verify before acting)

The owner has manually deployed to an Ubuntu AWS Lightsail instance using Nginx, PHP 8.3 FPM, and MySQL. The application root was `/var/www/bibms`; the custom DuckDNS hostname is `bibms.duckdns.org`. The last public IPv4 mentioned was `52.220.188.66`, but verify the current Lightsail static IP and DNS before using it.

Important known issue from the latest troubleshooting: the IP served the Laravel application, but the custom hostname showed the Nginx welcome page. The reported Nginx config had the BIBMS site block using `server_name 52.220.188.66`, while the enabled default/Certbot block for `bibms.duckdns.org` still used `/var/www/html`. This indicates host-based Nginx routing/Certbot configuration, not an application-code problem. Check the current `sudo nginx -T` output before changing it. Back up Nginx configuration first, point the hostname's HTTP/HTTPS server blocks to `/var/www/bibms/public`, test with `sudo nginx -t`, and reload Nginx. Do not disable or replace the site's TLS configuration without checking how Certbot currently manages it.

For releases, build/archive the intended current source, transfer it securely, preserve server `.env`, uploaded/runtime storage, and the production database, then apply only required forward migrations with `php artisan migrate --force` and refresh Laravel caches/assets as appropriate. Never upload the local `.env`, local database dumps, `.git`, `vendor`, or `node_modules` as a substitute for a deliberate release package. Make a verified backup before production changes. Keep production and local databases separate.

## 10. Current workspace handoff warnings

- The working tree has multiple local modifications and untracked additions. Inspect `git status --short` and diffs before editing, staging, or deploying. Do not discard or overwrite user work.
- The SQL dump files at the repository root are sensitive, untracked files. Do not use them as context or deployment artifacts.
- Some existing setup documentation may describe an older point in the project. Verify commands and UI behavior against current code before giving the owner operational instructions.
- Respect the owner's preference for clear, step-by-step Windows PowerShell versus AWS SSH instructions. They have encountered paste/terminal issues, so label which machine/shell each command belongs to and keep command blocks safe to paste.

