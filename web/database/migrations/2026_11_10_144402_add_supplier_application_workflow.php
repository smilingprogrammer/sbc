<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('business_key')->nullable()->unique();
            $table->string('registry_key')->nullable()->unique();
            $table->string('source')->default('self_application');
            $table->string('country', 80)->nullable();
            $table->string('registration_reference')->nullable();
            $table->json('materials')->nullable();
            $table->json('markets')->nullable();
            $table->string('capacity')->nullable();
            $table->text('evidence_notes')->nullable();
            $table->json('approved_materials')->nullable();
            $table->json('approved_markets')->nullable();
            $table->text('decision_reason')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('supplier_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('business_key');
            $table->string('contact_name');
            $table->string('email');
            $table->text('message')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('active_email_key')->nullable()->unique();
            $table->string('active_business_key')->nullable()->unique();
            $table->string('status')->default('invited');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('audit_events', function (Blueprint $table) {
            $table->json('context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_events', fn (Blueprint $table) => $table->dropColumn('context'));
        Schema::dropIfExists('supplier_invitations');
        Schema::dropIfExists('supplier_documents');
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('assigned_reviewer_id');
            $table->dropColumn(['business_key', 'registry_key', 'source', 'country', 'registration_reference', 'materials', 'markets', 'capacity', 'evidence_notes', 'approved_materials', 'approved_markets', 'decision_reason', 'revision', 'submitted_at', 'reviewed_at']);
        });
    }
};
