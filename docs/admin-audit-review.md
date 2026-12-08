# Admin audit review

This checklist follows the active admin sidebar in `resources/views/admin/layouts/sidebar-menu2.blade.php`. It records code review coverage, not authenticated browser or production testing.

The admin layout includes `sidebar-menu2` for all current admin pages. Older staff, branch, forecaster, dispatcher and customer sidebar includes are commented out in the shared sidebar; they are not active layout variants in the current code path.

The shared admin and report layouts record browser-reported control clicks and form submissions without form values. These entries record attempts, not successful outcomes; delivery can be lost if the browser cannot send the audit request. Server request entries and model or explicit action entries remain separate. Report visits record a limited set of date filters; other query parameters are not copied into audit entries.

## Reviewed in code

- Dashboard: page visit and recent-activity panel; the panel now reads the separate audit trail.
- Reports: report page requests and browser-reported control clicks and form submissions are recorded. The shared report layout also records DataTables Copy, CSV, Excel, PDF and Print button clicks as export actions. These are attempts, not evidence that a file was produced, downloaded, printed or delivered; delivery can fail if the audit request cannot be sent.
- Customers: list, search, create, edit, single and bulk activation, and profile activity. The bulk-status action's debug stop was removed. MySQL tests cover bulk deactivation, actor attribution, and old and new status.
- Job Orders: list, create, edit, product removal, Pantaga/Display create and edit, deletion, payment entry, and import. Model and instrumented bulk changes record field changes; imported orders and successful/failed import runs produce named events. Import now assigns the newly created customer's ID to the order.
- Forecaster: list, assignment, production quantity changes, cancellation, and removal. Assignment, forecast quantity edits, forecast cancellation/removal, and bulk job-order cancellation have named events with before-and-after values where the row is changed. Browser testing remains.
- CMS Menu: create, quick update, edit, link changes, active-menu replacement, delete, bulk delete, and restore. Model and instrumented bulk changes cover these operations in code; live end-to-end testing remains.
- Users: profile and activity links now use the separate audit trail; create, edit, activation and role changes use model events. User creation has a named event, and activation-email submission failure is recorded separately. Related branch removals use the audited bulk path. Further page-level testing remains.
- Daily Leftover: list, add, edit and print paths were traced. Editing replaces rows; permanent bulk deletions now record the prior rows before replacements are created.
- Pages, Banners and News: create, edit, publish, delete and restore paths use model or audited bulk events. File paths are captured when reflected in a model; individual media operations outside the file manager still need direct verification.
- Files: the file manager's upload, delete, rename, move, folder, crop and resize completion events now create audit entries. The vendor emits these events after invoking its storage operations; they are recorded as reports from the file manager, not independent proof of the resulting file contents.
- Branches: create, edit, delete and restore were traced. Replacement of branch contact numbers now records the old and new list in the same database transaction.
- Sales Transactions and Payments: create/edit, status, confirm, cancellation, deletion, restore, payment creation and approval paths were traced. Confirmation, cancellation, delivery status/fee, manual/customer payment submission, payment disapproval, and sales deletion actions have named events alongside record changes. Maya failure and cancellation return signals are recorded separately from payment status, and unverified callbacks are labeled. Payment gateway and external delivery behavior have not been verified end to end.
- Settings and Account Management: website and account settings, roles, permissions, and access-right writes use model or audited bulk events. Admin profile/avatar, email and password changes now have named events; before-and-after model diffs retain redaction. Permission grants and revocations identify the role and permission. Full UI and permission-path testing remains.
- Mailing List: subscriber, group, membership, campaign and history writes were traced. A named event records each delivery submitted by an admin; the worker's model event records a later sent-flag change. Submission and the flag do not prove recipient delivery.
- Products and Categories: create, edit, status, delete and restore writes were traced. Product tags removed through a bulk permanent delete now retain their old values. Temporary product image uploads and cleanup now receive explicit events; stored product photos still have model audit events. Media storage still needs a live check.
- Popup Messages, Production Branches, Coupons, Gift Certificates, Delivery Rates and Shareable Links: controller write paths were traced to model events or audited bulk/query-builder operations. Gift-certificate imports record imported counts and rejected validation attempts; CSV export requests have a separate entry. Delivery location export requests now have a named event. Actual file delivery and live page behavior remain unverified.

## Remaining admin page-level review

- Remaining report-specific controls and the page-specific validation, file storage and permission paths in the modules above.
- Remaining page-specific operations and external integration outcomes in Sales Transactions and Payments. The new audit event accurately labels Pending Deletion as a soft delete; the legacy activity log still calls it permanent.
- Sales transaction route gaps found during tracing: `SalesController::change_status` is referenced by a route but is not implemented; `store`, `cancel_product`, `update_delivery_branch`, and `sales_update_note` do not perform their named business actions. These attempts now receive explicit `sales_action_unavailable` events; they are not recorded as completed changes. The delivery branch field submitted by the order-edit form is currently ignored because its update code is commented out; a differing requested branch is logged with `result: not_applied`.
- The admin users resource exposes a DELETE route, but `UserController` has no `destroy` method. A request is logged as a failed route action; no user deletion takes place through that resource endpoint.
- Remaining AJAX actions and page-specific validation or failure paths. Import/export events mark processing or request outcomes; they do not prove the downloaded file reached the user.

Some generic request and model-event logging already exists for these pages, but this checklist does not treat that as proof that every business action has a specific, accurate audit entry or before-and-after values.
