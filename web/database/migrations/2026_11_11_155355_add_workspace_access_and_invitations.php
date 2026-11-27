<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('team_owner_id')->nullable()->constrained('users');
            $table->timestamp('access_disabled_at')->nullable();
        });
        Schema::create('workspace_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('workspace', 20);
            $table->string('email');
            $table->string('role', 40);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->string('token_hash', 64)->unique();
            $table->string('active_email', 254)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_invitations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_owner_id');
            $table->dropColumn('access_disabled_at');
        });
    }
};
