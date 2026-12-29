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
        // One employee in one run, with a copy of everything it was worked
        // out from.
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();

            $table->string('employee_number', 50);
            $table->string('employee_name');
            $table->string('list_name');
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('department')->nullable();
            $table->string('position')->nullable();
            $table->string('salary_type', 20);
            $table->decimal('monthly_rate', 14, 2);
            $table->decimal('daily_rate', 14, 2);
            $table->decimal('hourly_rate', 14, 2);
            $table->decimal('work_days_per_year', 4, 1);
            $table->boolean('is_minimum_wage_earner')->default(false);
            // Last four digits of the government and bank numbers.
            $table->json('masked_numbers')->nullable();

            // Basic salary earned, the base of the 13th month pay.
            $table->decimal('basic_earned', 14, 2)->default(0);
            $table->decimal('gross', 14, 2)->default(0);
            // 13th month pay and other benefits under the yearly limit.
            $table->decimal('benefits', 14, 2)->default(0);
            $table->decimal('taxable', 14, 2)->default(0);
            $table->decimal('deductions', 14, 2)->default(0);
            $table->decimal('net', 14, 2)->default(0);

            // SSS leaves out the provident fund (MPF), which has its own columns.
            $table->decimal('sss_employee', 14, 2)->default(0);
            $table->decimal('sss_employer', 14, 2)->default(0);
            $table->decimal('sss_ec', 14, 2)->default(0);
            $table->decimal('mpf_employee', 14, 2)->default(0);
            $table->decimal('mpf_employer', 14, 2)->default(0);
            $table->decimal('philhealth_employee', 14, 2)->default(0);
            $table->decimal('philhealth_employer', 14, 2)->default(0);
            $table->decimal('pagibig_employee', 14, 2)->default(0);
            $table->decimal('pagibig_employer', 14, 2)->default(0);
            $table->decimal('withholding_tax', 14, 2)->default(0);

            $table->unsignedInteger('unrecorded_days')->default(0);
            // Days, minutes and warnings behind the figures.
            $table->json('days')->nullable();
            $table->json('warnings')->nullable();
            // Totals of the year, filled in on approval.
            $table->json('year_to_date')->nullable();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index(['employee_id', 'payroll_run_id']);
            $table->index(['payroll_run_id', 'list_name']);
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_item_id')->constrained()->cascadeOnDelete();
            // earning, deduction or contribution
            $table->string('section', 20);
            $table->string('code', 30);
            $table->string('label', 150);
            // How it was worked out, such as "2 h x 119.81 x 125%".
            $table->string('detail', 500)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('tax_treatment', 20)->nullable();
            $table->foreignId('payroll_loan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('leave_year_closing_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payroll_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'code']);
        });

        // The ledger of a loan. Rows are only added: a reversal is a new row.
        Schema::create('payroll_loan_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->date('entry_date');
            // Positive lowers the balance, negative raises it again.
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_loan_entries');
        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payroll_items');
    }
};
