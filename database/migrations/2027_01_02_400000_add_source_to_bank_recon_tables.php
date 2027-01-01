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
        if (! Schema::hasColumn('bank_statements', 'source')) {
            Schema::table('bank_statements', function (Blueprint $table) {
                // The kind of file: csv, xlsx or pdf. Empty for earlier uploads.
                $table->string('source', 10)->nullable()->after('original_filename');
                // Lines of this file that an earlier PDF already had, and that
                // got their reference number from this file.
                $table->unsignedInteger('matched_count')->default(0)->after('skipped_marked_count');
            });
        }

        if (! Schema::hasColumn('bank_transactions', 'source')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                // A line from a PDF has no reference number of the bank.
                $table->string('source', 10)->nullable()->after('account_label');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('bank_transactions', 'source')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }

        if (Schema::hasColumn('bank_statements', 'source')) {
            Schema::table('bank_statements', function (Blueprint $table) {
                $table->dropColumn(['source', 'matched_count']);
            });
        }
    }
};
