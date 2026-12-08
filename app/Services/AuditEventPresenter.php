<?php

namespace App\Services;

use App\EcommerceModel\JobOrder;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesPayment;
use App\Models\AuditEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

class AuditEventPresenter
{
    public function present(AuditEvent $event): AuditEvent
    {
        $event->setAttribute('display_action', $this->readableAction($event));
        $event->setAttribute('display_summary', $this->readableSummary($event));
        $event->setAttribute('display_page', $this->readablePage($event));
        $event->setAttribute('display_result', $this->readableResult($event->response_status));
        $event->setAttribute('display_old_values', $this->readableValues($event->old_values));
        $event->setAttribute('display_new_values', $this->readableValues($event->new_values));

        return $event;
    }

    private function readableAction(AuditEvent $event): string
    {
        $knownActions = [
            'page_visit' => 'Page visited',
            'request' => 'Action attempted',
            'request_rejected' => 'Request rejected',
            'request_exception' => 'Action error',
            'cart_changed' => 'Shopping cart changed',
            'payment_confirmed' => 'Payment confirmed',
            'payment_disapproved' => 'Payment rejected',
            'payment_added' => 'Payment added',
            'customer_payment_submitted' => 'Payment submitted',
            'order_confirmed' => 'Order confirmed',
            'delivery_fee_updated' => 'Delivery fee changed',
            'sales_delivery_branch_updated' => 'Delivery branch changed',
            'sales_delivery_details_updated' => 'Delivery details changed',
            'sales_soft_deleted' => 'Transaction marked for deletion',
            'sales_action_unavailable' => 'Unavailable action attempted',
        ];

        if (isset($knownActions[$event->event_type])) {
            return $knownActions[$event->event_type];
        }

        if (Str::startsWith($event->event_type, 'model_')) {
            $change = Str::after($event->event_type, 'model_');
            return Str::ucfirst($change) . ' ' . $this->subjectLabel($event->subject_type);
        }

        if (Str::startsWith($event->event_type, 'table_')) {
            $change = Str::after($event->event_type, 'table_');
            return Str::ucfirst($change) . ' record';
        }

        return Str::headline(str_replace(['.', '-', '_'], ' ', $event->event_type));
    }

    private function readableSummary(AuditEvent $event): string
    {
        if (in_array($event->event_type, ['request', 'request_rejected', 'request_exception'], true)) {
            $action = $this->readableRouteAction($event->route_name, $event->description);

            if ($event->event_type === 'request_rejected') {
                return 'The attempt to ' . $action . ' was rejected.';
            }

            if ($event->event_type === 'request_exception') {
                return 'An error occurred while trying to ' . $action . '.';
            }

            return 'Attempted to ' . $action . '.';
        }

        if ($event->event_type === 'page_visit') {
            return 'Visited ' . $this->readablePage($event) . '.';
        }

        return $this->replaceTechnicalNames($event->description);
    }

