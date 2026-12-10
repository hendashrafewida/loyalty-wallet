<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $merchant = $request->user()->merchant()->with('plan')->firstOrFail();

        return view('merchant.settings', compact('merchant'));
    }

    public function update(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->firstOrFail();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'google_review_url' => ['nullable', 'url', 'max:500'],
            'wallet_mode' => ['required', 'in:sandbox,production'],
            'apple_pass_type_id' => ['nullable', 'string', 'max:120'],
            'apple_team_id' => ['nullable', 'string', 'max:30'],
            'apple_cert_password' => ['nullable', 'string', 'max:120'],
            'google_issuer_id' => ['nullable', 'string', 'max:64'],
            'google_class_id' => ['nullable', 'string', 'max:120'],
            'apple_cert' => ['nullable', 'file', 'max:2048'],
            'apple_wwdr' => ['nullable', 'file', 'max:2048'],
            'google_sa_json' => ['nullable', 'file', 'max:2048'],
        ]);

        $updates = [
            'name' => $data['name'],
            'phone' => $data['phone'] ?? $merchant->phone,
            'google_review_url' => $data['google_review_url'] ?? null,
            'wallet_mode' => $data['wallet_mode'],
            'apple_pass_type_id' => $data['apple_pass_type_id'] ?? $merchant->apple_pass_type_id,
            'apple_team_id' => $data['apple_team_id'] ?? $merchant->apple_team_id,
            'google_issuer_id' => $data['google_issuer_id'] ?? $merchant->google_issuer_id,
            'google_class_id' => $data['google_class_id'] ?? $merchant->google_class_id,
        ];

        if (! empty($data['apple_cert_password'])) {
            $updates['apple_cert_password'] = $data['apple_cert_password'];
        }

        if ($request->hasFile('apple_cert')) {
            $updates['apple_cert_path'] = storage_path('app/' . $request->file('apple_cert')->store("wallet/certs/{$merchant->id}"));
        }

        if ($request->hasFile('apple_wwdr')) {
            $updates['apple_wwdr_path'] = storage_path('app/' . $request->file('apple_wwdr')->store("wallet/certs/{$merchant->id}"));
        }

        if ($request->hasFile('google_sa_json')) {
            $updates['google_service_account_path'] = storage_path('app/' . $request->file('google_sa_json')->store("wallet/certs/{$merchant->id}"));
        }

        $merchant->update($updates);

        return back()->with('success', 'تم حفظ إعدادات المحفظة والشهادات بنجاح.');
    }
}
