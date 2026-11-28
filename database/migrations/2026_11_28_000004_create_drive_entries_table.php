<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índice de busca dos arquivos que já existem nas contas Google (fora da
 * pasta DriveCentral). Guarda apenas metadados: nome, caminho, tamanho e o
 * ID do Google para abrir o item no navegador. O conteúdo nunca é lido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_accounts', function (Blueprint $table) {
            // Contas conectadas antes desta versão só têm drive.file.
            $table->string('drive_scope', 120)->default('drive.file')->after('client_kind');
            $table->string('index_status', 16)->nullable()->after('last_error');
            $table->unsignedInteger('index_generation')->default(0)->after('index_status');
            $table->unsignedInteger('indexed_count')->nullable()->after('index_generation');
            $table->timestamp('indexed_at')->nullable()->after('indexed_count');
            $table->timestamp('index_started_at')->nullable()->after('indexed_at');
            $table->string('index_error', 500)->nullable()->after('index_started_at');
        });

        Schema::create('drive_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('google_account_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('generation');
            $table->string('drive_id', 200)->nullable();
            $table->string('name', 512);
            // Nome em minúsculas e sem acentos (busca igual no MySQL e no SQLite).
            $table->string('search_name', 512);
            $table->text('path');
            $table->boolean('is_dir')->default(false);
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('modified_at')->nullable();

            $table->index(['google_account_id', 'generation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_entries');

        Schema::table('google_accounts', function (Blueprint $table) {
            $table->dropColumn([
                'drive_scope', 'index_status', 'index_generation', 'indexed_count',
                'indexed_at', 'index_started_at', 'index_error',
            ]);
        });
    }
};
