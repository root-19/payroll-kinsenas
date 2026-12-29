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
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('frequency', 20);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('payday');
            // YYYY-MM of the cut-off. Contributions belong to this month.
            $table->char('contribution_month', 7);
            // Place of the cut-off among those that end in that month.
            $table->unsignedTinyInteger('month_position')->default(1);
            $table->unsignedTinyInteger('month_periods')->default(1);
            $table->string('contribution_timing', 10);
            $table->string('status', 20);
            // The owner's answer for days without attendance. Null until given.
            $table->string('unrecorded_as', 10)->nullable();
            $table->boolean('includes_leave_cash')->default(true);

            $table->unsignedInteger('headcount')->default(0);
            $table->unsignedInteger('unrecorded_days')->default(0);
            $table->unsignedInteger('warning_count')->default(0);
            $table->unsignedInteger('negative_count')->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            $table->decimal('deductions', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);
            $table->decimal('employer_contributions', 14, 2)->default(0);
            // Changes with any input, so that approval sees stale figures.
            $table->char('fingerprint', 64)->nullable();
            // Company details as printed on the payslips.
            $table->json('company_snapshot')->nullable();

            $table->timestamp('computed_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            // One run per period and frequency.
            $table->unique(['company_id', 'type', 'frequency', 'period_start', 'period_end'], 'payroll_runs_period_unique');
            $table->index(['company_id', 'status', 'payday']);
            $table->index(['company_id', 'contribution_month']);
        });

        // Who did what and when. Rows are only added.
        Schema::create('payroll_run_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('event', 20);
            $table->string('reason', 500)->nullable();
            $table->decimal('net', 14, 2);
            $table->timestamps();
        });

        // Changes made by hand. They belong to the run and the employee, so
        // working the payroll out again leaves them alone.
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('label', 100)->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('tax_treatment', 20)->nullable();
            // The loan whose deduction waits for a later payroll.
            $table->foreignId('payroll_loan_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['payroll_run_id', 'employee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_run_events');
        Schema::dropIfExists('payroll_runs');
    }
};
