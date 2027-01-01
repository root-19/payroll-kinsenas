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
        if (Schema::hasColumn('bank_transactions', 'description_match')) {
            return;
        }

        Schema::table('bank_transactions', function (Blueprint $table) {
            // The numbers in the description that tell one transaction from
            // another, the way a receipt reader may have seen them. A receipt
            // picture is matched on these and on the reference.
            $table->string('description_match', 500)->nullable()->after('reference_match');
        });

        DB::table('bank_transactions')->whereNotNull('description')->orderBy('id')
            ->select(['id', 'description'])
            ->chunkById(500, function ($lines): void {
                foreach ($lines as $line) {
                    DB::table('bank_transactions')->where('id', $line->id)
                        ->update(['description_match' => self::tokens((string) $line->description)]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('bank_transactions', 'description_match')) {
            Schema::table('bank_transactions', function (Blueprint $table) {
                $table->dropColumn('description_match');
            });
        }
    }

    /**
     * A copy of BankTransaction::descriptionKey() as it was when this
     * migration was written.
     */
    private static function tokens(string $description): ?string
    {
        $pieces = preg_split('/[^A-Z0-9]+/', strtoupper($description), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = $pieces;
        $run = [];

        // A number printed in pieces also counts as one.
        foreach ([...$pieces, ''] as $piece) {
            if ($piece !== '' && ctype_digit($piece)) {
                $run[] = $piece;

                continue;
            }

            if (count($run) > 1) {
                $tokens[] = implode('', $run);
            }

            $run = [];
        }

        $tokens = array_filter($tokens, fn (string $token) => strlen($token) >= 8 && preg_match_all('/\d/', $token) >= 2);

        return $tokens === [] ? null : substr(strtr(implode(' ', array_unique($tokens)), 'OILSB', '01158'), 0, 500);
    }
};
