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
        if (! Schema::hasColumn('bank_import_presets', 'headers')) {
            Schema::table('bank_import_presets', function (Blueprint $table) {
                // The column names of the file the setup was made for, so
                // that it is not used for a file with other columns.
                $table->json('headers')->nullable()->after('columns');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('bank_import_presets', 'headers')) {
            Schema::table('bank_import_presets', function (Blueprint $table) {
                $table->dropColumn('headers');
            });
        }
    }
};
