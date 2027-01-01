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
        // A first run stopped halfway on MySQL and left these tables behind, empty.
        $this->down();

        // Which column is which in the files of one bank account.
        Schema::create('bank_import_presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('account_label', 100);
            $table->unsignedSmallInteger('header_row');
            $table->string('date_order', 3);
            $table->json('columns');
            $table->timestamps();

            $table->unique(['company_id', 'account_label']);
        });

        // One uploaded file.
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('account_label', 100);
            // The first and last transaction date in the file.
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('original_filename', 150);
            // The name stays when the user is deleted.
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_by_name');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'account_label']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            // Copied from the statement: duplicates are checked per account.
            $table->string('account_label', 100);
            $table->date('transaction_date');
            $table->string('reference', 100)->nullable();
            $table->string('description', 500)->nullable();
            // Both are zero or more. Money out is a debit, money in a credit.
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->decimal('balance', 15, 2)->nullable();
            $table->string('status', 10)->default('open');
            $table->string('remarks', 500)->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status_changed_by_name')->nullable();
            $table->dateTime('status_changed_at')->nullable();
            // The row as it was in the file, by column name.
            $table->json('raw');
            $table->timestamps();

            $table->index(['company_id', 'transaction_date', 'id'], 'bank_tx_company_date_id_index');
            $table->index(['company_id', 'status', 'transaction_date'], 'bank_tx_company_status_date_index');
            $table->index(['company_id', 'reference']);
            $table->index(['company_id', 'credit']);
            $table->index(['company_id', 'debit']);
            // Named by hand: the generated name is over MySQL's 64 characters.
            $table->index(['company_id', 'account_label', 'transaction_date'], 'bank_tx_company_account_date_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('bank_import_presets');
    }
};
