<?php

use App\Services\FeatureManager;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Aplica o catálogo de lançamento (Rubrica, Firma, Selo, Chancela + anuais) uma única vez.
 * Renomeia os planos semeados antes (Essencial/Profissional/Empresarial). O plano "Interno" não é tocado.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PlanCatalogSeeder)->apply();
        app(FeatureManager::class)->flush();
    }

    public function down(): void
    {
        // Dado comercial: sem reversão automática (backup em /root/odsign-backups).
    }
};
