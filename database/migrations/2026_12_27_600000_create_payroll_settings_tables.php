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
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            // Which cut-offs of the month the contributions come from.
            $table->string('contribution_timing', 10);
            $table->timestamps();
        });

        // Pay rules of one employee. Without a row the defaults apply.
        Schema::create('payroll_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_minimum_wage_earner')->default(false);
            // Off for managers and others whom the premium rules do not cover.
            $table->boolean('earns_premiums')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_profiles');
        Schema::dropIfExists('payroll_settings');
    }
};
