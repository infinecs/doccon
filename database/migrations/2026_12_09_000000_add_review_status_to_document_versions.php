<?php

use App\Models\User;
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
        Schema::table('document_versions', function (Blueprint $table) {
            $table->string('status')->default('withdrawn')->after('size');
            $table->foreignId('reviewed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('rejection_reason')->nullable()->after('reviewed_at');
            $table->timestamp('uploaded_at')->nullable()->after('uploaded_by');

            $table->index(['document_id', 'status']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('version_uploaded_by')->nullable()->after('current_version')->constrained('users')->nullOnDelete();
            $table->timestamp('version_uploaded_at')->nullable()->after('version_uploaded_by');
        });

        Schema::table('document_reviews', function (Blueprint $table) {
            $table->unsignedInteger('version_number')->nullable()->after('document_name');
        });

        $this->backfillExistingVersions();
    }

    /**
     * Work out what happened to versions archived before their status was recorded. Each
     * was uploaded when the one before it was archived, so its review is the last one made
     * between then and its own archiving. Super admins' uploads never needed a review.
     * Anything else stays "withdrawn", which only the owner and approvers can open.
     */
    protected function backfillExistingVersions(): void
    {
        $superAdmins = DB::table('users')->where('role', User::ROLE_SUPERADMIN)->pluck('id')->all();

        foreach (DB::table('document_versions')->distinct()->pluck('document_id') as $documentId) {
            $uploadedAt = DB::table('documents')->where('id', $documentId)->value('created_at');

            foreach (DB::table('document_versions')->where('document_id', $documentId)->orderBy('version_number')->get() as $version) {
                $review = DB::table('document_reviews')
                    ->where('document_id', $documentId)
                    ->whereBetween('created_at', [$uploadedAt, $version->created_at])
                    ->orderByDesc('id')
                    ->first();

                $fallback = in_array($version->uploaded_by, $superAdmins) ? 'approved' : 'withdrawn';

                DB::table('document_versions')->where('id', $version->id)->update([
                    'status' => $review->decision ?? $fallback,
                    'reviewed_by' => $review->reviewer_id ?? null,
                    'reviewed_at' => $review->created_at ?? null,
                    'rejection_reason' => $review->reason ?? null,
                    'uploaded_at' => $uploadedAt,
                ]);

                $uploadedAt = $version->created_at;
            }

            DB::table('documents')->where('id', $documentId)->update(['version_uploaded_at' => $uploadedAt]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('document_reviews', function (Blueprint $table) {
            $table->dropColumn('version_number');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('version_uploaded_by');
            $table->dropColumn('version_uploaded_at');
        });

        Schema::table('document_versions', function (Blueprint $table) {
            // MySQL needs an index on document_id for its foreign key; the version_number one covers it.
            $table->dropIndex(['document_id', 'status']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'reviewed_at', 'rejection_reason', 'uploaded_at']);
        });
    }
};
