<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\EcommerceModel\JobOrder;
use App\EcommerceModel\SalesDetail;
use App\EcommerceModel\SalesHeader;
use App\EcommerceModel\SalesPayment;
use App\Models\AuditEvent;
use App\Models\Permission;
use App\Models\User;
use App\Services\AuditEventPresenter;
use Illuminate\Http\Request;

class AuditTrailController extends Controller
{
    public function __construct()
    {
        Permission::module_init($this, 'audit_logs');
    }

    public function index(Request $request)
    {
        abort_unless($request->user() && $request->user()->has_access_to_audit_logs_module(), 403);

        $search = trim((string) $request->input('search'));
        $related = $search !== '' ? $this->relatedTransactionIdentifiers($search) : [
            'references' => [],
            'subjects' => [],
        ];

        $sessionIds = [];
        if ($search !== '') {
            $matchedSessions = AuditEvent::query();
            $this->applyTransactionSearch($matchedSessions, $search, $related);
            $sessionIds = $matchedSessions->whereNotNull('session_id')
                ->distinct()
                ->pluck('session_id')
                ->all();
        }

        $events = AuditEvent::with('sessionOwner')
            ->when($request->filled('user_id'), function ($query) use ($request) {
                $query->where(function ($query) use ($request) {
                    $query->where('actor_id', $request->user_id)
                        ->orWhere('session_owner_id', $request->user_id);
                });
            })
            ->when($search !== '', function ($query) use ($search, $related, $sessionIds) {
                $query->where(function ($searchQuery) use ($search, $related, $sessionIds) {
                    $this->applyTransactionSearch($searchQuery, $search, $related);

                    if ($sessionIds) {
                        $searchQuery->orWhereIn('session_id', $sessionIds);
                    }
                });
            })
            ->when($request->filled('reference'), function ($query) use ($request) {
                $query->where('reference', 'like', '%' . $request->reference . '%');
            })
            ->when($request->filled('start'), function ($query) use ($request) {
                $query->whereDate('occurred_at', '>=', $request->start);
            })
            ->when($request->filled('end'), function ($query) use ($request) {
                $query->whereDate('occurred_at', '<=', $request->end);
            })
            ->orderByDesc('id')
            ->paginate(50)
            ->appends($request->query());

        $presenter = app(AuditEventPresenter::class);
        $events->getCollection()->transform(fn (AuditEvent $event) => $presenter->present($event));

        $selectedUser = $request->filled('user_id')
            ? User::withTrashed()->find($request->user_id)
            : null;

        return view('admin.settings.audit.trail', compact('events', 'selectedUser'));
    }

    public function searchActors(Request $request)
    {
        abort_unless($request->user() && $request->user()->has_access_to_audit_logs_module(), 403);

        $search = trim((string) $request->input('q'));
        if (mb_strlen($search) < 2) {
            return response()->json(['results' => []]);
        }

        $like = '%' . $search . '%';
        $users = User::withTrashed()
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('audit_events')
                    ->where(function ($query) {
                        $query->whereColumn('audit_events.actor_id', 'users.id')
                            ->orWhereColumn('audit_events.session_owner_id', 'users.id');
                    });
            })
            ->where(function ($query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'email']);

        return response()->json([
            'results' => $users->map(function (User $user) {
                return [
                    'id' => $user->id,
                    'text' => $user->name . ($user->email ? ' (' . $user->email . ')' : ''),
                ];
            }),
        ]);
    }

    private function applyTransactionSearch($query, string $search, array $related): void
    {
        $query->where(function ($query) use ($search, $related) {
            $query->where('reference', 'like', '%' . $search . '%')
                ->orWhere('description', 'like', '%' . $search . '%')
                ->orWhere('url', 'like', '%' . $search . '%');

            if ($related['references']) {
                $query->orWhereIn('reference', $related['references']);
            }

            foreach ($related['subjects'] as $subjectType => $subjectIds) {
                if (!$subjectIds) {
                    continue;
                }

                $query->orWhere(function ($subjectQuery) use ($subjectType, $subjectIds) {
                    $subjectQuery->where('subject_type', $subjectType)
                        ->whereIn('subject_id', $subjectIds);
                });
            }
        });
    }

    private function relatedTransactionIdentifiers(string $search): array
    {
        $like = '%' . $search . '%';

        $matchedHeaders = SalesHeader::withTrashed()
            ->where(function ($query) use ($like) {
                $query->where('order_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like);
            })
            ->get(['id', 'order_number']);

        $matchedDetails = SalesDetail::withTrashed()
            ->whereIn('sales_header_id', $matchedHeaders->pluck('id'))
            ->get(['id', 'sales_header_id']);

        $jobOrders = JobOrder::withTrashed()
            ->where(function ($query) use ($like, $matchedHeaders, $matchedDetails) {
                $query->where('jo_number', 'like', $like)
                    ->orWhere('sales_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like);

                if ($matchedHeaders->isNotEmpty()) {
                    $query->orWhereIn('sales_number', $matchedHeaders->pluck('order_number'));
                }

                if ($matchedDetails->isNotEmpty()) {
                    $query->orWhereIn('sales_detail_id', $matchedDetails->pluck('id'));
                }
            })
            ->get(['id', 'jo_number', 'sales_number']);

        $matchedHeaders = $matchedHeaders->merge(
            SalesHeader::withTrashed()
                ->whereIn('order_number', $jobOrders->pluck('sales_number')->filter()->unique())
                ->get(['id', 'order_number'])
        )->unique('id');

        $matchedDetails = $matchedDetails->merge(
            SalesDetail::withTrashed()
                ->whereIn('sales_header_id', $matchedHeaders->pluck('id'))
                ->get(['id', 'sales_header_id'])
        )->unique('id');

        $payments = SalesPayment::withTrashed()
            ->whereIn('sales_header_id', $matchedHeaders->pluck('id'))
            ->get(['id']);

        $references = $matchedHeaders->pluck('order_number')
            ->merge($jobOrders->pluck('jo_number'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'references' => $references,
            'subjects' => [
                SalesHeader::class => $matchedHeaders->pluck('id')->map('strval')->all(),
                SalesDetail::class => $matchedDetails->pluck('id')->map('strval')->all(),
                SalesPayment::class => $payments->pluck('id')->map('strval')->all(),
                JobOrder::class => $jobOrders->pluck('id')->map('strval')->all(),
            ],
        ];
    }


}