    private function readableRouteAction(?string $routeName, string $description): string
    {
        $knownActions = [
            'payment.add.store' => 'add a payment',
            'approve_payment' => 'confirm a payment',
            'disapprove_payment' => 'reject a payment',
            'sales.confirm.order' => 'confirm an order',
            'sales-transaction.quick_update' => 'update a transaction',
            'sales-transaction.update' => 'update transaction or payment details',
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

        $method = Str::afterLast($description, '@');
        $method = Str::before($method, ' request');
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

        if ($routeName) {
            return strtolower(Str::headline(str_replace(['.', '-', '_'], ' ', $routeName)));
        }

        return 'complete the requested action';
    }

    private function readablePage(AuditEvent $event): string
    {
        $knownPages = [
            'dashboard' => 'Dashboard',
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

        if ($event->route_name === 'audit.interaction' && $event->reference) {
            return $knownPages[$event->reference]
                ?? Str::headline(str_replace(['.', '-', '_'], ' ', $event->reference));
        }

        if ($event->route_name && isset($knownPages[$event->route_name])) {
            return $knownPages[$event->route_name];
        }

        if ($event->route_name) {
            return Str::headline(str_replace(['.', '-', '_'], ' ', $event->route_name));
        }

        return $event->url ?: 'a page';
    }

    private function readableResult(?int $status): ?string
    {
        if (!$status) {
            return null;
        }

        $labels = [
            200 => 'Response completed',
            201 => 'Record created',
            202 => 'Request accepted',
            204 => 'Response completed',
            301 => 'Redirected',
            302 => 'Redirected',
            303 => 'Redirected',
            400 => 'Invalid request',
            401 => 'Sign-in required',
            403 => 'Access denied',
            404 => 'Page or record not found',
            422 => 'Input needs correction',
            429 => 'Too many requests',
            500 => 'Server error',
            501 => 'Action not available',
        ];

        return $labels[$status] ?? 'Response received';
    }

    private function readableValues(?string $json): array
    {
        if (!$json) {
            return [];
        }

        $values = json_decode($json, true);
        if (!is_array($values)) {
            return ['Details' => $json];
        }

        return $this->flattenValues($values);
    }

    private function flattenValues(array $values, string $parent = ''): array
    {
        $labels = [
            'sales_header_id' => 'Sales transaction ID',
            'sales_detail_id' => 'Sales item ID',
            'sales_number' => 'Sales order number',
            'order_number' => 'Sales order number',
            'jo_number' => 'Job order number',
            'customer_name' => 'Customer name',
            'payment_type' => 'Payment method',
            'amount' => 'Amount',
            'status' => 'Status',
            'payment_status' => 'Payment status',
            'delivery_status' => 'Delivery status',
            'delivery_branch' => 'Delivery branch',
            'delivery_fee_amount' => 'Delivery fee',
            'gross_amount' => 'Order subtotal',
            'net_amount' => 'Order total',
            'receipt_number' => 'Receipt number',
            'payment_date' => 'Payment date',
            'file_url' => 'Attachment',
            'deleted_at' => 'Deleted at',
            'is_active' => 'Account active',
            'isConfirm' => 'Order confirmed',
            'result' => 'Result',
        ];
        $readable = [];

        foreach ($values as $key => $value) {
            $label = $labels[$key] ?? Str::headline(str_replace('_', ' ', (string) $key));
            $path = $parent ? $parent . ' / ' . $label : $label;

            if (is_array($value)) {
                if (array_is_list($value)) {
                    foreach ($value as $index => $item) {
                        if (is_array($item)) {
                            $readable += $this->flattenValues($item, $path . ' ' . ($index + 1));
                        } else {
                            $readable[$path . ' ' . ($index + 1)] = $this->readableValue($item, (string) $key);
                        }
                    }
                } else {
                    $readable += $this->flattenValues($value, $path);
                }

                continue;
            }

            $readable[$path] = $this->readableValue($value, (string) $key);
        }

        return $readable;
    }

    private function readableValue($value, string $key): string
    {
        if ($value === null || $value === '') {
            return 'Not set';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_string($value) && preg_match('/(^date|_date$|_at$|time$)/i', $key)) {
            try {
                $date = Carbon::parse($value);
                return preg_match('/_at$|time$/i', $key)
                    ? $date->format('M d, Y h:i:s A')
                    : $date->format('M d, Y');
            } catch (\Throwable $exception) {
                // Keep the original value when it is not a valid date.
            }
        }

        return (string) $value;
    }

    private function subjectLabel(?string $subjectType): string
    {
        $labels = [
            SalesHeader::class => 'transaction',
            SalesDetail::class => 'transaction item',
            SalesPayment::class => 'payment',
            JobOrder::class => 'job order',
            User::class => 'user',
        ];

        if ($subjectType && isset($labels[$subjectType])) {
            return $labels[$subjectType];
        }

        return $subjectType ? strtolower(Str::headline(class_basename($subjectType))) : 'record';
    }

    private function replaceTechnicalNames(string $description): string
    {
        return str_replace([
            'SalesHeader',
            'SalesDetail',
            'SalesPayment',
            'JobOrder',
            'ecommerce_sales_headers',
            'ecommerce_sales_details',
            'ecommerce_sales_payments',
        ], [
            'sales transaction',
            'sales item',
            'payment',
            'job order',
            'sales transactions',
            'sales items',
            'payments',
        ], $description);
    }
}
