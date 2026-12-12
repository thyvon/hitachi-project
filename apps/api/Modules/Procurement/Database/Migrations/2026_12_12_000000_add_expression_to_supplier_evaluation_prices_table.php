<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_evaluation_prices', function (Blueprint $table): void {
            // The wide cell of F-PM06-03-05 is written by hand on the paper
            // form, so it is stored as typed. Empty means "derive it" — the
            // resource and the print service still fall back to qty × price.
            $table->string('expression', 500)->nullable()->after('line_total');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_evaluation_prices', function (Blueprint $table): void {
            $table->dropColumn('expression');
        });
    }
};
