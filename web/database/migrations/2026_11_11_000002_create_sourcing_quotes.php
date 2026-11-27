<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sourcing_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_request_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('matched_by')->constrained('users');
            $table->string('category');
            $table->string('market');
            $table->text('reason');
            $table->timestamps();
            $table->unique(['material_request_id', 'supplier_id']);
        });
        Schema::create('sourcing_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_match_id')->constrained();
            $table->unsignedInteger('version');
            $table->json('terms');
            $table->timestamp('valid_until');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['sourcing_match_id', 'version']);
        });
        Schema::table('material_requests', function (Blueprint $table) {
            $table->unsignedInteger('sourcing_revision')->default(0);
            $table->foreignId('selected_quote_id')->nullable()->constrained('sourcing_quotes');
            $table->timestamp('accepted_at')->nullable();
            $table->json('accepted_terms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('material_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selected_quote_id');
            $table->dropColumn(['accepted_at', 'accepted_terms', 'sourcing_revision']);
        });
        Schema::dropIfExists('sourcing_quotes');
        Schema::dropIfExists('sourcing_matches');
    }
};
