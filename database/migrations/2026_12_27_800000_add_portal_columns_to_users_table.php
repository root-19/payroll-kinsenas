<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // owner or employee. Everyone who registered before is an owner.
            $table->string('role', 20)->default('owner');
            // An employee has at most one login.
            $table->foreignId('employee_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('portal_disabled_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Without a role these logins could not be told apart from owners.
        DB::table('users')->where('role', 'employee')->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropUnique(['employee_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'employee_id', 'portal_disabled_at']);
        });
    }
};
