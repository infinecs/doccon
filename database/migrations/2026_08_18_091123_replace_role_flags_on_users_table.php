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
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('user')->after('email');
        });

        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
        DB::table('users')->where('is_admin', false)->where('is_approver', true)->update(['role' => 'manager']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'is_approver']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('role');
            $table->boolean('is_approver')->default(false)->after('is_admin');
        });

        DB::table('users')->where('role', 'admin')->orWhere('role', 'superadmin')->update(['is_admin' => true]);
        DB::table('users')->where('role', 'manager')->update(['is_approver' => true]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
