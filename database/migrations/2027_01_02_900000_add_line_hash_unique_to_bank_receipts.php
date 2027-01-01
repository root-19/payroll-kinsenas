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
        if (! Schema::hasIndex('bank_receipts', 'bank_receipts_line_hash_unique')) {
            Schema::table('bank_receipts', function (Blueprint $table) {
                // Two requests at the same moment cannot attach one picture
                // to one line twice.
                $table->unique(['bank_transaction_id', 'file_hash'], 'bank_receipts_line_hash_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasIndex('bank_receipts', 'bank_receipts_line_hash_unique')) {
            Schema::table('bank_receipts', function (Blueprint $table) {
                $table->dropUnique('bank_receipts_line_hash_unique');
            });
        }
    }
};
