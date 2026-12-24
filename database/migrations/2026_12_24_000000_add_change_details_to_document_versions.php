<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * version_number stays the order versions were added in. version_label is what people
     * see: "1.1" after a minor change, "2" after a major one. It's empty on versions added
     * before this, which show their number.
     */
    public function up(): void
    {
        foreach (['documents', 'document_versions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('version_label', 20)->nullable();
                $table->string('change_type', 10)->nullable();
                $table->text('change_notes')->nullable();
            });
        }

        Schema::table('document_reviews', function (Blueprint $table) {
            $table->string('version_label', 20)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['documents', 'document_versions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['version_label', 'change_type', 'change_notes']);
            });
        }

        Schema::table('document_reviews', function (Blueprint $table) {
            $table->dropColumn('version_label');
        });
    }
};
