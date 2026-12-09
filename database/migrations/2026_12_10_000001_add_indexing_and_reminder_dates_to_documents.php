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
        Schema::table('documents', function (Blueprint $table) {
            // When reading the current file's text was last tried, whether or not it worked.
            $table->timestamp('content_indexed_at')->nullable()->after('content');
            // When approvers were last told that something here is waiting for them.
            $table->timestamp('approvers_notified_at')->nullable()->after('rejection_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['content_indexed_at', 'approvers_notified_at']);
        });
    }
};
