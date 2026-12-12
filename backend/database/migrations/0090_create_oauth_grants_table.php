<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consents of the AI connection (OAuth 2.1, ADR 0025): one row each time a user gives an AI app access. First with a
 * one-time authorization code, then with an access token and a refresh token that rotates on every use. Only the
 * SHA-256 of a code or token is stored; the old refresh hash is kept to recognise reuse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('client_id_hash', 64);
            $table->string('client_name', 100);
            $table->string('redirect_uri', 300);
            $table->jsonb('scopes');
            $table->string('resource', 300);
            // Fingerprint of the password hash at the moment of consent: a new password ends the connection.
            $table->string('fingerprint', 64);
            $table->string('code_hash', 64);
            $table->string('code_challenge', 43);
            $table->timestampTz('code_expires_at');
            $table->timestampTz('code_used_at')->nullable();
            $table->string('access_hash', 64)->nullable();
            $table->timestampTz('access_expires_at')->nullable();
            $table->string('refresh_hash', 64)->nullable();
            $table->timestampTz('refresh_expires_at')->nullable();
            $table->string('previous_refresh_hash', 64)->nullable();
            $table->timestampTz('rotated_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'code_hash']);
            $table->index(['tenant_id', 'access_hash']);
            $table->index(['tenant_id', 'refresh_hash']);
            $table->index(['tenant_id', 'previous_refresh_hash']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_grants');
    }
};
