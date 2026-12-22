<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Jobs\SyncMerchantWalletPasses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class CardDesignerController extends Controller
{
    public function edit(Request $request): View
    {
        $merchant = $request->user()->merchant()->with(['plan', 'activeProgram'])->firstOrFail();
        $program = $merchant->activeProgram;
        abort_unless($program, 404, 'لا يوجد برنامج ولاء نشط لهذا المتجر.');

        return view('merchant.designer', compact('merchant', 'program'));
    }

    public function update(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->with(['plan', 'activeProgram'])->firstOrFail();
        $program = $merchant->activeProgram;
        abort_unless($program, 404, 'لا يوجد برنامج ولاء نشط لهذا المتجر.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:stamps,points,cashback,membership'],
            'stamps_required' => ['required', 'integer', 'in:5,6,10'],
            'stamp_icon' => ['required', 'in:coffee,burger,pizza,scissors,star,gift'],
            'reward_title' => ['required', 'string', 'max:140'],
            'currency_unit' => ['required', 'numeric', 'min:1'],
            'points_per_unit' => ['required', 'integer', 'min:1'],
            'reward_points_cost' => ['required', 'integer', 'min:1'],
            'points_expiry_days' => ['nullable', 'integer', 'min:7'],
            'cashback_percent' => ['required', 'numeric', 'min:0.5', 'max:50'],
            'min_redeem_amount' => ['required', 'numeric', 'min:1'],
            'bg_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'fg_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'label_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'promo_headline' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:255'],
            'terms_text' => ['nullable', 'string', 'max:2000'],
            'referral_enabled' => ['nullable', 'boolean'],
            'referral_referrer_bonus' => ['required', 'integer', 'min:0'],
            'referral_friend_bonus' => ['required', 'integer', 'min:0'],
            'show_google_review' => ['nullable', 'boolean'],
            'tiers' => ['nullable', 'array', 'max:10'],
            'tiers.*.name' => ['required_with:tiers', 'string', 'max:50'],
            'tiers.*.min_points' => ['required_with:tiers', 'integer', 'min:0'],
            'tiers.*.perk' => ['nullable', 'string', 'max:140'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'strip_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $allowsBranding = (bool) $merchant->plan->allows_custom_branding;
        $allowsReferrals = (bool) $merchant->plan->allows_referrals;

        if ($allowsBranding && $request->hasFile('logo')) {
            $oldLogo = $merchant->logo_path;
            $newLogo = $request->file('logo')->store("merchants/{$merchant->id}", 'public');
            $merchant->update(['logo_path' => $newLogo]);
            if ($oldLogo && $oldLogo !== $newLogo && Storage::disk('public')->exists($oldLogo)) {
                Storage::disk('public')->delete($oldLogo);
            }
        }

        $stripPath = $program->strip_image_path;
        if ($allowsBranding && $request->hasFile('strip_image')) {
            $oldStrip = $program->strip_image_path;
            $stripPath = $request->file('strip_image')->store("merchants/{$merchant->id}", 'public');
            if ($oldStrip && $oldStrip !== $stripPath && Storage::disk('public')->exists($oldStrip)) {
                Storage::disk('public')->delete($oldStrip);
            }
        }

        $tiers = $program->tiers;
        if ($data['type'] === 'membership' && ! empty($data['tiers'])) {
            $tiers = collect($data['tiers'])
                ->map(fn (array $tier): array => [
                    'name' => trim((string) $tier['name']),
                    'min_points' => (int) $tier['min_points'],
                    'perk' => trim((string) ($tier['perk'] ?? '')),
                ])
                ->sortBy('min_points')
                ->values()
                ->all();
        }

        $program->update([
            'name' => $data['name'],
            'type' => $data['type'],
            'stamps_required' => $data['stamps_required'],
            'stamp_icon' => $data['stamp_icon'],
            'reward_title' => $data['reward_title'],
            'currency_unit' => $data['currency_unit'],
            'points_per_unit' => $data['points_per_unit'],
            'reward_points_cost' => $data['reward_points_cost'],
            'points_expiry_days' => ($data['points_expiry_days'] ?? null) ?: null,
            'cashback_percent' => $data['cashback_percent'],
            'min_redeem_amount' => $data['min_redeem_amount'],
            'tiers' => $tiers,
            'bg_color' => $allowsBranding ? strtoupper($data['bg_color']) : $program->bg_color,
            'fg_color' => $allowsBranding ? strtoupper($data['fg_color']) : $program->fg_color,
            'label_color' => $allowsBranding ? strtoupper($data['label_color']) : $program->label_color,
            'strip_image_path' => $stripPath,
            'promo_headline' => $data['promo_headline'] ?? null,
            'description' => $data['description'] ?? null,
            'terms_text' => $data['terms_text'] ?? null,
            'referral_enabled' => $allowsReferrals ? $request->boolean('referral_enabled') : false,
            'referral_referrer_bonus' => $data['referral_referrer_bonus'],
            'referral_friend_bonus' => $data['referral_friend_bonus'],
            'show_google_review' => $request->boolean('show_google_review'),
        ]);

        SyncMerchantWalletPasses::dispatch($merchant->id, 'تم تحديث تصميم ومزايا كارت الولاء.', syncGoogleClass: true)->afterCommit();

        return back()->with('success', 'تم حفظ تصميم الكارت وإعدادات برنامج الولاء وجدولة تحديث البطاقات بنجاح!');
    }
}
