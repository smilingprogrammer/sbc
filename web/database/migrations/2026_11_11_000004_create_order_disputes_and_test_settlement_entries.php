<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('direct_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('test_payment_amount_minor')->nullable();
        });
        Schema::create('order_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('direct_order_id')->constrained();
            $table->unsignedInteger('shipment_event');
            $table->unsignedInteger('affected_quantity');
            $table->unsignedBigInteger('held_minor');
            $table->string('status')->default('open')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->foreignId('proposed_by')->nullable()->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('response_due_at');
            $table->timestamp('closed_at')->nullable();
            $table->json('proposal')->nullable();
            $table->json('history');
            $table->timestamps();
            $table->unique(['direct_order_id', 'shipment_event']);
        });
        Schema::create('test_settlement_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('direct_order_id')->constrained();
            $table->foreignId('order_dispute_id')->nullable()->unique()->constrained();
            $table->string('kind');
            $table->string('status');
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('reference', 80)->nullable()->unique();
            $table->json('history');
            $table->timestamps();
            $table->index(['direct_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_settlement_entries');
        Schema::dropIfExists('order_disputes');
        Schema::table('direct_orders', fn (Blueprint $table) => $table->dropColumn('test_payment_amount_minor'));
    }
};
