<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * O Drive Central não cria usuários por seed: o administrador é criado
     * no assistente de primeiro acesso (/setup), sem senha padrão.
     */
    public function run(): void
    {
        //
    }
}
