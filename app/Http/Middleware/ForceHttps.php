<?php

namespace App\Http\Middleware;

use Closure;

class ForceHttps
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (!in_array(env('APP_ENV'), ['staging', 'production'])) {
            return $next($request);
        }

        $requestHost = strtolower($request->getHost());
        if ($requestHost === 'www.lydias-lechon.com') {
            $status = in_array($request->method(), ['GET', 'HEAD'], true) ? 301 : 308;

            return redirect()->to(
                'https://lydias-lechon.com' . $request->getRequestUri(),
                $status
            );
        }

        if (!$request->secure()) {
            return redirect()->secure($request->getRequestUri());
        }

        return $next($request);
    }
}
