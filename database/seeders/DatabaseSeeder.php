<?php

namespace Database\Seeders;

use App\Models\Plan;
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

        Plan::firstOrCreate(['name' => 'Essencial'], ['price' => 39.90, 'cycle' => 'monthly', 'max_users' => 2, 'max_envelopes_month' => 30, 'max_storage_mb' => 1024, 'active' => true]);
        Plan::firstOrCreate(['name' => 'Profissional'], ['price' => 99.90, 'cycle' => 'monthly', 'max_users' => 10, 'max_envelopes_month' => 300, 'max_storage_mb' => 10240, 'active' => true]);
        Plan::firstOrCreate(['name' => 'Empresarial'], ['price' => 2990.00, 'cycle' => 'yearly', 'max_users' => null, 'max_envelopes_month' => null, 'max_storage_mb' => null, 'active' => true]);
    }
}
