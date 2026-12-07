<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Permission;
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

        $events = AuditEvent::with('sessionOwner')
            ->when($request->filled('user_id'), function ($query) use ($request) {
                $query->where(function ($query) use ($request) {
                    $query->where('actor_id', $request->user_id)
                        ->orWhere('session_owner_id', $request->user_id);
                });
            })
            ->when($request->filled('reference'), function ($query) use ($request) {
                $query->where('reference', $request->reference);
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

        return view('admin.settings.audit.trail', compact('events'));
    }
}
