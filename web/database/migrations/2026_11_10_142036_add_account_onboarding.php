<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('buyer_onboarded_at')->nullable();
        });
        Schema::create('buyer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('business_name')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('address_line')->nullable();
            $table->timestamp('location_step_completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('email_verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('code_hash');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('sent_at');
            $table->timestamps();
        });
        foreach (['buyer', 'supplier', 'admin'] as $portal) {
            Schema::create($portal.'_password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['buyer', 'supplier', 'admin'] as $portal) {
            Schema::dropIfExists($portal.'_password_reset_tokens');
        }
        Schema::dropIfExists('email_verification_codes');
        Schema::dropIfExists('buyer_profiles');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('buyer_onboarded_at'));
    }
};
