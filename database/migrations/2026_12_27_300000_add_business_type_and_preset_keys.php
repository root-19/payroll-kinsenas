<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array PRESET_TABLES = ['departments', 'salary_grades', 'positions', 'work_shifts'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Decides which departments, positions and shifts are suggested.
            $table->string('business_type', 30)->nullable()->after('trade_name');
        });

        // Remembers which preset a record came from, so a renamed record is not
        // suggested again. Holidays and leave types already have this column.
        foreach (self::PRESET_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('preset_key', 60)->nullable();
                $table->unique(['company_id', 'preset_key']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::PRESET_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropUnique(['company_id', 'preset_key']);
                $table->dropColumn('preset_key');
            });
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('business_type');
        });
    }
};
