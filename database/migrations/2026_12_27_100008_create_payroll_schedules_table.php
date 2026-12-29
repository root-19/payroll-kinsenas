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
        Schema::create('payroll_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency', 20);
            // Days of the month, for semi-monthly and monthly pay. 31 means the last day.
            $table->unsignedTinyInteger('first_cutoff_day')->nullable();
            $table->unsignedTinyInteger('first_pay_day')->nullable();
            $table->unsignedTinyInteger('second_cutoff_day')->nullable();
            $table->unsignedTinyInteger('second_pay_day')->nullable();
            // ISO weekday numbers, 1 (Monday) to 7 (Sunday), for weekly pay.
            $table->unsignedTinyInteger('cutoff_weekday')->nullable();
            $table->unsignedTinyInteger('pay_weekday')->nullable();
            $table->boolean('move_payday_earlier')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_schedules');
    }
};
