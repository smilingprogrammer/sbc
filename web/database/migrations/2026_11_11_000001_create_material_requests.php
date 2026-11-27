<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users');
            $table->string('material', 180);
            $table->text('specification');
            $table->unsignedInteger('quantity');
            $table->string('unit', 32);
            $table->string('destination', 255);
            $table->date('needed_on');
            $table->text('substitutions')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status')->default('submitted')->index();
            $table->timestamps();
        });
        Schema::create('material_request_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_request_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->string('status');
            $table->text('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_request_updates');
        Schema::dropIfExists('material_requests');
    }
};
