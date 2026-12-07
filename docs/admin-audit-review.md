# Admin audit review

This checklist follows the active admin sidebar in `resources/views/admin/layouts/sidebar-menu2.blade.php`. It records code review coverage, not authenticated browser or production testing.

## Reviewed in code

- Dashboard: page visit and recent-activity panel; the panel now reads the separate audit trail.
- Customers: list, search, create, edit, single and bulk activation, and profile activity. The bulk-status action's debug stop was removed. MySQL tests cover bulk deactivation, actor attribution, and old and new status.
- Job Orders: list, create, edit, product removal, Pantaga/Display create and edit, deletion, payment entry, and import. Model and instrumented bulk changes record field changes; creating and importing an order also produces a named event. Import now assigns the newly created customer's ID to the order.
- Forecaster: list, assignment, production quantity changes, cancellation, and removal. Assignment has an explicit event and selected bulk changes use the audit service. Browser testing remains.
- CMS Menu: create, quick update, edit, link changes, active-menu replacement, delete, bulk delete, and restore. Model and instrumented bulk changes cover these operations in code; live end-to-end testing remains.
- Users: profile and activity links now use the separate audit trail; create, edit, activation and role changes use model events. Related branch removals use the audited bulk path. Further page-level testing remains.

## Remaining admin page-level review

- Reports, Daily Leftover, Pages, Banners, Files, News, Settings and Account Management.
- Mailing List, Popup Messages, Products and Categories, Production Branches, Coupons, Gift Certificates, Delivery Rates, Branches, Sales Transactions, Sales Payments, Pending Deletion and Shareable Links.
- Role-specific sidebar variations, imports, exports, file-manager operations, AJAX actions and page-specific validation or failure paths.

Some generic request and model-event logging already exists for these pages, but this checklist does not treat that as proof that every business action has a specific, accurate audit entry or before-and-after values.
