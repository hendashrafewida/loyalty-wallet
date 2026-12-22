<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $email = $request->session()->get('customer_email');

        if (! is_string($email) || ! Customer::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
            ->whereNotNull('email_verified_at')
            ->whereHas('passes')
            ->exists()) {
            return redirect()->route('customer.login');
        }

        return $next($request);
    }
}
