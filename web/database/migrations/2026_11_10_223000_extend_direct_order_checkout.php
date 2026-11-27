<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_fee_minor')->nullable();
        });
        Schema::table('direct_orders', function (Blueprint $table) {
            $table->timestamp('stock_reserved_at')->nullable();
            $table->timestamp('test_payment_recorded_at')->nullable();
            $table->foreignId('test_payment_recorded_by')->nullable()->constrained('users');
            $table->string('test_payment_reference', 80)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('direct_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_payment_recorded_by');
            $table->dropUnique(['test_payment_reference']);
            $table->dropColumn(['stock_reserved_at', 'test_payment_recorded_at', 'test_payment_reference']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('delivery_fee_minor');
        });
    }
};
