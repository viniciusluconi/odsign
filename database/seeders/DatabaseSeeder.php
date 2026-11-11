<?php

namespace Database\Seeders;

use App\Services\FeatureManager;
use Illuminate\Database\Seeder;

/**
 * Dados de base (não fictícios): catálogo de funcionalidades e planos iniciais editáveis no Superadmin.
 * A conta e o Superadmin são criados pela tela /instalar.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(FeatureManager::class)->sync();

        $this->call(PlanCatalogSeeder::class);
    }
}
