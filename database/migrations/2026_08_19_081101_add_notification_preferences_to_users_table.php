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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_email_pending_approval')->default(true)->after('last_login_at');
            $table->boolean('notify_email_document_reviewed')->default(true)->after('notify_email_pending_approval');
            $table->boolean('notify_email_folder_access_granted')->default(true)->after('notify_email_document_reviewed');
            $table->boolean('notify_email_document_commented')->default(true)->after('notify_email_folder_access_granted');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'notify_email_pending_approval',
                'notify_email_document_reviewed',
                'notify_email_folder_access_granted',
                'notify_email_document_commented',
            ]);
        });
    }
};
