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
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            // The day the shift starts, also when it ends after midnight.
            $table->date('work_date');
            $table->string('status', 20);

            // HH:MM, Philippine time.
            $table->char('time_in', 5)->nullable();
            $table->char('break_out', 5)->nullable();
            $table->char('break_in', 5)->nullable();
            $table->char('time_out', 5)->nullable();
            $table->string('remarks')->nullable();

            // A copy of the shift, holiday and leave, so that changing those
            // later leaves recorded days as they were.
            $table->foreignId('work_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('shift_name', 100)->nullable();
            $table->char('shift_starts_at', 5)->nullable();
            $table->char('shift_ends_at', 5)->nullable();
            $table->unsignedSmallInteger('shift_break_minutes')->nullable();
            $table->unsignedSmallInteger('shift_grace_minutes')->nullable();
            $table->boolean('is_rest_day')->default(false);
            $table->string('holiday_name', 150)->nullable();
            $table->string('holiday_type', 30)->nullable();
            $table->string('leave_name', 100)->nullable();
            $table->boolean('is_half_day_leave')->default(false);

            // Worked minutes leave out overtime, which counts once approved.
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('undertime_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            // Empty when there is no overtime to decide on.
            $table->string('overtime_status', 20)->nullable();
            $table->timestamp('overtime_decided_at')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
            $table->index(['company_id', 'work_date']);
            $table->index(['company_id', 'overtime_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
