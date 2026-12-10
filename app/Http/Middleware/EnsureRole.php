<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        if (! in_array($user->role, $roles, true)) {
            abort(403, 'غير مصرح لك بالوصول إلى هذه الصفحة.');
        }

        if ($user->isMerchant() && $user->merchant) {
            $user->merchant->enforceExpiredSubscription();
        }

        if ($user->isMerchant() && (! $user->merchant || ! $user->merchant->is_active)) {
            abort(403, 'حساب المتجر غير نشط حالياً.');
        }

        return $next($request);
    }
}
