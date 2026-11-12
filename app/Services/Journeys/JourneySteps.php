<?php

namespace App\Services\Journeys;

/**
 * Etapas das jornadas de relacionamento (docs/estrategia-whatsapp.md). Cada etapa usa a ação de WhatsApp de mesmo
 * nome (Superadmin › WhatsApp › Ações › Relacionamento com clientes).
 *
 * - kind: account = mensagem da conta (contrato, sem aceite, sem teto, a qualquer hora); marketing = só com o aceite,
 *   dentro do teto (4 a cada 30 dias), do horário (dias úteis 9h–19h, sábado 9h–13h) e com grupo de controle.
 * - tier: prioridade (1 conta e pedido; 2 gatilhos de uso; 3 jornada; 4 campanhas; 5 resumo e novidades). As de
 *   tier 4 e 5 usam no máximo 3 das 4 vagas: a última fica para os gatilhos e a jornada.
 * - spacing: horas mínimas desde a última mensagem de marketing (72; os gatilhos que perdem valor esperam 24).
 * - audience: admin = só administradores da conta; sender = quem pode enviar (administrador ou remetente).
 * - links: destino de cada botão de link, na ordem (app, help:{categoria}/{artigo}, plan = Plano e cobrança).
 * - expires: dias de atraso depois dos quais a etapa perde o sentido e é descartada.
 */
final class JourneySteps
{
    /** @var array<string, array{kind: string, tier: int, spacing?: int, audience?: string, links: list<string>, expires: int}> */
    public const STEPS = [
        'welcome' => ['kind' => 'account', 'tier' => 1, 'links' => ['app', 'help:primeiros-passos/primeiro-envelope'], 'expires' => 2],
        'welcome_team' => ['kind' => 'account', 'tier' => 1, 'links' => ['app', 'help:conta/usuarios-e-permissoes'], 'expires' => 2],
        'order_pending' => ['kind' => 'account', 'tier' => 1, 'audience' => 'admin', 'links' => ['plan'], 'expires' => 2],
        'card_declined' => ['kind' => 'account', 'tier' => 1, 'audience' => 'admin', 'links' => ['plan'], 'expires' => 1],
        'plan_active' => ['kind' => 'account', 'tier' => 1, 'audience' => 'admin', 'links' => ['app'], 'expires' => 2],
        'first_completion' => ['kind' => 'marketing', 'tier' => 2, 'spacing' => 24, 'audience' => 'sender', 'links' => [], 'expires' => 3],
        'limit_warning' => ['kind' => 'marketing', 'tier' => 2, 'audience' => 'admin', 'links' => ['plan'], 'expires' => 5],
        'limit_reached' => ['kind' => 'marketing', 'tier' => 2, 'spacing' => 24, 'audience' => 'admin', 'links' => ['plan'], 'expires' => 5],
        'first_send' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'admin', 'links' => ['app'], 'expires' => 5],
        'help_offer' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'admin', 'links' => ['help:primeiros-passos/primeiro-envelope'], 'expires' => 5],
    ];

    /** Mensagens de marketing por pessoa a cada 30 dias, e quantas vagas as campanhas, o resumo e as novidades usam. */
    public const MONTHLY_CAP = 4;

    public const LOW_TIER_CAP = 3;

    public const DEFAULT_SPACING = 72;

    /** @return array<string, mixed>|null */
    public static function get(string $step): ?array
    {
        return self::STEPS[$step] ?? null;
    }

    public static function marketing(string $step): bool
    {
        return (self::STEPS[$step]['kind'] ?? null) === 'marketing';
    }

    /** @return list<string> */
    public static function marketingSteps(): array
    {
        return array_keys(array_filter(self::STEPS, fn ($s) => $s['kind'] === 'marketing'));
    }
}
