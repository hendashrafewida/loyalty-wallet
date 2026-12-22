<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('staff_members', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false);
        });

        DB::table('staff_members')
            ->whereNotNull('password_hash')
            ->orderBy('id')
            ->chunkById(200, function ($staffMembers): void {
                foreach ($staffMembers as $staffMember) {
                    if (Hash::check('123456', $staffMember->password_hash)) {
                        DB::table('staff_members')
                            ->where('id', $staffMember->id)
                            ->update(['must_change_password' => true]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('staff_members', function (Blueprint $table) {
            $table->dropColumn('must_change_password');
        });
    }
};
