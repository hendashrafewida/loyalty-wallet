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
        Schema::table('merchants', function (Blueprint $table) {
            $table->boolean('is_featured_demo')->default(false)->after('is_active');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('show_in_demo')->default(false)->after('last_visit_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('show_in_demo');
        });

        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn('is_featured_demo');
        });
    }
};
