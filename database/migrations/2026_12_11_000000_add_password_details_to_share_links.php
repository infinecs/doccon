<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep an encrypted copy of each share password so the people who manage the link
     * can see it again, and remember when it was set so old ones can be flagged.
     */
    public function up(): void
    {
        Schema::table('share_links', function (Blueprint $table) {
            $table->text('password_encrypted')->nullable()->after('password_hash');
            $table->timestamp('password_changed_at')->nullable()->after('password_encrypted');
        });

        // Best guess for existing passwords: they were set when the link was made.
        DB::table('share_links')
            ->whereNotNull('password_hash')
            ->update(['password_changed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('share_links', function (Blueprint $table) {
            $table->dropColumn(['password_encrypted', 'password_changed_at']);
        });
    }
};
