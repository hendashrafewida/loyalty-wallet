<?php

namespace App\Http\Middleware;

use App\Models\Merchant;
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

        $routeMerchant = $request->route('merchant');
        if ($routeMerchant instanceof Merchant
            && $user->isMerchant()
            && $user->merchant_id !== $routeMerchant->id) {
            abort(404);
        }
        if (is_string($routeMerchant)
            && $user->isMerchant()
            && $user->merchant?->slug !== $routeMerchant) {
            abort(404);
        }

        if ($user->isMerchant() && (! $user->merchant || ! $user->merchant->is_active)) {
            $isSuspendedOverview = $user->merchant
                && $user->merchant->subscription_status === 'suspended'
                && $request->isMethod('GET')
                && $request->routeIs(['merchant.dashboard', 'tenant.dashboard']);

            if (! $isSuspendedOverview) {
                abort(403, 'حساب المتجر غير نشط حالياً. يرجى تجديد الاشتراك لاستعادة الخدمة.');
            }
        }

        return $next($request);
    }
}
