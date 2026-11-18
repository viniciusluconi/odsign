<?php

namespace App\Services\Journeys;

/**
 * Etapas das jornadas de relacionamento (docs/estrategia-whatsapp.md). Cada etapa usa a ação de WhatsApp de mesmo
 * nome (Superadmin › WhatsApp › Mensagens › Relacionamento com clientes).
 *
 * - kind: account = mensagem da conta (contrato, sem aceite, sem teto, a qualquer hora); marketing = para quem não pediu
 *   para parar, dentro do teto (4 a cada 30 dias), do horário (dias úteis 9h–19h, sábado 9h–13h) e com grupo de controle.
 * - tier: prioridade (1 conta e pedido; 2 gatilhos de uso; 3 jornada; 4 campanhas; 5 resumo e novidades). As de
 *   tier 4 e 5 usam no máximo 3 das 4 vagas: a última fica para os gatilhos e a jornada.
 * - spacing: horas mínimas desde a última mensagem de marketing (72; os gatilhos que perdem valor esperam 24).
 * - audience: admin = só administradores da conta; sender = quem pode enviar (administrador ou remetente); lead = quem
 *   conversou pelo chat do site, não pediu para parar e não tem cadastro (contato do site, sem usuário).
 * - links: destino de cada botão de link, na ordem (app, help:{categoria}/{artigo}, plan = Plano e cobrança, signup =
 *   cadastro público, site:{caminho} = página do site).
 * - expires: dias de atraso depois dos quais a etapa perde o sentido e é descartada.
 * - days (lead): dias depois da primeira conversa no site, às 10h.
 * - segments: só para as contas destes ramos ("Conte sobre você", App\Support\AccountProfile); sem a chave, todas.
 * - partner: só para as contas indicadas por um parceiro (accounts.partner_id).
 */
final class JourneySteps
{
    /** @var array<string, array{kind: string, tier: int, spacing?: int, audience?: string, links: list<string>, expires: int, days?: int, segments?: list<string>, partner?: bool}> */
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
        // Conta indicada por um parceiro: 1 dia depois do cadastro, às 10h (o nome do parceiro na mensagem).
        'partner_welcome' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'admin', 'partner' => true, 'links' => ['app', 'help:primeiros-passos/primeiro-envelope'], 'expires' => 5],
        'lead_followup' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'lead', 'days' => 1, 'links' => ['signup'], 'expires' => 3],
        'lead_how' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'lead', 'days' => 4, 'links' => ['help:primeiros-passos/o-que-e-o-odsign', 'signup'], 'expires' => 5],
        'lead_plans' => ['kind' => 'marketing', 'tier' => 3, 'audience' => 'lead', 'days' => 9, 'links' => ['site:planos', 'signup'], 'expires' => 7],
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

    /** Etapas de quem conversou pelo chat do site e não se cadastrou. @return list<string> */
    public static function leadSteps(): array
    {
        return array_keys(array_filter(self::STEPS, fn ($s) => ($s['audience'] ?? null) === 'lead'));
    }

    public static function lead(string $step): bool
    {
        return (self::STEPS[$step]['audience'] ?? null) === 'lead';
    }
}
