<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('folders')->restrictOnDelete();
            $table->string('name', 200);
            $table->timestamps();

            $table->index(['parent_id', 'name']);
        });

        Schema::create('stored_files', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('folder_id')->nullable()->constrained('folders')->restrictOnDelete();
            $table->foreignId('google_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 200);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('received_bytes')->default(0);
            $table->string('remote_path', 255)->nullable();
            $table->string('status', 16);
            $table->string('error', 500)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('trashed_at')->nullable();
            $table->timestamps();

            $table->index(['folder_id', 'trashed_at']);
            $table->index(['google_account_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
        Schema::dropIfExists('folders');
    }
};
