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
            if (!$this->isExcludedCartRead($request)) {
                $route = $request->route();
                $action = $route ? $route->getActionName() : 'unknown action';
                app(AuditTrail::class)->record('request_exception', 'request failed for ' . $action, [
                    'response_status' => method_exists($exception, 'getStatusCode')
                        ? $exception->getStatusCode()
                        : 500,
                ]);
            }

            throw $exception;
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

        if (($isPage || $isAction) && !$this->isExcludedCartRead($request) && !$request->routeIs(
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
                ? 'Visited ' . $this->pageLabel($route, $request)
                : 'Attempted to ' . $this->actionLabel($route, $action);

            $data = ['response_status' => $response->getStatusCode()];
            $filters = $isPage ? $this->reportDateFilters($request) : [];
            if ($filters) {
                $data['new_values'] = json_encode(['report_date_filters' => $filters]);
            }

            app(AuditTrail::class)->record($isPage ? 'page_visit' : 'request', $description, $data);
        }

        return $response;
    }

    private function isExcludedCartRead(Request $request): bool
    {
        return $request->routeIs('cart.get', 'cart.count');
    }

    private function pageLabel($route, Request $request): string
    {
        $routeName = $route ? $route->getName() : null;
        $knownPages = [
            'sales-transaction.index' => 'Sales Transactions',
            'sales-transaction.view' => 'Sales Transaction Details',
            'sales-transaction.driver_sales_transaction' => 'Driver Sales Transactions',
            'admin.report.audit_trail_per_sales' => 'Sales Audit Report',
            'admin.report.audit_trail_per_user' => 'User Audit Report',
            'admin.report.audit_trail_per_module' => 'Module Audit Report',
            'joborders.index' => 'Job Orders',
            'joborders.show' => 'Job Order Details',
            'settings.audit' => 'Audit Activity Report',
        ];

        if ($routeName && isset($knownPages[$routeName])) {
            return $knownPages[$routeName];
        }

        if ($routeName) {
            return Str::headline(str_replace(['.', '-', '_'], ' ', $routeName));
        }

        return app(AuditTrail::class)->safeUrl($request);
    }

    private function actionLabel($route, string $action): string
    {
        $routeName = $route ? $route->getName() : null;
        $knownActions = [
            'payment.add.store' => 'add a payment',
            'approve_payment' => 'confirm a payment',
            'disapprove_payment' => 'reject a payment',
            'sales.confirm.order' => 'confirm an order',
            'sales-transaction.quick_update' => 'update a transaction',
            'sales-transaction.update_all' => 'update transaction details',
            'sales.update_delivery_branch' => 'change the delivery branch',
            'sales-transaction.delivery_status' => 'update delivery status',
            'admin.sales.update_deliveryfee' => 'update the delivery fee',
            'update_dateneeded' => 'update the delivery date',
            'sales-transaction.for_deletion' => 'delete a transaction',
            'sales-transaction.restore' => 'restore a transaction',
        ];

        if ($routeName && isset($knownActions[$routeName])) {
            return $knownActions[$routeName];
        }

        $method = $route && method_exists($route, 'getActionMethod')
            ? $route->getActionMethod()
            : Str::afterLast($action, '@');

        $knownMethods = [
            'approve_payment' => 'confirm a payment',
            'payment_add_store' => 'add a payment',
            'confirm' => 'confirm an order',
            'quick_update' => 'update a transaction',
            'update_all' => 'update transaction details',
            'update_delivery_branch' => 'change the delivery branch',
            'delivery_status' => 'update delivery status',
            'update_delivery_fee' => 'update the delivery fee',
            'update_dateneeded' => 'update the delivery date',
            'for_deletion' => 'delete a transaction',
            'restore' => 'restore a transaction',
            'store' => 'create a record',
            'update' => 'update a record',
            'destroy' => 'delete a record',
        ];

        if (isset($knownMethods[$method])) {
            return $knownMethods[$method];
        }

        $label = Str::headline(str_replace(['.', '-', '_'], ' ', $method));
        return strtolower($label);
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
