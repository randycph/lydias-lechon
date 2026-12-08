<?php

namespace App\Http\Middleware;

use App\Services\AuditTrail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditRequest
{
    public function handle(Request $request, Closure $next)
    {
        $actorBeforeRequest = auth()->id();
        $actorNameBeforeRequest = auth()->user()?->name;

        if ($request->hasSession() && !$request->session()->has('audit_journey_id')) {
            $request->session()->put('audit_journey_id', (string) Str::uuid());
        }

        $cartRoutes = [
            'cart.add',
            'cart.qty.update',
            'cart.remove',
            'cart.remove_product',
            'cart.front.batch_update',
            'cart.temp_sales',
            'customer-front.customer_login',
        ];
        $trackGuestCart = $request->hasSession()
            && !auth()->check()
            && $request->route()
            && in_array($request->route()->getName(), $cartRoutes, true);
        $cartBefore = $trackGuestCart ? $this->cartSnapshot($request) : null;

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $route = $request->route();
            $action = $route ? $route->getActionName() : 'unknown action';
            app(AuditTrail::class)->record('request_exception', 'request failed for ' . $action, [
                'response_status' => method_exists($exception, 'getStatusCode')
                    ? $exception->getStatusCode()
                    : 500,
            ]);

            throw $exception;
        }

        $authenticatedUser = auth()->user();
        if (!$actorBeforeRequest && $authenticatedUser) {
            app(AuditTrail::class)->claimCurrentJourney();
            app(AuditTrail::class)->record(
                'actor_authenticated',
                'authenticated as ' . ($authenticatedUser->name ?: $authenticatedUser->email),
                [
                    'subject_type' => \App\Models\User::class,
                    'subject_id' => (string) $authenticatedUser->getAuthIdentifier(),
                    'reference' => (string) $authenticatedUser->getAuthIdentifier(),
                ]
            );
        }

        $rotateAuditJourney = false;
        if ($actorBeforeRequest && !$authenticatedUser) {
            app(AuditTrail::class)->record(
                'actor_signed_out',
                'signed out from the account',
                [
                    'actor_id' => $actorBeforeRequest,
                    'actor_name' => $actorNameBeforeRequest ?: 'User #' . $actorBeforeRequest,
                    'session_owner_id' => $actorBeforeRequest,
                    'subject_type' => \App\Models\User::class,
                    'subject_id' => (string) $actorBeforeRequest,
                    'reference' => (string) $actorBeforeRequest,
                ]
            );
            $rotateAuditJourney = true;
        }

        if ($trackGuestCart) {
            $cartAfter = $this->cartSnapshot($request);
            if ($cartBefore !== $cartAfter) {
                app(AuditTrail::class)->record('cart_changed', 'updated the guest shopping cart', [
                    'old_values' => json_encode($cartBefore, JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode($cartAfter, JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }
        }
        $isPage = $request->isMethod('GET')
            && !$request->is('api/*')
            && !$request->expectsJson()
            && !$request->ajax();
        $isAction = !$isPage && !$request->isMethod('HEAD');

        if (($isPage || $isAction) && !$request->routeIs(
            'audit.report.action',
            'audit.interaction',
            'audit.storefront.interaction'
        )) {
            $route = $request->route();
            $action = $route ? $route->getActionName() : 'unknown action';
            $validationFields = $this->validationErrorFields($request, $response);

            if ($response->getStatusCode() >= 400 || $validationFields) {
                $rejection = [
                    'response_status' => $response->getStatusCode(),
                ];
                if ($validationFields) {
                    $rejection['new_values'] = json_encode([
                        'validation_error_fields' => $validationFields,
                    ], JSON_INVALID_UTF8_SUBSTITUTE);
                }

                app(AuditTrail::class)->record(
                    'request_rejected',
                    $validationFields
                        ? 'request validation failed for ' . $action
                        : 'request was rejected by ' . $action,
                    $rejection
                );
            }

            $description = $isPage
                ? 'visited ' . app(AuditTrail::class)->safeUrl($request)
                : 'requested ' . $action;

            $data = ['response_status' => $response->getStatusCode()];
            $filters = $isPage ? $this->reportDateFilters($request) : [];
            if ($filters) {
                $data['new_values'] = json_encode(['report_date_filters' => $filters]);
            }

            app(AuditTrail::class)->record($isPage ? 'page_visit' : 'request', $description, $data);
        }

        if ($rotateAuditJourney && $request->hasSession()) {
            $request->session()->put('audit_journey_id', (string) Str::uuid());
        }

        return $response;
    }

    private function reportDateFilters(Request $request): array
    {
        if (!$request->routeIs('admin.report.*', 'report.coupon.list')) {
            return [];
        }

        $filters = [];
        foreach (['startdate', 'enddate', 'start_date', 'end_date', 'date_from', 'date_to'] as $key) {
            $value = $request->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $filters[$key] = $value;
            }
        }

        return $filters;
    }

    private function cartSnapshot(Request $request): array
    {
        $snapshot = [];
        foreach ($request->session()->get('cart', []) as $item) {
            $snapshot[] = [
                'product_id' => data_get($item, 'product_id'),
                'quantity' => data_get($item, 'qty'),
                'price' => data_get($item, 'price'),
                'paella' => data_get($item, 'paella'),
            ];
        }

        return $snapshot;
    }

    private function validationErrorFields(Request $request, $response): array
    {
        $fields = [];

        if ($request->hasSession() && !$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            $errors = $request->session()->get('errors');
            if (is_object($errors) && method_exists($errors, 'getBag')) {
                $errors = $errors->getBag('default');
            }

            if (is_object($errors) && method_exists($errors, 'keys')) {
                $fields = $errors->keys();
            } elseif (is_array($errors)) {
                $fields = array_keys($errors);
            }
        }

        if (!$fields && method_exists($response, 'getData')) {
            $body = $response->getData(true);
            if (is_array($body) && isset($body['errors']) && is_array($body['errors'])) {
                $fields = array_keys($body['errors']);
            }
        }

        $fields = array_filter($fields, 'is_string');
        sort($fields);

        return array_values(array_unique($fields));
    }
}
