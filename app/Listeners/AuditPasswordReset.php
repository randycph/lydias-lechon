<?php

namespace App\Listeners;

use App\Services\AuditTrail;
use Illuminate\Auth\Events\PasswordReset;

class AuditPasswordReset
{
    public function handle(PasswordReset $event): void
    {
        $user = $event->user;
        $actorName = $user->name ?: $user->email;

        app(AuditTrail::class)->record('password_reset', 'reset account password', [
            'actor_id' => $user->getAuthIdentifier(),
            'actor_name' => $actorName,
            'session_owner_id' => $user->getAuthIdentifier(),
            'subject_type' => get_class($user),
            'subject_id' => (string) $user->getAuthIdentifier(),
            'reference' => (string) $user->getAuthIdentifier(),
        ]);
    }
}
