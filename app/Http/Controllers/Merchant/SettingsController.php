<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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

        $applePassTypeId = trim((string) ($data['apple_pass_type_id'] ?? '')) ?: $merchant->apple_pass_type_id;
        $appleTeamId = trim((string) ($data['apple_team_id'] ?? '')) ?: $merchant->apple_team_id;
        $certPassword = ! empty($data['apple_cert_password'])
            ? (string) $data['apple_cert_password']
            : (string) ($merchant->apple_cert_password ?? '');

        $updates = [
            'name' => $data['name'],
            'phone' => $data['phone'] ?? $merchant->phone,
            'google_review_url' => $data['google_review_url'] ?? null,
            'wallet_mode' => $data['wallet_mode'],
            'apple_pass_type_id' => $applePassTypeId,
            'apple_team_id' => $appleTeamId,
            'google_issuer_id' => trim((string) ($data['google_issuer_id'] ?? '')) ?: $merchant->google_issuer_id,
            'google_class_id' => trim((string) ($data['google_class_id'] ?? '')) ?: $merchant->google_class_id,
        ];

        if (! empty($data['apple_cert_password'])) {
            $updates['apple_cert_password'] = $data['apple_cert_password'];
        }

        if ($request->hasFile('apple_cert')) {
            $p12Raw = (string) file_get_contents($request->file('apple_cert')->getRealPath());
            $certs = [];
            if (! openssl_pkcs12_read($p12Raw, $certs, $certPassword) || empty($certs['cert']) || empty($certs['pkey'])) {
                throw ValidationException::withMessages([
                    'apple_cert' => 'تعذر قراءة ملف شهادة Apple (.p12). تأكدي من صحة الملف وكلمة مرور الشهادة.',
                ]);
            }

            $parsedCert = openssl_x509_parse($certs['cert']);
            $subjectUid = is_array($parsedCert) ? ($parsedCert['subject']['UID'] ?? null) : null;
            $subjectOu = is_array($parsedCert) ? ($parsedCert['subject']['OU'] ?? null) : null;

            if (is_string($subjectUid) && $subjectUid !== '') {
                if ($applePassTypeId && $applePassTypeId !== $subjectUid) {
                    throw ValidationException::withMessages([
                        'apple_pass_type_id' => "معرّف Pass Type ID المدخل ({$applePassTypeId}) لا يطابق الشهادة ({$subjectUid}).",
                    ]);
                }
                $updates['apple_pass_type_id'] = $subjectUid;
            }

            if (is_string($subjectOu) && $subjectOu !== '') {
                if ($appleTeamId && $appleTeamId !== 'TEAMID1234' && $appleTeamId !== $subjectOu) {
                    throw ValidationException::withMessages([
                        'apple_team_id' => "معرّف Apple Team ID المدخل ({$appleTeamId}) لا يطابق الشهادة ({$subjectOu}).",
                    ]);
                }
                $updates['apple_team_id'] = $subjectOu;
            }

            $newPath = "wallet/certs/{$merchant->id}/apple-pass.p12";
            Storage::disk('local')->put($newPath, $p12Raw);
            $this->deleteOldCertIfDifferent($merchant->apple_cert_path, $newPath);
            $updates['apple_cert_path'] = $newPath;
        }

        if ($request->hasFile('apple_wwdr')) {
            $wwdrRaw = (string) file_get_contents($request->file('apple_wwdr')->getRealPath());
            $wwdrPem = $this->normalizeCertificateToPem($wwdrRaw);
            if ($wwdrPem === null) {
                throw ValidationException::withMessages([
                    'apple_wwdr' => 'ملف Apple WWDR غير صالح. ارفعي ملف AppleWWDRCAG4 بصيغة .pem أو .cer.',
                ]);
            }

            $newPath = "wallet/certs/{$merchant->id}/apple-wwdr.pem";
            Storage::disk('local')->put($newPath, $wwdrPem);
            $this->deleteOldCertIfDifferent($merchant->apple_wwdr_path, $newPath);
            $updates['apple_wwdr_path'] = $newPath;
        }

        if ($request->hasFile('google_sa_json')) {
            $saRaw = (string) file_get_contents($request->file('google_sa_json')->getRealPath());
            $saData = json_decode($saRaw, true);
            if (
                ! is_array($saData)
                || ($saData['type'] ?? null) !== 'service_account'
                || empty($saData['client_email'])
                || empty($saData['private_key'])
                || openssl_pkey_get_private((string) $saData['private_key']) === false
            ) {
                throw ValidationException::withMessages([
                    'google_sa_json' => 'ملف Google Service Account JSON غير صالح أو لا يحتوي على private_key / client_email صحيحين.',
                ]);
            }

            $newPath = "wallet/certs/{$merchant->id}/google-service-account.json";
            Storage::disk('local')->put($newPath, $saRaw);
            $this->deleteOldCertIfDifferent($merchant->google_service_account_path, $newPath);
            $updates['google_service_account_path'] = $newPath;
        }

        $merchant->update($updates);
        $merchant->refresh();

        $messages = ['success' => 'تم حفظ إعدادات المحفظة والشهادات بنجاح.'];
        if ($merchant->wallet_mode === 'production') {
            $missing = [];
            if (! $merchant->hasAppleProductionCredentials()) {
                $missing[] = 'Apple Wallet';
            }
            if (! $merchant->hasGoogleProductionCredentials()) {
                $missing[] = 'Google Wallet';
            }
            if ($missing !== []) {
                $messages['warning'] = 'تم التبديل لوضع Production، لكن إعدادات '.implode(' و ', $missing).' ما زالت غير مكتملة ولن تعمل حتى تُستكمل المتطلبات أدناه.';
            }
        }

        return back()->with($messages);
    }

    private function normalizeCertificateToPem(string $contents): ?string
    {
        if (str_contains($contents, '-----BEGIN CERTIFICATE-----')) {
            return openssl_x509_read($contents) !== false ? $contents : null;
        }

        $pem = "-----BEGIN CERTIFICATE-----\n"
            .chunk_split(base64_encode($contents), 64, "\n")
            ."-----END CERTIFICATE-----\n";

        return openssl_x509_read($pem) !== false ? $pem : null;
    }

    private function deleteOldCertIfDifferent(?string $oldPath, string $newPath): void
    {
        if (! is_string($oldPath) || $oldPath === '' || $oldPath === $newPath) {
            return;
        }

        if (Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        } elseif (is_file($oldPath) && str_contains(str_replace('\\', '/', $oldPath), '/wallet/certs/')) {
            @unlink($oldPath);
        }
    }
}
