<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $status = Password::sendResetLink(
            $request->only('email')
        );

        app(AuditTrail::class)->record(
            'password_reset_requested',
            'submitted a password reset link request'
        );

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->with('error', __($status));
    }
}
