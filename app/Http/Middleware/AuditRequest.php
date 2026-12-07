<?php

namespace App\Http\Middleware;

use App\Services\AuditTrail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditRequest
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->hasSession() && !$request->session()->has('audit_journey_id')) {
            $request->session()->put('audit_journey_id', (string) Str::uuid());
        }

        $cartRoutes = [
            'cart.add',
            'cart.qty.update',
            'cart.remove',
            'cart.remove_product',
            'cart.front.batch_update',
        ];
        $trackGuestCart = $request->hasSession()
            && !auth()->check()
            && $request->route()
            && in_array($request->route()->getName(), $cartRoutes, true);
        $cartBefore = $trackGuestCart ? $this->cartSnapshot($request) : null;

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $route = $request->route();
            $action = $route ? $route->getActionName() : 'unknown action';
            app(AuditTrail::class)->record('request_exception', 'request failed for ' . $action, [
                'response_status' => method_exists($exception, 'getStatusCode')
                    ? $exception->getStatusCode()
                    : 500,
            ]);

            throw $exception;
        }

        if ($trackGuestCart) {
            $cartAfter = $this->cartSnapshot($request);
            if ($cartBefore !== $cartAfter) {
                app(AuditTrail::class)->record('cart_changed', 'updated the guest shopping cart', [
                    'old_values' => json_encode($cartBefore, JSON_INVALID_UTF8_SUBSTITUTE),
                    'new_values' => json_encode($cartAfter, JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }
        }
        $isPage = $request->isMethod('GET')
            && !$request->is('api/*')
            && !$request->expectsJson()
            && !$request->ajax();
        $isAction = !$isPage && !$request->isMethod('HEAD');

        if (($isPage || $isAction) && !$request->routeIs('audit.report.action')) {
            $route = $request->route();
            $action = $route ? $route->getActionName() : 'unknown action';
            $description = $isPage
                ? 'visited ' . app(AuditTrail::class)->safeUrl($request)
                : 'requested ' . $action;

            app(AuditTrail::class)->record($isPage ? 'page_visit' : 'request', $description, [
                'response_status' => $response->getStatusCode(),
            ]);
        }

        return $response;
    }

    private function cartSnapshot(Request $request): array
    {
        $snapshot = [];
        foreach ($request->session()->get('cart', []) as $item) {
            $snapshot[] = [
                'product_id' => data_get($item, 'product_id'),
                'quantity' => data_get($item, 'qty'),
                'price' => data_get($item, 'price'),
                'paella' => data_get($item, 'paella'),
            ];
        }

        return $snapshot;
    }
}
