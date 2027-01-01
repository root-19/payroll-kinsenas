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
        if (! Schema::hasColumn('bank_transactions', 'counterparty')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                // Who the money came from or went to, when the file says so.
                $table->string('counterparty', 200)->nullable()->after('description');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('bank_transactions', 'counterparty')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropColumn('counterparty');
            });
        }
    }
};
