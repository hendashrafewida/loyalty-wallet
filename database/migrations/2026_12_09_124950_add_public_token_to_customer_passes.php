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
        Schema::table('customer_passes', function (Blueprint $table) {
            $table->string('public_token', 64)->nullable()->after('serial_number');
        });

        DB::table('customer_passes')->orderBy('id')->eachById(function (object $pass): void {
            do {
                $token = bin2hex(random_bytes(32));
            } while (DB::table('customer_passes')->where('public_token', $token)->exists());

            DB::table('customer_passes')->where('id', $pass->id)->update(['public_token' => $token]);
        });

        Schema::table('customer_passes', function (Blueprint $table) {
            $table->unique('public_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_passes', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn('public_token');
        });
    }
};
