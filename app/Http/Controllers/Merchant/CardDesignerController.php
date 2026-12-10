<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CardDesignerController extends Controller
{
    public function edit(Request $request): View
    {
        $merchant = $request->user()->merchant()->with('activeProgram')->firstOrFail();
        $program = $merchant->activeProgram;

        return view('merchant.designer', compact('merchant', 'program'));
    }

    public function update(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->with('activeProgram')->firstOrFail();
        $program = $merchant->activeProgram;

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
            'bg_color' => ['required', 'string', 'max:20'],
            'fg_color' => ['required', 'string', 'max:20'],
            'label_color' => ['required', 'string', 'max:20'],
            'promo_headline' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:255'],
            'terms_text' => ['nullable', 'string', 'max:2000'],
            'referral_enabled' => ['nullable', 'boolean'],
            'referral_referrer_bonus' => ['required', 'integer', 'min:0'],
            'referral_friend_bonus' => ['required', 'integer', 'min:0'],
            'show_google_review' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'strip_image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('logo')) {
            $merchant->update([
                'logo_path' => $request->file('logo')->store("merchants/{$merchant->id}", 'public'),
            ]);
        }

        $stripPath = $program->strip_image_path;
        if ($request->hasFile('strip_image')) {
            $stripPath = $request->file('strip_image')->store("merchants/{$merchant->id}", 'public');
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
            'bg_color' => $data['bg_color'],
            'fg_color' => $data['fg_color'],
            'label_color' => $data['label_color'],
            'strip_image_path' => $stripPath,
            'promo_headline' => $data['promo_headline'] ?? null,
            'description' => $data['description'] ?? null,
            'terms_text' => $data['terms_text'] ?? null,
            'referral_enabled' => $request->boolean('referral_enabled'),
            'referral_referrer_bonus' => $data['referral_referrer_bonus'],
            'referral_friend_bonus' => $data['referral_friend_bonus'],
            'show_google_review' => $request->boolean('show_google_review'),
        ]);

        return back()->with('success', 'تم حفظ تصميم الكارت وإعدادات برنامج الولاء بنجاح!');
    }
}
