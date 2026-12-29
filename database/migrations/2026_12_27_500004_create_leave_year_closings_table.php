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
        Schema::create('leave_year_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // A year closes once.
            $table->unique(['company_id', 'year']);
        });

        // What happened to each person's unused days. Never changed afterwards.
        Schema::create('leave_year_closing_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_year_closing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->decimal('unused_days', 5, 2);
            $table->decimal('carried_days', 5, 2)->default(0);
            $table->decimal('cash_days', 5, 2)->default(0);
            $table->decimal('forfeited_days', 5, 2)->default(0);
            // What the leave type's policy gave before the owner's changes.
            $table->string('policy', 10);
            $table->boolean('was_edited')->default(false);
            // Payroll fills this in when it pays the cash days.
            $table->timestamp('cash_paid_at')->nullable();
            $table->timestamps();

            $table->unique(['leave_year_closing_id', 'employee_id', 'leave_type_id'], 'leave_closing_lines_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_year_closing_lines');
        Schema::dropIfExists('leave_year_closings');
    }
};
