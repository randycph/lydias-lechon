<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuditReportActionController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['copy', 'csv', 'excel', 'pdf', 'print'])],
            'report' => ['required', 'string', 'max:150', 'regex:/^[a-zA-Z0-9_.-]+$/'],
        ]);

        app(AuditTrail::class)->record(
            'report_action_clicked',
            'clicked ' . strtoupper($data['action']) . ' on report ' . $data['report'],
            [
                'reference' => $data['report'],
            ]
        );

        return response()->noContent();
    }
}
