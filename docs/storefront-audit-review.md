# Storefront audit review

This checklist records code coverage for the public storefront paths reviewed so far. It is not a claim of authenticated browser, payment-provider, or production verification.

## Implemented in code

- Storefront GET page visits and non-page requests use the separate audit trail. Safe URLs omit query strings and other request payloads.
- Browser-reported storefront control clicks and form submissions record a page route and control label. Form values, passwords, and payment credentials are not sent. Browser events represent attempted interactions and can be lost if the request fails.
- Guest cart mutations record product, quantity, price, and paella selections before and after the cart change. Saving an order captures the guest session cart clearing; signed-in database cart changes retain their model audit events.
- Successful storefront login links the guest journey to the user. A guest-only account sign-in is recorded as rejected and does not link the journey or create successful login/logout events.
- New and edited storefront orders receive a named event with order number, amounts, payment status, delivery type, and forecast date. Field-level model changes remain separately available for before-and-after values.
- IPAY and Paymaya checkout initiation receive named pending-payment events. Paymaya payment confirmation records the provider as the actor and captures the prior and resulting payment status and amount.
- Maya failure and cancellation return or webhook signals are recorded separately from payment status changes. A signal does not itself prove a settled or refunded payment.

## Still to review

- Walk the remaining public routes and page-specific JavaScript controls, including custom AJAX, cart quantity controls, checkout validation and recovery.
- Trace every payment provider callback, including IPAY completion/cancellation and Maya expiry/dropout callbacks, and make sure each status transition has an accurate actor and old/new values.
- Review order cancellation, customer account creation, password recovery, saved addresses, and post-order edits in their full request paths.
- Confirm that every relevant page uses the shared storefront layout containing the interaction tracker.
- Perform the browser and provider verification later, as requested. Current interaction logging is best effort; server-side business events remain the source of truth for completed operations.
