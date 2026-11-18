<?php

namespace App\Services\Review;

use App\Models\Feature;

/**
 * Tudo o que pode ser revisado pela IA, organizado nas abas de Superadmin › Revisões de IA: Interface (UI/UX), as
 * funcionalidades do app e os módulos do Superadmin (chaves da tabela features), os outros módulos do app e as
 * integrações. Item novo entra no catálogo da categoria ({@see InterfaceReviewCatalog}, {@see AppModuleReviewCatalog},
 * {@see IntegrationReviewCatalog}) ou, se for funcionalidade, no FeatureManager.
 */
final class ReviewCatalog
{
    /** Categorias na ordem das abas, do mais amplo (a interface inteira) ao mais específico. */
    public const CATEGORIES = [
        'interface' => [
            'label' => 'Interface',
            'description' => 'Revisões de UI/UX que atravessam o produto: componentes centralizados, Superadmin, app, assinatura, celular e acessibilidade. A revisão completa passa por todas, uma por vez.',
        ],
        'app' => [
            'label' => 'Funcionalidades',
            'description' => 'Funcionalidades do app com chave, as que se ligam por plano, conta ou usuário em Funcionalidades. Registro em docs/modulos.',
        ],
        'superadmin' => [
            'label' => 'Superadmin',
            'description' => 'Módulos do painel Superadmin, os que se dão a cada membro da equipe. Registro em docs/modulos.',
        ],
        'others' => [
            'label' => 'Outros módulos',
            'description' => 'Partes do app sem chave de funcionalidade: provas, site e central de ajuda, cadastro, contratação e notificações. Registro em docs/modulos.',
        ],
        'integrations' => [
            'label' => 'Integrações',
            'description' => 'Serviços externos, revisados com simulações (nenhuma chamada real). A Anthropic fica de fora: é o próprio mecanismo das revisões. Registro em docs/integracoes.',
        ],
    ];

    /** @return list<array{key: string, label: string, description: string}> */
    public static function categories(): array
    {
        return collect(self::CATEGORIES)->map(fn ($c, $key) => ['key' => $key] + $c)->values()->all();
    }

    /**
     * Itens de todas as categorias, na ordem das abas (a Interface na ordem da revisão completa).
     *
     * @return list<array{key: string, name: string, description: ?string, category: string, doc: string}>
     */
    public static function items(): array
    {
        $items = [];
        foreach (InterfaceReviewCatalog::list() as $i) {
            $items[] = $i + ['category' => 'interface', 'doc' => InterfaceReviewCatalog::target(substr($i['key'], strlen(InterfaceReviewCatalog::PREFIX)))->docPath];
        }
        $features = Feature::orderBy('name')->get(['key', 'name', 'area']);
        foreach (['app', 'superadmin'] as $area) {
            foreach ($features->where('area', $area) as $f) {
                $items[] = ['key' => $f->key, 'name' => str_replace('Superadmin: ', '', $f->name), 'description' => null, 'category' => $area, 'doc' => ReviewTarget::forFeature($f)->docPath];
            }
        }
        foreach (AppModuleReviewCatalog::list() as $i) {
            $items[] = $i + ['category' => 'others', 'doc' => AppModuleReviewCatalog::target(substr($i['key'], strlen(AppModuleReviewCatalog::PREFIX)))->docPath];
        }
        foreach (IntegrationReviewCatalog::list() as $i) {
            $items[] = $i + ['category' => 'integrations', 'doc' => IntegrationReviewCatalog::target(substr($i['key'], strlen(ReviewTarget::INTEGRATION_PREFIX)))->docPath];
        }

        return $items;
    }
}
