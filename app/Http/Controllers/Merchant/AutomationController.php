<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Models\CustomerPass;
use App\Services\Loyalty\AutomationService;
use App\Services\Wallet\WalletBroadcasterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AutomationController extends Controller
{
    public function __construct(
        private AutomationService $automationService,
        private WalletBroadcasterService $broadcaster,
    ) {}

    public function index(Request $request): View
    {
        $merchant = $request->user()->merchant()->with(['automations', 'notificationLogs' => fn ($q) => $q->latest('sent_at')->take(25)])->firstOrFail();

        return view('merchant.automations', [
            'merchant' => $merchant,
            'automations' => $merchant->automations,
            'birthdayAutomation' => $merchant->automations->firstWhere('trigger_type', 'birthday'),
            'logs' => $merchant->notificationLogs,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->firstOrFail();

        $birthdayRewardType = $request->input('birthday_reward_type');
        $birthdayRewardValueRules = [
            'exclude_unless:trigger_type,birthday',
            'nullable',
            'required_unless:birthday_reward_type,gift',
            'numeric',
            'min:0.01',
            'max:5000',
        ];

        if ($birthdayRewardType === 'percentage_discount') {
            $birthdayRewardValueRules[] = 'max:100';
        }

        if (in_array($birthdayRewardType, ['stamps', 'points'], true)) {
            $birthdayRewardValueRules[] = 'integer';
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_type' => ['required', 'in:weekly_schedule,birthday,win_back,near_reward,points_expiring'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'send_hour' => ['required', 'integer', 'between:0,23'],
            'days_offset' => ['required', 'integer', 'min:-30', 'max:365'],
            'message_template' => ['required', 'string', 'max:500'],
            'bonus_stamps' => ['nullable', 'integer', 'min:0', 'max:10'],
            'bonus_points' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'bonus_cashback' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'birthday_reward_type' => [
                'exclude_unless:trigger_type,birthday',
                'required',
                'in:gift,percentage_discount,fixed_discount,stamps,points,cashback',
            ],
            'birthday_reward_value' => $birthdayRewardValueRules,
            'birthday_reward_details' => [
                'exclude_unless:trigger_type,birthday',
                'nullable',
                'string',
                'max:255',
                'required_if:birthday_reward_type,gift',
            ],
        ], [
            'birthday_reward_type.required' => 'اختاري نوع مكافأة عيد الميلاد.',
            'birthday_reward_value.required_unless' => 'حددي قيمة المكافأة.',
            'birthday_reward_value.max' => 'قيمة المكافأة أو الخصم تجاوزت الحد المسموح به.',
            'birthday_reward_details.required_if' => 'اكتبي اسم الهدية أو تفاصيلها.',
        ]);

        $attributes = [
            'name' => $data['name'],
            'trigger_type' => $data['trigger_type'],
            'day_of_week' => $data['day_of_week'] ?? null,
            'send_hour' => $data['send_hour'],
            'days_offset' => $data['days_offset'],
            'message_template' => $data['message_template'],
            'bonus_stamps' => $data['trigger_type'] === 'birthday' ? 0 : (int) ($data['bonus_stamps'] ?? 0),
            'bonus_points' => $data['trigger_type'] === 'birthday' ? 0 : (int) ($data['bonus_points'] ?? 0),
            'bonus_cashback' => $data['trigger_type'] === 'birthday' ? 0 : (float) ($data['bonus_cashback'] ?? 0),
            'birthday_reward_type' => $data['trigger_type'] === 'birthday' ? $data['birthday_reward_type'] : null,
            'birthday_reward_value' => $data['trigger_type'] === 'birthday' ? ($data['birthday_reward_value'] ?? null) : null,
            'birthday_reward_details' => $data['trigger_type'] === 'birthday' ? ($data['birthday_reward_details'] ?? null) : null,
            'is_active' => true,
        ];

        if ($data['trigger_type'] === 'birthday') {
            $birthdayRule = $merchant->automations()->updateOrCreate(
                ['trigger_type' => 'birthday'],
                $attributes
            );
            $merchant->automations()
                ->where('trigger_type', 'birthday')
                ->where('id', '!=', $birthdayRule->id)
                ->update(['is_active' => false]);
        } else {
            $merchant->automations()->create($attributes);
        }

        return back()->with('success', $data['trigger_type'] === 'birthday'
            ? 'تم حفظ إعداد مكافأة عيد الميلاد التلقائية.'
            : 'تم إضافة قاعدة الأتمتة بنجاح!');
    }

    public function toggle(Request $request, Automation $automation): RedirectResponse
    {
        abort_unless($automation->merchant_id === $request->user()->merchant_id, 403);
        $automation->update(['is_active' => ! $automation->is_active]);

        return back()->with('success', 'تم تحديث حالة القاعدة.');
    }

    public function runNow(Request $request, Automation $automation): RedirectResponse
    {
        abort_unless($automation->merchant_id === $request->user()->merchant_id, 403);
        $count = $this->automationService->runAutomation($automation, now(), force: true);

        return back()->with('success', "تم تشغيل القاعدة ومعالجة {$count} بطاقة. راجعي سجل الإشعارات لمعرفة حالة كل محفظة.");
    }

    public function broadcast(Request $request): RedirectResponse
    {
        $merchant = $request->user()->merchant()->firstOrFail();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:300'],
        ]);

        $passes = CustomerPass::where('merchant_id', $merchant->id)
            ->where('status', 'active')
            ->get();

        $delivered = ['apple' => 0, 'google' => 0];
        foreach ($passes as $pass) {
            $results = $this->broadcaster->notifyPass($pass, $data['title'], $data['message']);
            $delivered['apple'] += $results['apple'];
            $delivered['google'] += (int) $results['google'];
        }

        if ($delivered['apple'] === 0 && $delivered['google'] === 0) {
            return back()->with('warning', 'لم يصل أي إشعار إلى Apple أو Google Wallet. تأكدي من تفعيل Production، وصحة الشهادات، وأن العميل أضاف الكارت إلى محفظته.');
        }

        return back()->with(
            'success',
            "تم الإرسال فعلياً إلى {$delivered['apple']} جهاز Apple و {$delivered['google']} بطاقة Google Wallet."
        );
    }

    public function destroy(Request $request, Automation $automation): RedirectResponse
    {
        abort_unless($automation->merchant_id === $request->user()->merchant_id, 403);
        $automation->delete();

        return back()->with('success', 'تم حذف قاعدة الأتمتة.');
    }
}
