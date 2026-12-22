<?php

namespace App\Services;

use App\Mail\CustomerEmailOtp;
use App\Models\Customer;
use App\Models\CustomerLoginCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class CustomerEmailOtpService
{
    public function sendCode(string $email): void
    {
        $email = mb_strtolower(trim($email));

        if (! Customer::query()->whereRaw('LOWER(email) = ?', [$email])->whereHas('passes')->exists()) {
            return;
        }

        CustomerLoginCode::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('consumed_at')
            ->delete();

        $code = (string) random_int(100000, 999999);

        CustomerLoginCode::create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);

        Mail::to($email)->send(new CustomerEmailOtp($code));
    }

    public function verifyCode(string $email, string $code): bool
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($email, $code): bool {
            $loginCode = CustomerLoginCode::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $loginCode || $loginCode->expires_at->isPast() || $loginCode->attempts >= 5) {
                return false;
            }

            if (! Hash::check($code, $loginCode->code_hash)) {
                $loginCode->attempts++;
                if ($loginCode->attempts >= 5) {
                    $loginCode->consumed_at = now();
                }
                $loginCode->save();

                return false;
            }

            $loginCode->consumed_at = now();
            $loginCode->save();

            Customer::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->whereNull('email_verified_at')
                ->update(['email_verified_at' => now()]);

            return true;
        });
    }
}
