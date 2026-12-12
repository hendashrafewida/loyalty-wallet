<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('staff_members')->where(function ($query) {
            $query->whereNull('username')->orWhereNull('password_hash');
        })->get() as $staff) {
            DB::table('staff_members')->where('id', $staff->id)->update([
                'username' => $staff->username ?: 'cashier'.$staff->id,
                'password_hash' => $staff->password_hash ?: Hash::make('123456'),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('staff_members')->update([
            'username' => null,
            'password_hash' => null,
        ]);
    }
};
