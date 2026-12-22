<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\PassTransaction;
use App\Models\StaffMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->with(['staffMembers.branch', 'branches'])->firstOrFail();
        $transactions = PassTransaction::with(['pass.customer', 'branch', 'staff'])
            ->where('merchant_id', $merchant->id)
            ->latest()
            ->take(30)
            ->get();

        return view('merchant.staff', [
            'merchant' => $merchant,
            'staffMembers' => $merchant->staffMembers,
            'branches' => $merchant->branches,
            'transactions' => $transactions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->firstOrFail();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => [
                'required',
                'string',
                'min:4',
                'max:100',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('staff_members', 'username')->where('merchant_id', $merchant->id),
            ],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
            'pin' => ['required', 'string', 'min:4', 'max:10'],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('merchant_id', $merchant->id),
            ],
            'role' => ['required', 'in:cashier,supervisor'],
        ]);

        $merchant->staffMembers()->create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password']),
            'pin_hash' => Hash::make($data['pin']),
            'branch_id' => $data['branch_id'] ?? null,
            'role' => $data['role'],
            'is_active' => true,
        ]);

        return back()->with('success', 'تم إضافة الموظف وتفعيل رمز PIN الخاص بالكاشير.');
    }

    public function toggle(Request $request, StaffMember $staffMember): RedirectResponse
    {
        abort_unless($staffMember->merchant_id === $request->user()->merchant_id, 403);
        $staffMember->update(['is_active' => ! $staffMember->is_active]);

        return back()->with('success', 'تم تحديث حالة الموظف.');
    }

    public function updatePin(Request $request, StaffMember $staffMember): RedirectResponse
    {
        abort_unless($staffMember->merchant_id === $request->user()->merchant_id, 403);

        $data = $request->validate([
            'pin' => ['required', 'string', 'min:4', 'max:10', 'confirmed'],
        ], [
            'pin.confirmed' => 'تأكيد رمز الدخول غير مطابق.',
        ]);

        $staffMember->update(['pin_hash' => Hash::make($data['pin'])]);

        return back()->with('success', 'تم تغيير رمز دخول الكاشير بنجاح.');
    }

    public function updateCredentials(Request $request, StaffMember $staffMember): RedirectResponse
    {
        abort_unless($staffMember->merchant_id === $request->user()->merchant_id, 403);

        $data = $request->validate([
            'username' => [
                'required',
                'string',
                'min:4',
                'max:100',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('staff_members', 'username')
                    ->where('merchant_id', $staffMember->merchant_id)
                    ->ignore($staffMember->id),
            ],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        $staffMember->update([
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        return back()->with('success', 'تم تحديث بيانات دخول الكاشير.');
    }
}
