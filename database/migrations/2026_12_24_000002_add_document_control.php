<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Document codes and titles, review dates, and retiring documents. Everything here is
     * empty to begin with, so nothing changes for existing files until somebody fills it in.
     */
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            // Empty follows the parent folder; 0 means no review dates here.
            $table->unsignedSmallInteger('review_months')->nullable();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->string('code', 50)->nullable()->index();
            $table->string('title')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->foreignId('last_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('review_reminded_at')->nullable();
            $table->timestamp('obsolete_at')->nullable()->index();
            $table->foreignId('obsolete_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('obsolete_reason')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('documents')->nullOnDelete();
        });

        Schema::table('document_activities', function (Blueprint $table) {
            $table->text('note')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_email_review_due')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_email_review_due'));
        Schema::table('document_activities', fn (Blueprint $table) => $table->dropColumn('note'));

        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaced_by_id');
            $table->dropConstrainedForeignId('obsolete_by');
            $table->dropConstrainedForeignId('last_reviewed_by');
            $table->dropIndex(['obsolete_at']);
            $table->dropIndex(['code']);
            $table->dropColumn(['code', 'title', 'last_reviewed_at', 'review_reminded_at', 'obsolete_at', 'obsolete_reason']);
        });

        Schema::table('folders', fn (Blueprint $table) => $table->dropColumn('review_months'));
    }
};
