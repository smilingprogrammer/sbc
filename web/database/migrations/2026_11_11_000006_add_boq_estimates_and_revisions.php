<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boq_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('estimated_unit_minor')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->json('revision_history')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('boq_lines', fn (Blueprint $table) => $table->dropColumn(['estimated_unit_minor', 'revision', 'revision_history']));
    }
};
