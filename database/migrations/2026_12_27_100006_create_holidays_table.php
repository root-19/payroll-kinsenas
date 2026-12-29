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
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->date('date');
            $table->string('type', 30);
            // Set on holidays added from the national list, so adding it twice makes no duplicates.
            $table->string('preset_key', 60)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'date', 'name']);
            $table->unique(['company_id', 'preset_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};
