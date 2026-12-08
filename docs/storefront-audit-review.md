# Storefront audit review

This checklist records code coverage for the public storefront paths reviewed so far. It is not a claim of authenticated browser, payment-provider, or production verification.

## Implemented in code

- Storefront GET page visits and non-page requests use the separate audit trail. Safe URLs omit query strings and other request payloads.
- Browser-reported storefront control clicks and form submissions record a page route and control label. Form values, passwords, and payment credentials are not sent. Browser events represent attempted interactions and can be lost if the request fails.
- The shared interaction tracker is included in both the public storefront layout and the separate kiosk layout.
- Guest cart mutations record product, quantity, price, and paella selections before and after the cart change. Saving an order captures the guest session cart clearing; signed-in database cart changes retain their model audit events.
- When a guest authenticates, prior guest audit events in that journey are linked to the account while retaining their original `Guest` actor. Sign-out is attributed to the account and starts a fresh guest journey so later activity is not assigned to the signed-out account. A guest-only account sign-in is recorded as rejected and does not link the journey.
- New and edited storefront orders receive a named event with order number, amounts, payment status, delivery type, and forecast date. Field-level model changes remain separately available for before-and-after values.
- IPAY and both standard/test Paymaya checkout paths receive named payment events. Their API lookups record success, non-success provider statuses, HTTP failures, and exceptions with payment references and local status context; raw provider response bodies are not copied into logs. Success captures the prior and resulting payment status and amount.
- The authenticated Paymaya status-check endpoint records who initiated the check and the provider statuses or HTTP failure, without copying provider response bodies into the audit event. Its receipt identifier is redacted from the request URL stored in audit events.
- Maya failure, cancellation, expiry, checkout, non-success, and unmatched callbacks are recorded separately from payment status changes. Callback events retain payload field names and match outcome without payload values. Callback signatures are not verified by the reviewed handlers; the audit identifies these as unverified callback reports. The payment lookup against the Maya API disables TLS verification and is labeled accordingly.
- The Paynamics notification records missing payloads, invalid signatures, processing errors, unmatched orders, and verified provider success/failure outcomes. Verified success records the refreshed order before-and-after status fields. It updates the order `status` field to `PAID`; the handler does not update the separate `payment_status` field, which needs business-owner review.
- IPAY completion and cancellation returns receive explicit events. The return routes do not validate a signed provider response, so their events are labeled unverified even though the existing handler changes the payment status.
- Customer order cancellation receives a named event and preserves the actual prior and resulting status. Related model changes remain available for before-and-after review.
- Both wired customer registration flows create named account events. Signed-in profile, contact, address, and password changes have readable action events alongside the redacted model diffs; initiating an order edit is also named.
- Password reset link submissions on the active `/forgot-password` and `/lydia-forgot-password` routes record submitted or failed outcomes linked to the account; completed password resets receive a separate event. Reset events identify the account but never record the email address, password, or reset token.

## Still to review

- Walk the remaining public routes and page-specific JavaScript controls, including custom AJAX, cart quantity controls, checkout validation and recovery.
- Verify provider callback signatures, reconcile Paynamics order and payment status fields, and check external payment outcomes in a controlled provider test later.
- Review the `webhook_receive` route contract with the payment provider. Until its payload and signature contract are confirmed, the endpoint records an unavailable callback with field names only and returns HTTP 501 without changing payment data.
- The legacy customer controller's no-op forgot-password handler is shadowed by the later active `POST /forgot-password` route to `EcommerceFrontController::sendResetLinkEmail`; route-list inspection confirms the active route. The reset email submission now has explicit audit outcomes.
- Review post-order edit completion, since its item replacement is represented through model diffs and the final order update event, but has not been exercised through the full storefront flow.
- Review route-rendered views outside the two instrumented layouts; older or standalone views may only have server request and model-event coverage.
- Perform the browser and provider verification later, as requested. Current interaction logging is best effort; server-side business events remain the source of truth for completed operations.
