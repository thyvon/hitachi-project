<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_evaluations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('status', 32)->default('draft')->index();
            $table->string('subject');
            $table->date('evaluation_date');
            $table->text('note')->nullable();
            // FK added below: quotations are created after this table.
            $table->ulid('recommended_quotation_id')->nullable();
            $table->decimal('awarded_total', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('supplier_evaluation_quotations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('supplier_evaluation_id')->constrained('supplier_evaluations')->cascadeOnDelete();
            $table->string('supplier_name');
            $table->string('payment_terms')->nullable();
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['supplier_evaluation_id', 'position']);
        });

        Schema::create('supplier_evaluation_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('supplier_evaluation_id')->constrained('supplier_evaluations')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->text('description');
            $table->decimal('qty', 18, 3)->default(0);
            $table->text('remark')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['supplier_evaluation_id', 'position']);
        });

        Schema::create('supplier_evaluation_prices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('supplier_evaluation_id')->constrained('supplier_evaluations')->cascadeOnDelete();
            $table->ulid('supplier_evaluation_quotation_id')->constrained('supplier_evaluation_quotations')->cascadeOnDelete();
            $table->ulid('supplier_evaluation_line_id')->constrained('supplier_evaluation_lines')->cascadeOnDelete();
            // The only user-entered number in the cell; line_total is derived.
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->decimal('line_total', 18, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['supplier_evaluation_quotation_id', 'supplier_evaluation_line_id'],
                'supplier_eval_prices_quotation_line_unique',
            );
        });

        // The recommended supplier points at a quotation of the same
        // evaluation, so the constraint can only be declared once both
        // tables exist. nullOnDelete: dropping the quotation simply clears
        // the recommendation rather than the document.
        Schema::table('supplier_evaluations', function (Blueprint $table): void {
            $table->foreign('recommended_quotation_id')
                ->references('id')
                ->on('supplier_evaluation_quotations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_evaluations', function (Blueprint $table): void {
            $table->dropForeign(['recommended_quotation_id']);
        });

        Schema::dropIfExists('supplier_evaluation_prices');
        Schema::dropIfExists('supplier_evaluation_lines');
        Schema::dropIfExists('supplier_evaluation_quotations');
        Schema::dropIfExists('supplier_evaluations');
    }
};
