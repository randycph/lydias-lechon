<?php

namespace App\Listeners;

use App\Services\AuditTrail;
use Illuminate\Auth\Events\Logout;

class AuditLogout
{
    public function handle(Logout $event): void
    {
        if (request()->routeIs('customer-front.customer_login')
            && $event->user
            && $event->user->registration_type === 'guest') {
            return;
        }

        if (!$event->user) {
            return;
        }

        app(AuditTrail::class)->record('logout', 'signed out', [
            'actor_id' => $event->user->getAuthIdentifier(),
            'actor_name' => $event->user->name ?: $event->user->email,
            'session_owner_id' => $event->user->getAuthIdentifier(),
        ]);
    }
}
