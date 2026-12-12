<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\PassTransaction;
use App\Models\StaffMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
            'username' => ['required', 'string', 'min:4', 'max:100', 'alpha_dash', 'not_regex:/\s/'],
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
            'pin' => ['required', 'string', 'min:4', 'max:10'],
            'branch_id' => ['nullable', 'integer'],
            'role' => ['required', 'in:cashier,supervisor'],
        ]);

        abort_if(
            $merchant->staffMembers()->where('username', $data['username'])->exists(),
            422,
            'اسم المستخدم مستخدم بالفعل لهذا المكان.'
        );

        $branchId = $data['branch_id']
            ? $merchant->branches()->where('id', $data['branch_id'])->value('id')
            : null;

        $merchant->staffMembers()->create([
            'name' => $data['name'],
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password']),
            'pin_hash' => Hash::make($data['pin']),
            'branch_id' => $branchId,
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
}
