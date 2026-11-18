<?php

namespace App\Services\Review;

use App\Models\Feature;

/**
 * O que uma revisão pela IA revisa: um módulo (funcionalidade, chave da tabela features), um módulo do app sem
 * chave de funcionalidade (chave "module.<nome>", catálogo em {@see AppModuleReviewCatalog}), uma integração
 * externa (chave "integration.<tipo>", catálogo em {@see IntegrationReviewCatalog}) ou uma área da interface
 * (chave "ui.<nome>", catálogo em {@see InterfaceReviewCatalog}). A execução é a mesma (ReviewAgent,
 * ModuleReviewService); mudam o escopo do prompt, os pontos de partida e o arquivo de registro da integridade.
 */
final class ReviewTarget
{
    public const INTEGRATION_PREFIX = 'integration.';

    /**
     * @param  list<string>  $terms  termos buscados no código para listar os pontos de partida
     * @param  list<string>  $paths  pastas e arquivos do escopo, listados como pontos de partida (no lugar dos termos)
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $kind,
        public readonly string $scope,
        public readonly string $docPath,
        public readonly array $terms,
        public readonly string $guidance = '',
        public readonly array $paths = [],
    ) {}

    public static function find(string $key): ?self
    {
        if (str_starts_with($key, self::INTEGRATION_PREFIX)) {
            return IntegrationReviewCatalog::target(substr($key, strlen(self::INTEGRATION_PREFIX)));
        }
        if (str_starts_with($key, AppModuleReviewCatalog::PREFIX)) {
            return AppModuleReviewCatalog::target(substr($key, strlen(AppModuleReviewCatalog::PREFIX)));
        }
        if (str_starts_with($key, InterfaceReviewCatalog::PREFIX)) {
            return InterfaceReviewCatalog::target(substr($key, strlen(InterfaceReviewCatalog::PREFIX)));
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

    /**
     * Categoria (aba de Superadmin › Revisões de IA) de uma chave, sem consultar o banco.
     *
     * @return 'interface'|'app'|'superadmin'|'others'|'integrations'
     */
    public static function category(string $key): string
    {
        return match (true) {
            str_starts_with($key, InterfaceReviewCatalog::PREFIX) => 'interface',
            str_starts_with($key, self::INTEGRATION_PREFIX) => 'integrations',
            str_starts_with($key, AppModuleReviewCatalog::PREFIX) => 'others',
            str_starts_with($key, 'superadmin.') => 'superadmin',
            default => 'app',
        };
    }

    public function isIntegration(): bool
    {
        return $this->kind === 'integration';
    }

    public function isInterface(): bool
    {
        return $this->kind === 'interface';
    }

    /** "o módulo" / "a integração" / "a interface", para os textos do prompt. */
    public function noun(): string
    {
        return match ($this->kind) {
            'integration' => 'a integração',
            'interface' => 'a interface',
            default => 'o módulo',
        };
    }

    /** "íntegro" ou "íntegra", conforme o substantivo. */
    public function intact(): string
    {
        return $this->kind === 'module' ? 'íntegro' : 'íntegra';
    }
}
