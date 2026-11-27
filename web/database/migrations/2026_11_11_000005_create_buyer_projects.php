<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users');
            $table->string('name', 180);
            $table->timestamps();
        });
        Schema::create('boq_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_project_id')->constrained();
            $table->string('material', 180);
            $table->text('specification');
            $table->unsignedInteger('quantity');
            $table->string('unit', 32);
            $table->foreignId('material_request_id')->nullable()->unique()->constrained();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boq_lines');
        Schema::dropIfExists('buyer_projects');
    }
};
