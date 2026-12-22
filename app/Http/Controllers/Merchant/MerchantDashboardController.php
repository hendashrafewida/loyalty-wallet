<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerPass;
use App\Models\Merchant;
use App\Models\MerchantMonthlyUsage;
use App\Models\NotificationLog;
use App\Models\PassTransaction;
use App\Services\Wallet\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MerchantDashboardController extends Controller
{
    public function __construct(private QrCodeService $qrCode) {}

    public function index(Request $request, ?Merchant $merchantRoute = null): View
    {
        $merchant = $request->user()->merchant()->with(['plan', 'activeProgram', 'branches'])->firstOrFail();
        $routeMerchant = $merchantRoute ?? $request->route('merchant');
        abort_unless(
            $routeMerchant === null
            || ($routeMerchant instanceof Merchant && $routeMerchant->id === $merchant->id)
            || (is_string($routeMerchant) && $routeMerchant === $merchant->slug),
            404
        );

        $totalCustomers = Customer::where('merchant_id', $merchant->id)->count();
        $returningCustomers = Customer::where('merchant_id', $merchant->id)->where('total_visits', '>=', 2)->count();
        $retentionRate = $totalCustomers > 0 ? round(($returningCustomers / $totalCustomers) * 100, 1) : 0;

        $totalPasses = CustomerPass::where('merchant_id', $merchant->id)->count();
        $totalVisits = PassTransaction::where('merchant_id', $merchant->id)->whereIn('type', ['earn_stamp', 'earn_points', 'earn_cashback'])->count();
        $pushesThisMonth = MerchantMonthlyUsage::query()
            ->where('merchant_id', $merchant->id)
            ->whereDate('period_start', now()->startOfMonth())
            ->value('wallet_pushes_count') ?? 0;

        $platformBreakdown = CustomerPass::where('merchant_id', $merchant->id)
            ->selectRaw("COALESCE(wallet_platform, 'web') as platform, COUNT(*) as total")
            ->groupBy('platform')
            ->pluck('total', 'platform');

        $topCustomers = Customer::where('merchant_id', $merchant->id)
            ->orderByDesc('total_visits')
            ->take(5)
            ->get();

        $branchStats = $merchant->branches()
            ->withCount('transactions')
            ->get()
            ->map(function ($branch) {
                return [
                    'name' => $branch->name,
                    'visits' => $branch->transactions_count,
                    'is_active' => $branch->is_active,
                ];
            });

        $peakHours = array_fill(0, 24, 0);
        $hourExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', created_at) AS INTEGER)"
            : 'HOUR(created_at)';
        $hourlyTransactions = PassTransaction::query()
            ->where('merchant_id', $merchant->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw("{$hourExpression} as hour, COUNT(*) as total")
            ->groupBy('hour')
            ->pluck('total', 'hour');
        foreach ($hourlyTransactions as $hour => $total) {
            $peakHours[(int) $hour] = (int) $total;
        }

        $joinUrl = url("/join/{$merchant->slug}");
        $subscriptionNotifications = NotificationLog::where('merchant_id', $merchant->id)
            ->where('channel', 'dashboard_subscription')
            ->latest('sent_at')
            ->take(3)
            ->get();

        return view('merchant.dashboard', [
            'merchant' => $merchant,
            'program' => $merchant->activeProgram,
            'totalCustomers' => $totalCustomers,
            'retentionRate' => $retentionRate,
            'totalPasses' => $totalPasses,
            'totalVisits' => $totalVisits,
            'pushesThisMonth' => $pushesThisMonth,
            'platformBreakdown' => $platformBreakdown,
            'topCustomers' => $topCustomers,
            'branchStats' => $branchStats,
            'peakHours' => $peakHours,
            'joinUrl' => $joinUrl,
            'joinQrSvg' => $this->qrCode->svg($joinUrl, 6),
            'subscriptionNotifications' => $subscriptionNotifications,
        ]);
    }

    public function standee(Request $request): View
    {
        $merchant = $request->user()->merchant()->with('activeProgram')->firstOrFail();
        $program = $merchant->activeProgram;
        abort_unless($program, 404, 'لا يوجد برنامج ولاء نشط لهذا المتجر.');
        $joinUrl = url("/join/{$merchant->slug}");

        return view('merchant.standee', [
            'merchant' => $merchant,
            'program' => $program,
            'joinUrl' => $joinUrl,
            'joinQrSvg' => $this->qrCode->svg($joinUrl, 10),
        ]);
    }
}
