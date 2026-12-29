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
        Schema::table('leave_types', function (Blueprint $table) {
            // yearly: a balance each year; event: days each time it happens;
            // none: no limit, such as leave without pay.
            $table->string('balance_basis', 10)->default('yearly')->after('days_per_year');
            // Off: only the employee's work days count, without holidays.
            $table->boolean('counts_calendar_days')->default(false)->after('balance_basis');

            // Company policy for leave with a yearly balance.
            $table->string('eligibility', 10)->default('regular')->after('counts_calendar_days');
            $table->unsignedTinyInteger('eligibility_months')->nullable()->after('eligibility');
            $table->string('first_year', 10)->default('full')->after('eligibility_months');
            $table->string('unused_policy', 10)->default('forfeit')->after('first_year');
            $table->decimal('carry_max_days', 5, 2)->nullable()->after('unused_policy');
            // MM-DD in the next year.
            $table->char('carry_expires', 5)->nullable()->after('carry_max_days');
        });

        // Leave types that were saved from the common list get the rules of
        // the law behind them. Others keep the defaults above.
        $rules = [
            'service-incentive' => ['eligibility' => 'months', 'eligibility_months' => 12, 'unused_policy' => 'cash'],
            'solo-parent' => ['eligibility' => 'months', 'eligibility_months' => 6],
            'maternity' => ['balance_basis' => 'event', 'counts_calendar_days' => true, 'eligibility' => 'everyone'],
            'paternity' => ['balance_basis' => 'event', 'eligibility' => 'everyone'],
            'vawc' => ['balance_basis' => 'event', 'eligibility' => 'everyone'],
            'special-women' => ['balance_basis' => 'event', 'counts_calendar_days' => true, 'eligibility' => 'everyone'],
        ];

        foreach ($rules as $key => $values) {
            DB::table('leave_types')->where('preset_key', $key)->update($values);
        }

        // Typed by hand, but clearly the same leave.
        foreach (['Maternity Leave' => 'maternity', 'Paternity Leave' => 'paternity', 'Service Incentive Leave' => 'service-incentive'] as $name => $key) {
            DB::table('leave_types')->whereNull('preset_key')->whereRaw('lower(name) = ?', [strtolower($name)])->update($rules[$key]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn([
                'balance_basis', 'counts_calendar_days', 'eligibility', 'eligibility_months', 'first_year',
                'unused_policy', 'carry_max_days', 'carry_expires',
            ]);
        });
    }
};
