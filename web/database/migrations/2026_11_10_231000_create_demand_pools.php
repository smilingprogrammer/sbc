<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_pools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('demand_pools');
            $table->json('offer');
            $table->unsignedInteger('target');
            $table->unsignedInteger('buyer_minimum');
            $table->timestamp('deadline');
            $table->string('status')->default('open')->index();
            $table->timestamp('locked_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users');
            $table->timestamp('converted_at')->nullable();
            $table->string('closure_reason', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('pool_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demand_pool_id')->constrained();
            $table->foreignId('buyer_id')->constrained('users');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('amount_minor');
            $table->string('status')->default('pending');
            $table->timestamp('consented_at');
            $table->uuid('consent_id')->unique();
            $table->timestamp('test_funded_at')->nullable();
            $table->foreignId('test_funded_by')->nullable()->constrained('users');
            $table->foreignUuid('direct_order_id')->nullable()->unique()->constrained();
            $table->timestamps();
            $table->index(['demand_pool_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pool_contributions');
        Schema::dropIfExists('demand_pools');
    }
};
