<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_evaluation_prices', function (Blueprint $table): void {
            // Winner by item: at most one cell per line carries true. The
            // service derives awarded_total and recommended_quotation_id
            // from these flags, so neither is ever client-sent.
            $table->boolean('is_winner')->default(false)->after('expression');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_evaluation_prices', function (Blueprint $table): void {
            $table->dropColumn('is_winner');
        });
    }
};
