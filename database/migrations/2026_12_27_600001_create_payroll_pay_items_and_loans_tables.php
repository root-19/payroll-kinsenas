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
        // Allowances and bonuses, every payroll or once.
        Schema::create('payroll_pay_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('label', 100);
            // For each payroll, not each month.
            $table->decimal('amount', 14, 2);
            $table->string('tax_treatment', 20);
            $table->boolean('is_recurring');
            // A one-off is paid in the period that holds this date.
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'employee_id']);
        });

        Schema::create('payroll_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('label', 100)->nullable();
            // What is to be collected from the first deduction on.
            $table->decimal('amount', 14, 2);
            // Per payroll.
            $table->decimal('amortization', 14, 2);
            // Always the amount less the ledger entries.
            $table->decimal('balance', 14, 2);
            $table->date('starts_on');
            $table->boolean('is_paused')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'employee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_loans');
        Schema::dropIfExists('payroll_pay_items');
    }
};
