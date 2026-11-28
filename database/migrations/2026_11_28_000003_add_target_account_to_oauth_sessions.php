<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_sessions', function (Blueprint $table) {
            // Preenchido quando a sessão reautoriza uma conta existente.
            $table->foreignId('target_account_id')->nullable()->after('google_account_id')
                ->constrained('google_accounts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_account_id');
        });
    }
};
