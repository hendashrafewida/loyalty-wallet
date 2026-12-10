<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->timestamp('subscription_started_at')->nullable()->after('trial_ends_at');
            $table->timestamp('subscription_renews_at')->nullable()->after('subscription_started_at');
            $table->timestamp('renewal_reminder_sent_at')->nullable()->after('subscription_renews_at');
        });

        DB::table('merchants')->orderBy('id')->eachById(function (object $merchant): void {
            $startsAt = $merchant->created_at ?: now();
            $renewal = match ($merchant->subscription_status) {
                'trial' => $merchant->trial_ends_at,
                'active' => now()->addMonth(),
                default => $merchant->trial_ends_at,
            };

            DB::table('merchants')->where('id', $merchant->id)->update([
                'subscription_started_at' => $startsAt,
                'subscription_renews_at' => $renewal,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn([
                'subscription_started_at',
                'subscription_renews_at',
                'renewal_reminder_sent_at',
            ]);
        });
    }
};
