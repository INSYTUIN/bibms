# BIBMS

**Balutakay Integrated Barangay Management System**

BIBMS is a web application for Barangay Balutakay that brings community records, barangay services, financial tracking, and resident communication into one workspace. It provides a staff dashboard for daily operations and a resident portal for requesting services and following barangay updates.

## Purpose

The system helps the barangay maintain household and resident records, coordinate emergency responses, manage health services, track budgets, and share information with the community. Residents can submit requests online and return to the portal to read staff replies and check their status.

## Users and access

Access depends on the account's assigned role.

| Role | Main responsibilities |
| --- | --- |
| Administrator | Manage staff and resident accounts, maintain community records, access all service modules, manage announcements, and add or remove activities. |
| Emergency staff | Review emergency reports, record response actions, update incident statuses, and consult household and resident records. |
| Health staff | Maintain health visit records, track follow-ups, review appointment requests, and confirm schedules. |
| Finance staff | Manage budget allocations, record collections and expenses, and publish barangay project information. |
| Resident | Submit and track personal emergency reports and appointment requests, read announcements, view activities, and browse published projects and local news. |
| Pending account | Has restricted access until an administrator verifies the resident account or assigns the appropriate staff role. |

Staff can access reports for their permitted modules and publish announcements under their own department. Administrators can manage announcements across departments.

## Main features

### Household and resident records

Administrators can register households and create or update resident profiles. Records include household numbers, puroks, addresses, contact information, and personal details. Residents are linked to their households so authorized staff can find household members and search the resident register.

Dashboard figures summarize registered residents, households, puroks, and relevant service records.

### Emergency reporting and response

Residents can submit an emergency report with a description, location, category, and contact number. Reports enter the emergency staff's incident register, where staff can assess priority, record actions, and move the incident through open, responding, and resolved statuses.

Residents can follow their own reports and read messages shared with them. Internal response notes remain separate from resident-visible replies. Incident histories retain response and status updates.

Online emergency reports require staff review and do not guarantee immediate dispatch.

### Health records and appointments

Authorized health staff can record consultations, vaccinations, maternal and child care, wellness visits, and other services. Visit records support follow-up dates, pending follow-ups, and completion tracking.

Residents can request a health center appointment by selecting a service, preferred date, and preferred period. Health staff review the request, confirm an available schedule, and send a reply through the portal. Residents can check their confirmed schedule or cancel an active request. An appointment request becomes a booking after staff confirmation.

### Finance, budgets, and projects

The finance module supports yearly budget allocations, a collection and expense ledger, receipt or voucher references, and change histories. Expense recording checks the remaining allocation to help prevent overspending. Incorrect ledger entries can be voided with a reason while retaining the original record.

Available allocation represents the allocated budget minus posted expenses. Collections are tracked separately.

Finance staff and administrators can link a project to a budget and publish its description, location, status, and progress. Residents can see published project allocations, posted spending, and available allocations. Internal ledger notes and payer or payee details remain within the finance module.

### Announcements and community activities

Administrators and departmental staff can create announcements for staff only, residents only, or both audiences. Posts support drafts, publication, editing, removal, and up to three JPEG, PNG, or WebP images, with a limit of 2 MB per image.

Staff can edit or remove posts they authored under their own department; administrators can manage all posts. Announcement images follow the same audience permissions as their posts.

Administrators can also add or remove community activities with a category, date and time, venue, and optional details. Upcoming activities appear on staff and resident dashboards, while past activities remain available in a separate list. Schedules and displayed times use Asia/Manila.

### Resident accounts and local news

Residents can receive a barangay-issued account linked to an existing resident record or register online for administrator verification. Self-registered accounts remain pending until verified and linked to the resident register.

The resident portal includes local news covering Davao del Sur and Mindanao. Headlines link to external coverage and include publisher names, publication dates, and matching thumbnails when available. Cached headlines and placeholder images support temporary source outages.

### Reports and exports

Authorized staff can generate date-filtered reports for household registrations, resident registrations, emergency incidents, health visits, and the finance ledger.

Reports provide summary totals, paginated previews, printable summaries, and CSV downloads. Printable reports include up to 500 records; CSV exports include all matching records. Finance totals exclude voided entries, and health reports exclude private clinical notes.

## Privacy and record handling

Residents can access only their own service requests and information shared with their audience. Staff access is controlled by role, and announcement attachments are served through permission checks.

Passwords are stored as hashes. Health visit notes and appointment reasons are encrypted in storage. Important service and financial changes retain histories to support review.

## Technology

- **Backend:** Laravel 13 and PHP 8.3+
- **Database:** MySQL
- **Interface:** Blade templates, Bootstrap, and custom CSS and JavaScript
- **Asset build:** Vite
- **Testing:** PHPUnit feature and unit tests

The current local development environment uses Windows and Laragon.

## Starting the application

See [START_UP.md](START_UP.md) for the steps to start the application after restarting the computer and to open the temporary showcase link.

