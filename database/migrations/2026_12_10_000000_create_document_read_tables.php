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
        // Who has to confirm they've read a document: a person, or everyone in a team.
        Schema::create('document_read_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['document_id', 'user_id']);
            $table->unique(['document_id', 'team_id']);
        });

        // Kept, with the person's name, after their account is deleted.
        Schema::create('document_read_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->unsignedInteger('version_number');
            $table->timestamps();

            $table->unique(['document_id', 'user_id', 'version_number'], 'read_confirmations_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_email_read_request')->default(true)->after('notify_email_document_commented');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notify_email_read_request');
        });

        Schema::dropIfExists('document_read_confirmations');
        Schema::dropIfExists('document_read_requests');
    }
};
