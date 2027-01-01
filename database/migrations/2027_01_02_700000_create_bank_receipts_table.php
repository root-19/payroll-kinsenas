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
        if (! Schema::hasColumn('bank_transactions', 'reference_match')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                // The reference as a receipt reader may have seen it: capitals
                // and digits only, with O, I, L, S and B read as 0, 1, 1, 5 and 8.
                $table->string('reference_match', 100)->nullable()->after('reference_key');
            });

            DB::table('bank_transactions')->whereNotNull('reference')->orderBy('id')
                ->select(['id', 'reference'])
                ->chunkById(500, function ($lines): void {
                    foreach ($lines as $line) {
                        $letters = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $line->reference));

                        DB::table('bank_transactions')->where('id', $line->id)
                            ->update(['reference_match' => substr(strtr($letters, 'OILSB', '01158'), 0, 100)]);
                    }
                });
        }

        if (! Schema::hasTable('bank_receipts')) {
            // The picture of a payment that a buyer sent, kept with the bank
            // line it was matched to.
            Schema::create('bank_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained(indexName: 'bank_receipts_company_fk')->cascadeOnDelete();
                $table->foreignId('bank_transaction_id')->constrained(indexName: 'bank_receipts_line_fk')->cascadeOnDelete();
                // On the private disk, under a random name.
                $table->string('path', 120);
                // SHA-256 of the file, to notice the same picture coming twice.
                $table->char('file_hash', 64);
                $table->string('mime_type', 30);
                $table->unsignedInteger('size');
                // The name stays when the user is deleted.
                $table->foreignId('uploaded_by')->nullable()->constrained('users', indexName: 'bank_receipts_user_fk')->nullOnDelete();
                $table->string('uploaded_by_name');
                $table->timestamps();

                $table->index(['company_id', 'file_hash'], 'bank_receipts_company_hash_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_receipts');

        if (Schema::hasColumn('bank_transactions', 'reference_match')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropColumn('reference_match');
            });
        }
    }
};
