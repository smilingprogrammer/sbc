<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sourcing_matches', function (Blueprint $table) {
            $table->json('draft')->nullable();
        });
        Schema::table('material_requests', function (Blueprint $table) {
            $table->foreignUuid('direct_order_id')->nullable()->unique()->constrained();
            $table->foreignId('demand_pool_id')->nullable()->constrained();
        });
        Schema::create('order_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('direct_order_id')->unique()->constrained();
            $table->string('batch_reference');
            $table->unsignedInteger('packed_quantity');
            $table->json('plan')->nullable();
            $table->json('events');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipments');
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dropUnique(['direct_order_id']);
            $table->dropConstrainedForeignId('direct_order_id');
            $table->dropConstrainedForeignId('demand_pool_id');
        });
        Schema::table('sourcing_matches', fn (Blueprint $table) => $table->dropColumn('draft'));
    }
};
