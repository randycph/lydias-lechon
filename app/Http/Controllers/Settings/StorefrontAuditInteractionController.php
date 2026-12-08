<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StorefrontAuditInteractionController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['click', 'submit'])],
            'page' => ['required', 'string', 'max:150', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'label' => ['required', 'string', 'max:120'],
        ]);

        $label = preg_match('/password|token|secret|api.?key|cvv|cvc|(?:\d[ -]?){12,19}/i', $data['label'])
            ? 'sensitive control'
            : $data['label'];
        $description = $data['action'] === 'click' ? 'clicked ' : 'submitted ';
        $description .= $label . ' on ' . $data['page'];

        app(AuditTrail::class)->record('storefront_interaction', $description, [
            'reference' => $data['page'],
        ]);

        return response()->noContent();
    }
}
