<?php

namespace App\Services;

use App\EcommerceModel\JobOrder;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesPayment;
use App\Models\ActivityLog;
use App\Models\AuditEvent;
use App\Models\Rolepermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditTrail
{
    private const PAGE_VISIT_COOLDOWN_SECONDS = 60;

    public function record(string $type, string $description, array $data = []): void
    {
        $request = app()->bound('request') ? request() : null;
        if (app()->runningInConsole() && (!$request || !$request->hasSession())) {
            $request = null;
        }
        $user = Auth::user();
        $sessionId = $request && $request->hasSession()
            ? $request->session()->get('audit_journey_id')
            : null;
        $routeName = $request && $request->route() ? $request->route()->getName() : null;
        $url = $request ? $this->safeUrl($request) : null;

        if ($type === 'page_visit'
            && $request
            && $this->hasRecentPageVisit($user, $sessionId, $routeName, $url)) {
            return;
        }

        AuditEvent::create(array_merge([
            'occurred_at' => now(),
            'actor_id' => $user ? $user->getAuthIdentifier() : null,
            'actor_name' => $user ? ($user->name ?: $user->email) : $this->anonymousActor($request),
            'session_owner_id' => $user ? $user->getAuthIdentifier() : null,
            'session_id' => $sessionId,
            'event_type' => $type,
            'description' => $description,
            'route_name' => $routeName,
            'http_method' => $request ? $request->method() : null,
            'url' => $url,
            'ip_address' => $request ? $request->ip() : null,
        ], $data));
    }

    private function hasRecentPageVisit($user, ?string $sessionId, ?string $routeName, ?string $url): bool
    {
        if (!$url || (!$user && !$sessionId)) {
            return false;
        }

        return AuditEvent::query()
            ->where('event_type', 'page_visit')
            ->where('url', $url)
            ->when($routeName, function ($query) use ($routeName) {
                $query->where('route_name', $routeName);
            }, function ($query) {
                $query->whereNull('route_name');
            })
            ->where('occurred_at', '>=', now()->subSeconds(self::PAGE_VISIT_COOLDOWN_SECONDS))
            ->where(function ($query) use ($user, $sessionId) {
                if ($user) {
                    $query->where('actor_id', $user->getAuthIdentifier());
                }

                if ($sessionId) {
                    if ($user) {
                        $query->orWhere('session_id', $sessionId);
                    } else {
                        $query->where('session_id', $sessionId);
                    }
                }
            })
            ->exists();
    }

    public function modelChanged(string $event, Model $model): void
    {
        if ($model instanceof AuditEvent || $model instanceof ActivityLog) {
            return;
        }

        $old = [];
        $new = [];

        if ($event === 'updated') {
            foreach ($model->getChanges() as $key => $value) {
                if ($key === 'updated_at') {
                    continue;
                }
                $old[$key] = $model->getRawOriginal($key);
                $new[$key] = $value;
            }
            if (!$new) {
                return;
            }
        } elseif ($event === 'created' || $event === 'restored') {
            $new = $model->getAttributes();
        } else {
            $old = $model->getAttributes();
        }

        $old = $this->redact($old);
        $new = $this->redact($new);
        $reference = $this->referenceFor($model);
        $description = $this->describeChange($event, $model, $reference, $new);

        $this->record('model_' . $event, $description, [
            'subject_type' => get_class($model),
            'subject_id' => (string) $model->getKey(),
            'reference' => (string) $reference,
            'old_values' => $old ? json_encode($old, JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'new_values' => $new ? json_encode($new, JSON_INVALID_UTF8_SUBSTITUTE) : null,
        ]);
    }

    public function recordPaymentSignal(SalesPayment $payment, string $signal): void
    {
        $reference = $this->referenceFor($payment);
        $this->record('payment_signal',
            'received Maya ' . $signal . ' signal for payment #' . $payment->id
                . ' on transaction #' . $reference,
            [
                'subject_type' => SalesPayment::class,
                'subject_id' => (string) $payment->id,
                'reference' => (string) $reference,
            ]
        );
    }

    public function updateWhere(Builder $query, array $values): int
    {
        return $this->changeWhere($query, 'update', $values);
    }

    public function restoreWhere(Builder $query): int
    {
        $model = $query->getModel();

        return $model->getConnection()->transaction(function () use ($query, $model) {
            $before = (clone $query)->withTrashed()->whereNotNull($model->getQualifiedDeletedAtColumn())
                ->lockForUpdate()->get();
            $affected = $query->restore();

            foreach ($before as $original) {
                $reference = $this->referenceFor($original);
                $this->record('model_restored', 'restored ' . Str::headline(class_basename($original)) . ' #' . $reference, [
                    'subject_type' => get_class($original),
                    'subject_id' => (string) $original->getKey(),
                    'reference' => (string) $reference,
                    'old_values' => json_encode(['deleted_at' => $original->getAttribute('deleted_at')]),
                    'new_values' => json_encode(['deleted_at' => null]),
                ]);
            }

            return $affected;
        });
    }

    public function changeRelation(\Illuminate\Database\Eloquent\Relations\BelongsToMany $relation, string $action, $ids = null)
    {
        $parent = $relation->getParent();

        return $parent->getConnection()->transaction(function () use ($relation, $action, $ids, $parent) {
            $before = $relation->allRelatedIds()->map(function ($id) {
                return (string) $id;
            })->sort()->values()->all();
            if ($action === 'detach') {
                $result = $relation->detach($ids);
            } elseif ($action === 'attach') {
                $result = $relation->attach($ids);
            } else {
                $result = $relation->sync($ids);
            }
            $after = $relation->allRelatedIds()->map(function ($id) {
                return (string) $id;
            })->sort()->values()->all();

            if ($before !== $after) {
                $reference = $this->referenceFor($parent);
                $this->record('relation_updated', 'updated ' . Str::headline($relation->getTable()) . ' for '
                    . Str::headline(class_basename($parent)) . ' #' . $reference, [
                        'subject_type' => get_class($parent),
                        'subject_id' => (string) $parent->getKey(),
                        'reference' => (string) $reference,
                        'old_values' => json_encode(['related_ids' => $before]),
                        'new_values' => json_encode(['related_ids' => $after]),
                    ]
                );
            }

            return $result;
        });
    }

    public function deleteWhere(Builder $query): int
    {
        return $this->changeWhere($query, 'delete');
    }

    public function forceDeleteWhere(Builder $query): int
    {
        return $this->changeWhere($query, 'force_delete');
    }

    private function changeWhere(Builder $query, string $action, array $values = []): int
    {
        $model = $query->getModel();
        $connection = $model->getConnection();

        return $connection->transaction(function () use ($query, $action, $values, $model) {
            $snapshot = clone $query;
            if ($action === 'force_delete') {
                $snapshot->withoutGlobalScopes();
            }
            $before = $snapshot->lockForUpdate()->get();

            if ($action === 'update') {
                $affected = $query->update($values);
            } elseif ($action === 'force_delete') {
                $affected = $query->forceDelete();
            } else {
                $affected = $query->delete();
            }

            if ($affected === 0 || $before->isEmpty()) {
                return $affected;
            }

            $after = $model->newQueryWithoutScopes()
                ->whereIn($model->getQualifiedKeyName(), $before->modelKeys())
                ->get()
                ->keyBy($model->getKeyName());

            foreach ($before as $original) {
                $current = $after->get($original->getKey());
                $this->recordBulkChange($action, $original, $current);
            }

            return $affected;
        });
    }

    private function recordBulkChange(string $action, Model $original, ?Model $current): void
    {
        $old = $original->getAttributes();
        $new = $current ? $current->getAttributes() : [];

        if ($action === 'update') {
            $changed = [];
            foreach ($new as $key => $value) {
                if ($key !== 'updated_at' && ($old[$key] ?? null) !== $value) {
                    $changed[] = $key;
                }
            }
            if (!$changed) {
                return;
            }
            $old = array_intersect_key($old, array_flip($changed));
            $new = array_intersect_key($new, array_flip($changed));
        } else {
            $new = [];
        }

        $reference = $this->referenceFor($original);
        $event = $action === 'update' ? 'updated' : 'deleted';
        $description = $this->describeChange($event, $original, $reference, $new);
        $this->record('model_' . $event, $description, [
                'subject_type' => get_class($original),
                'subject_id' => (string) $original->getKey(),
                'reference' => (string) $reference,
                'old_values' => json_encode($this->redact($old), JSON_INVALID_UTF8_SUBSTITUTE),
                'new_values' => $new ? json_encode($this->redact($new), JSON_INVALID_UTF8_SUBSTITUTE) : null,
            ]
        );
    }

    public function insertTable(\Illuminate\Database\Query\Builder $query, array $values, ?string $reference = null): bool
    {
        return $query->getConnection()->transaction(function () use ($query, $values, $reference) {
            $inserted = $query->insert($values);
            if ($inserted) {
                $this->record('table_created', 'created ' . Str::headline($query->from), [
                    'subject_type' => $query->from,
                    'reference' => $reference,
                    'new_values' => json_encode($this->redact($values), JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }

            return $inserted;
        });
    }

    public function updateTable(\Illuminate\Database\Query\Builder $query, array $values): int
    {
        return $this->changeTable($query, 'update', $values);
    }

    public function deleteTable(\Illuminate\Database\Query\Builder $query): int
    {
        return $this->changeTable($query, 'delete');
    }

    private function changeTable(\Illuminate\Database\Query\Builder $query, string $action, array $values = []): int
    {
        return $query->getConnection()->transaction(function () use ($query, $action, $values) {
            $before = (clone $query)->lockForUpdate()->get();
            $affected = $action === 'update' ? $query->update($values) : $query->delete();
            if ($affected === 0 || $before->isEmpty()) {
                return $affected;
            }

            $after = $query->getConnection()->table($query->from)
                ->whereIn('id', $before->pluck('id'))
                ->get()
                ->keyBy('id');

            foreach ($before as $row) {
                $old = (array) $row;
                $new = isset($after[$row->id]) ? (array) $after[$row->id] : [];
                if ($action === 'update') {
                    $new = array_filter($new, function ($value, $key) use ($old) {
                        return $key !== 'updated_at' && ($old[$key] ?? null) !== $value;
                    }, ARRAY_FILTER_USE_BOTH);
                    if (!$new) {
                        continue;
                    }
                    $old = array_intersect_key($old, $new);
                } else {
                    $new = [];
                }

                $this->record('table_' . ($action === 'update' ? 'updated' : 'deleted'),
                    ($action === 'update' ? 'updated ' : 'deleted ') . Str::headline($query->from) . ' #' . $row->id,
                    [
                        'subject_type' => $query->from,
                        'subject_id' => (string) $row->id,
                        'reference' => (string) $row->id,
                        'old_values' => json_encode($this->redact($old), JSON_INVALID_UTF8_SUBSTITUTE),
                        'new_values' => $new ? json_encode($this->redact($new), JSON_INVALID_UTF8_SUBSTITUTE) : null,
                    ]
                );
            }

            return $affected;
        });
    }

    public function safeUrl(\Illuminate\Http\Request $request): string
    {
        $url = $request->url();
        $route = $request->route();
        if (!$route) {
            return $url;
        }

        foreach ($route->parameters() as $key => $value) {
            $isPaymentReceipt = $request->routeIs('paymaya.payment.check') && $key === 'id';
            if (is_scalar($value)
                && ($isPaymentReceipt || preg_match('/token|secret|password|signature/i', $key))) {
                $url = str_replace([(string) $value, rawurlencode((string) $value)], '[REDACTED]', $url);
            }
        }

        return $url;
    }

    private function anonymousActor($request): string
    {
        if (!$request) {
            return 'System';
        }

        $route = $request->route();
        $webhookRoutes = [
            'paymaya-success_wh',
            'paymaya-failure_wh',
            'paymaya-expired_wh',
            'webhook_receive',
            'paymaya-checkout_success',
            'paymaya-checkout_failure',
            'paymaya-checkout_dropout',
        ];

        if ($route && in_array($route->getName(), $webhookRoutes, true)) {
            return 'Payment callback (unverified)';
        }

        if ($request->is('api/*')) {
            return 'API client';
        }

        return 'Guest';
    }

    private function referenceFor(Model $model)
    {
        $reference = $model->getAttribute('order_number')
            ?: $model->getAttribute('sales_number')
            ?: $model->getAttribute('jo_number');

        if (!$reference && $model instanceof SalesPayment && $model->getAttribute('sales_header_id')) {
            $reference = $model->sales()->value('order_number');
        }

        return $reference ?: $model->getKey();
    }

    private function describeChange(string $event, Model $model, $reference, array $new): string
    {
        if ($model instanceof JobOrder) {
            $jobNumber = $model->getAttribute('jo_number') ?: $model->getKey();
            $description = $event . ' job order #' . $jobNumber;
            if ($model->getAttribute('sales_number')) {
                $description .= ' for transaction #' . $model->getAttribute('sales_number');
            }

            return $description;
        }

        if ($model instanceof Rolepermission && array_key_exists('isAllowed', $new)) {
            $action = $new['isAllowed'] ? 'granted' : 'revoked';
            return $action . ' permission #' . $model->getAttribute('permission_id')
                . ' for role #' . $model->getAttribute('role_id');
        }

        if ($model instanceof SalesHeader && $event === 'updated' && array_key_exists('status', $new)) {
            return 'changed transaction #' . $reference . ' status to ' . $new['status'];
        }

        if ($model instanceof User) {
            $subject = $model->getAttribute('user_type') === 'customer' ? 'customer' : 'user';
            $name = $model->getAttribute('name') ?: '#' . $reference;

            if ($event === 'updated' && array_key_exists('is_active', $new)) {
                $action = $new['is_active'] ? 'activated' : 'deactivated';
                return $action . ' ' . $subject . ' ' . $name . ' (#' . $reference . ')';
            }

            if ($event === 'updated' && array_key_exists('role_id', $new)) {
                return 'changed the role for ' . $subject . ' ' . $name . ' (#' . $reference . ')';
            }

            return $event . ' ' . $subject . ' ' . $name . ' (#' . $reference . ')';
        }

        if ($model instanceof SalesPayment && array_key_exists('status', $new)) {
            $paymentType = $model->getAttribute('payment_type') ?: 'payment';
            return $event . ' ' . $paymentType . ' payment for transaction #' . $reference
                . ' with status ' . $new['status'];
        }

        $label = Str::headline(class_basename($model));
        $name = $model->getAttribute('name') ?: $model->getAttribute('title');
        if ($name) {
            return $event . ' ' . $label . ' ' . $name . ' (#' . $reference . ')';
        }

        return $event . ' ' . $label . ' #' . $reference;
    }

    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (preg_match('/password|token|secret|api.?key|signature|cc_no|card.?number|cvv|cvc|security_answer|response_code|paymentresponse|(^|_)(otp|pin)($|_)/i', $key)) {
                $values[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $values[$key] = $this->redact($value);
            } elseif (is_string($value) && (str_starts_with(trim($value), '{') || str_starts_with(trim($value), '['))) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $values[$key] = $this->redact($decoded);
                }
            }
        }

        return $values;
    }
}
