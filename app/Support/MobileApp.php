<?php

namespace App\Support;

/**
 * Regras do app do celular (docs/modulos/app-ios.md) que valem para a API do app e para o push.
 *
 * O app é um complemento gratuito do serviço web (regra 3.1.3(f) da App Store): não vende planos nem chama para a
 * contratação fora dele. Por isso só os avisos de envelopes chegam ao app (os de conta, plano e cobrança, que falam em
 * contratar, ficam no site) e as mensagens de limite saem sem o caminho de contratação.
 */
class MobileApp
{
    /** Avisos da central de notificações que o app lista. */
    /**
     * Avisos da equipe que também chegam como push no iPhone do Superadmin completo (o painel Super Administrador é só
     * do app do iPhone, 02/12/2026): mensagem nova no Atendimento. Não entram na central de notificações do app.
     */
    public const SUPERADMIN_PUSH_TYPES = ['platform.whatsapp_support'];

    public const NOTIFICATION_TYPES = [
        'envelope.action_required',
        'envelope.viewed',
        'envelope.signed',
        'envelope.completed',
        'envelope.declined',
        'envelope.expiring',
        'envelope.expired',
        'envelope.voided',
        'envelope.delivery_failed',
    ];

    /** Por que a pessoa não usa o app (AppLogins::REFUSALS), sem caminho de contratação. */
    public static function refusalMessage(string $refusal): string
    {
        return match ($refusal) {
            'conta' => 'O app é para os usuários das contas do ODSign. Entre com o e-mail de um usuário da sua conta.',
            'bloqueado' => 'Este usuário está bloqueado. Fale com o administrador da conta.',
            'celular' => 'Confirme o seu celular antes de usar o app: entre no ODSign pelo navegador e siga o pedido de confirmação.',
            default => 'O acesso a esta conta está suspenso no momento. Fale com o administrador da conta.',
        };
    }

    /** Mensagem do servidor sem a chamada para contratar (a App Store não aceita compra fora do app). */
    public static function neutral(string $message): string
    {
        if (preg_match('/contrat|plano maior|veja os planos|assine para/iu', $message)) {
            return 'A conta não pode enviar envelopes no momento. Fale com o administrador da conta.';
        }

        return $message;
    }

    /** Motivo de uma opção indisponível sem falar em plano (o app é igual para todos os planos). */
    public static function neutralReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        return preg_match('/plano/iu', $reason) ? 'Indisponível para esta conta no momento.' : $reason;
    }

    /** Id do envelope no endereço do aviso (/envelopes/{id}), para o app abrir a tela dele. */
    public static function envelopeIdFromUrl(?string $url): ?string
    {
        return is_string($url) && preg_match('~^/envelopes/([0-9a-fA-F-]{36})(?:[/?#]|$)~', $url, $m) ? strtolower($m[1]) : null;
    }

    /** Endereços públicos que o app abre no navegador (ajuda, termos, privacidade e o próprio app na web). */
    public static function links(): array
    {
        $site = 'https://'.config('site.domain');

        return [
            'web' => rtrim((string) config('app.url'), '/'),
            'help' => $site.'/ajuda',
            'terms' => $site.'/termos-de-uso',
            'privacy' => $site.'/privacidade',
        ];
    }

    public static function appId(): ?string
    {
        $team = strtoupper(trim((string) config('mobile.ios.team_id')));
        $bundle = trim((string) config('mobile.ios.bundle_id'));

        return preg_match('/^[A-Z0-9]{10}$/', $team) && $bundle !== '' ? "{$team}.{$bundle}" : null;
    }

    /**
     * assetlinks.json do app.odsign.com.br: o app Android (pacote e certificados) pode abrir os endereços que o manifesto
     * dele declara (envelopes e central de notificações). Sem o certificado, não há arquivo (404).
     *
     * @return list<array<string, mixed>>|null
     */
    public static function assetLinks(): ?array
    {
        $package = trim((string) config('mobile.android.package'));
        $fingerprints = collect(explode(',', (string) config('mobile.android.cert_sha256')))
            ->map(fn ($value) => strtoupper(trim($value)))
            ->filter(fn ($value) => preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $value))
            ->unique()->values()->all();
        if ($package === '' || $fingerprints === []) {
            return null;
        }

        return [[
            'relation' => ['delegate_permission/common.handle_all_urls', 'delegate_permission/common.get_login_creds'],
            'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => $fingerprints],
        ]];
    }

    /**
     * apple-app-site-association do app.odsign.com.br: os endereços de envelope e da central de notificações abrem no
     * app (quando instalado); downloads seguem no navegador. Sem o Team ID, não há arquivo (404).
     *
     * @return array<string, mixed>|null
     */
    public static function siteAssociation(): ?array
    {
        $appId = self::appId();
        if (! $appId) {
            return null;
        }

        return [
            'applinks' => ['details' => [[
                'appIDs' => [$appId],
                'components' => [
                    ['/' => '/envelopes/*/baixar/*', 'exclude' => true, 'comment' => 'Downloads ficam no navegador'],
                    ['/' => '/envelopes/*/documentos/*', 'exclude' => true],
                    ['/' => '/envelopes/*', 'comment' => 'Detalhes do envelope'],
                    ['/' => '/notificacoes', 'comment' => 'Central de notificações'],
                ],
            ]]],
            'webcredentials' => ['apps' => [$appId]],
        ];
    }
}
