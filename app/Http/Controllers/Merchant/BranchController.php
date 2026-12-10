<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->with(['plan', 'branches'])->firstOrFail();

        return view('merchant.branches', [
            'merchant' => $merchant,
            'branches' => $merchant->branches,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->with('plan')->firstOrFail();

        if ($merchant->branches()->count() >= $merchant->plan->max_branches) {
            return back()->withErrors(['limit' => "وصلت للحد الأقصى للفروع في باقتك ({$merchant->plan->max_branches} فرع). يرجى الترقية لإضافة فروع أخرى."]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'min:50', 'max:2000'],
            'relevant_text' => ['required', 'string', 'max:255'],
        ]);

        $merchant->branches()->create($data);

        return back()->with('success', 'تم إضافة الفرع وربطه بإحداثيات Geofencing بنجاح!');
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->merchant_id === $request->user()->merchant_id, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'geofence_radius' => ['required', 'integer', 'min:50', 'max:2000'],
            'relevant_text' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $branch->update($data);

        return back()->with('success', 'تم تحديث بيانات الفرع بنجاح.');
    }

    public function destroy(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($branch->merchant_id === $request->user()->merchant_id, 403);
        $branch->delete();

        return back()->with('success', 'تم حذف الفرع.');
    }
}
