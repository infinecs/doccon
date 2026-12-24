<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A top-level folder belongs to a team, and everything inside follows it. Folders from
     * before this have none, so only admins can add to them until one is chosen.
     */
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::table('users')->where('role', 'manager')->update(['role' => 'approver']);
        DB::table('users')->where('role', 'staff')->update(['role' => 'user']);
    }

    /**
     * People who were staff stay users: which ones they were isn't recorded.
     */
    public function down(): void
    {
        DB::table('users')->where('role', 'approver')->update(['role' => 'manager']);

        Schema::table('folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });
    }
};
