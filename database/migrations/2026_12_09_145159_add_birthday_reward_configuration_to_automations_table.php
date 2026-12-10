<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('automations', function (Blueprint $table) {
            $table->string('birthday_reward_type', 30)->nullable();
            $table->decimal('birthday_reward_value', 10, 2)->nullable();
            $table->string('birthday_reward_details')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('automations', function (Blueprint $table) {
            $table->dropColumn([
                'birthday_reward_type',
                'birthday_reward_value',
                'birthday_reward_details',
            ]);
        });
    }
};
