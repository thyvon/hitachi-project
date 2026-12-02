<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('status', 32)->default('draft')->index();
            $table->date('pr_date');
            $table->string('vendor_type', 32);
            $table->string('project_name')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('delivery_place')->nullable();
            $table->string('department', 32);
            $table->boolean('including_vat')->default(false);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->text('remark')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_request_lines', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('purchase_request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('code')->nullable();
            $table->string('description');
            $table->string('currency', 8)->default('USD');
            $table->decimal('qty', 18, 3)->default(1);
            $table->decimal('price_unit', 18, 2)->default(0);
            $table->decimal('amount', 18, 2)->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['purchase_request_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_lines');
        Schema::dropIfExists('purchase_requests');
    }
};
