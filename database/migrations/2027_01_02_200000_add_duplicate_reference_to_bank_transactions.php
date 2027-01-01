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
        Schema::table('bank_transactions', function (Blueprint $table) {
            // The reference in lower case, to find the same one again.
            $table->string('reference_key', 100)->nullable()->after('reference');
            // The earliest line of the company with the same reference.
            $table->foreignId('duplicate_of_id')->nullable()->after('remarks')
                ->constrained('bank_transactions', indexName: 'bank_tx_duplicate_of_fk')->nullOnDelete();

            $table->index(['company_id', 'reference_key'], 'bank_tx_company_refkey_index');
            $table->index(['company_id', 'duplicate_of_id'], 'bank_tx_company_dupof_index');
        });

        Schema::table('bank_statements', function (Blueprint $table) {
            // How many of the skipped lines were already Used or Done.
            $table->unsignedInteger('skipped_marked_count')->default(0)->after('skipped_count');
        });

        // Lines imported before this: later uploads are checked against them.
        DB::table('bank_transactions')->whereNotNull('reference')->update(['reference_key' => DB::raw('lower(trim(reference))')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bank_statements', function (Blueprint $table) {
            $table->dropColumn('skipped_marked_count');
        });

        Schema::table('bank_transactions', function (Blueprint $table) {
            $table->dropForeign('bank_tx_duplicate_of_fk');
            $table->dropIndex('bank_tx_company_refkey_index');
            $table->dropIndex('bank_tx_company_dupof_index');
            $table->dropColumn(['reference_key', 'duplicate_of_id']);
        });
    }
};
