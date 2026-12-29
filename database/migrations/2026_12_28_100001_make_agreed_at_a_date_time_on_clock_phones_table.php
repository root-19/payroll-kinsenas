<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The table was first made with a TIMESTAMP, which MariaDB may set to the
     * current time on every update. The moment of consent must not move.
     * Nothing changes where the column is a DATETIME already.
     */
    public function up(): void
    {
        Schema::table('clock_phones', function (Blueprint $table) {
            $table->dateTime('agreed_at')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The column stays a DATETIME, as in the migration that makes the table.
    }
};
