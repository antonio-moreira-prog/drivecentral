<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('remote_name', 32)->unique();
            $table->string('label', 120);
            $table->string('email')->nullable();
            $table->string('client_kind', 16)->default('rclone');
            $table->string('status', 16)->default('connected');
            $table->unsignedBigInteger('quota_total')->nullable();
            $table->unsignedBigInteger('quota_used')->nullable();
            $table->unsignedBigInteger('quota_free')->nullable();
            $table->unsignedBigInteger('quota_trashed')->nullable();
            $table->timestamp('quota_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('oauth_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('remote_name', 32);
            $table->string('label', 120)->nullable();
            $table->string('status', 16);
            $table->string('auth_url', 255)->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('google_account_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('oauth_sessions');
        Schema::dropIfExists('google_accounts');
    }
};
