Continue helping me develop the Balutakay Integrated Barangay
Management System (BIBMS).

Environment:
- Windows, VS Code, Laragon
- Project: C:\laragon\www\bibms
- Laravel 13, MySQL, Laravel UI, Bootstrap, and Vite

Reported working:
- Login and logout
- Public registration disabled
- Staff roles and module permissions
- Household registration and paginated household list

Roles:
- admin: all modules
- emergency: emergency module
- health: health module
- finance: finance module
- pending: no module access

Existing Gates in AppServiceProvider:
- access-emergency
- access-health
- access-finance
- view-households: admin, emergency, health
- manage-households: admin only

Household fields:
household_no (unique), purok, address, contact_phone (optional).

Household routes:
households.index, households.create, households.store.

Important implementation detail:
resources/js/app.js imports 'bootstrap' to make the existing
account dropdown work.

Current priority:
Create and integrate a polished main dashboard before continuing
with resident registration. Focus on design; additional module
functions can come later.

Dashboard design already prepared:
https://balutakay-dashboard-design-6k2m.humanedepot8.chatgpt.site

That preview contains a Download Laravel files button.
Package name: BIBMS_Dashboard_Design.zip.

The design includes a green sidebar, summary cards, service panels,
household chart, activities panel, and responsive navigation.
Figures and schedules must remain clearly labeled as sample data.

First inspect the actual project files and verify whether the
dashboard package is installed. Preserve working authentication,
permissions, and household features while continuing the work.