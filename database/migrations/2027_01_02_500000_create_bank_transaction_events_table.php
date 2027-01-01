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
        // What happened to one bank transaction, kept for good.
        Schema::create('bank_transaction_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained(indexName: 'bank_tx_events_company_fk')->cascadeOnDelete();
            $table->foreignId('bank_transaction_id')->constrained(indexName: 'bank_tx_events_line_fk')->cascadeOnDelete();
            // imported, status, remarks, reference_filled or flagged.
            $table->string('event', 30);
            $table->text('description');
            // The name stays when the user is deleted.
            $table->foreignId('user_id')->nullable()->constrained(indexName: 'bank_tx_events_user_fk')->nullOnDelete();
            $table->string('user_name');
            // Not a timestamp: MariaDB can change those when the row is updated.
            $table->dateTime('created_at');

            $table->index(['bank_transaction_id', 'id'], 'bank_tx_events_line_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_transaction_events');
    }
};
