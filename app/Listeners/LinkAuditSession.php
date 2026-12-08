<?php

namespace App\Listeners;

use App\Models\AuditEvent;
use App\Services\AuditTrail;
use Illuminate\Auth\Events\Login;

class LinkAuditSession
{
    public function handle(Login $event): void
    {
        $isRejectedGuestCustomerLogin = request()->routeIs('customer-front.customer_login')
            && $event->user->registration_type === 'guest';

        if ($isRejectedGuestCustomerLogin) {
            return;
        }

        if (request()->hasSession() && request()->session()->has('audit_journey_id')) {
            AuditEvent::where('session_id', request()->session()->get('audit_journey_id'))
                ->whereNull('session_owner_id')
                ->update(['session_owner_id' => $event->user->getAuthIdentifier()]);
        }

        app(AuditTrail::class)->record('login', 'signed in', [
            'actor_id' => $event->user->getAuthIdentifier(),
            'actor_name' => $event->user->name ?: $event->user->email,
            'session_owner_id' => $event->user->getAuthIdentifier(),
        ]);
    }
}
