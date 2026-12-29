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
        Schema::create('time_clock_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_enabled');
            // What to do with a punch away from every site: flag or block.
            $table->string('outside_rule', 10);
            // IP addresses or ranges of the office internet.
            $table->json('networks');
            $table->timestamps();
        });

        Schema::create('work_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('radius_m');
            $table->timestamps();
        });

        // One phone per employee. The row stays when the employee deletes the
        // passkey, so that only the owner can clear the way for another phone.
        Schema::create('clock_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('passkey_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            // When the employee agreed to the location notice.
            $table->dateTime('agreed_at');
            $table->timestamps();
        });

        // Rows are only added. Reviewing one is the only change allowed.
        Schema::create('clock_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('action', 3);
            // The server's clock, in UTC.
            $table->dateTime('punched_at');
            // The day the shift starts, also when it ends after midnight.
            $table->date('work_date');

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->foreignId('work_site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('site_name', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('place', 20);

            // Whether the time went into the attendance record, and why not.
            $table->boolean('is_applied');
            $table->string('note', 20)->nullable();
            $table->boolean('is_flagged');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();

            // SHA-256 of the challenge that was signed. Each one works once.
            $table->char('challenge_hash', 64)->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'punched_at']);
            $table->index(['employee_id', 'work_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clock_punches');
        Schema::dropIfExists('clock_phones');
        Schema::dropIfExists('work_sites');
        Schema::dropIfExists('time_clock_settings');
    }
};
