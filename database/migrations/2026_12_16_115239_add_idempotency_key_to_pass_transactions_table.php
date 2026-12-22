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
        Schema::table('pass_transactions', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('note');
            $table->unique(['merchant_id', 'idempotency_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pass_transactions', function (Blueprint $table) {
            $table->dropUnique(['merchant_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
