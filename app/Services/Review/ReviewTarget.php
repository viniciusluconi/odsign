<?php

namespace App\Services\Review;

use App\Models\Feature;

/**
 * O que uma revisão pela IA revisa: um módulo (funcionalidade, chave da tabela features), um módulo do app sem
 * chave de funcionalidade (chave "module.<nome>", catálogo em {@see AppModuleReviewCatalog}) ou uma integração
 * externa (chave "integration.<tipo>", catálogo em {@see IntegrationReviewCatalog}).
 * A execução é a mesma (ReviewAgent, ModuleReviewService); muda só o escopo do prompt e o arquivo
 * de registro da integridade.
 */
final class ReviewTarget
{
    public const INTEGRATION_PREFIX = 'integration.';

    /**
     * @param  list<string>  $terms  termos buscados no código para listar os pontos de partida
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $kind,
        public readonly string $scope,
        public readonly string $docPath,
        public readonly array $terms,
        public readonly string $guidance = '',
    ) {}

    public static function find(string $key): ?self
    {
        if (str_starts_with($key, self::INTEGRATION_PREFIX)) {
            return IntegrationReviewCatalog::target(substr($key, strlen(self::INTEGRATION_PREFIX)));
        }
        if (str_starts_with($key, AppModuleReviewCatalog::PREFIX)) {
            return AppModuleReviewCatalog::target(substr($key, strlen(AppModuleReviewCatalog::PREFIX)));
        }
        $feature = Feature::where('key', $key)->first();

        return $feature ? self::forFeature($feature) : null;
    }

    public static function forFeature(Feature $f): self
    {
        $terms = ["'{$f->key}'", "\"{$f->key}\""];
        if (str_starts_with($f->key, 'superadmin.')) {
            $terms[] = 'superadmin:'.substr($f->key, strlen('superadmin.'));
        }

        return new self(
            key: $f->key,
            name: $f->name,
            kind: 'module',
            scope: 'chave de funcionalidade "'.$f->key.'", '.($f->area === 'superadmin' ? 'módulo do painel Superadmin' : 'funcionalidade do app (área dos clientes)'),
            docPath: 'docs/modulos/'.str_replace(['.', '_'], '-', $f->key).'.md',
            terms: $terms,
        );
    }

    public function isIntegration(): bool
    {
        return $this->kind === 'integration';
    }

    /** "o módulo" / "a integração", para os textos do prompt. */
    public function noun(): string
    {
        return $this->isIntegration() ? 'a integração' : 'o módulo';
    }
}
