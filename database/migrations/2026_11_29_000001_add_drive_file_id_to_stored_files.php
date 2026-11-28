<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            // ID do arquivo no Google Drive (abrir no visualizador do Google).
            $table->string('drive_file_id', 200)->nullable()->after('remote_path');
            // remote_path passa a ter nomes e pastas reais (pode ser longo).
            $table->string('remote_path', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stored_files', function (Blueprint $table) {
            $table->dropColumn('drive_file_id');
        });
    }
};
