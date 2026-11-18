<?php

namespace App\Support;

use App\Models\SealCertificate;
use App\Models\Setting;
use App\Services\Proofs\SealService;
use Illuminate\Support\Facades\Cache;

/**
 * Identificação do prestador nos documentos legais do site (Termos de uso, Política de privacidade e Acordo de
 * tratamento de dados) e no rodapé (Decreto 7.962/2013, art. 2º). Vem de config('site.legal') (.env LEGAL_*); sem
 * razão social ou CNPJ configurados, usa os do certificado do selo ICP-Brasil ativo (o mesmo titular que assina os
 * documentos concluídos), nunca o de uma credencial de desenvolvimento.
 */
class LegalInfo
{
    /** Versão e vigência dos documentos legais (mude ao publicar uma nova versão). */
    public const VERSION = '2.10';

    public const EFFECTIVE = '16/11/2026';

    /**
     * Suboperador novo com o aviso prévio de 30 dias do Acordo de tratamento de dados (item 7.2): a Anthropic, para o
     * atendimento pelo assistente virtual, publicada em 13/11/2026. Até essa data o assistente não manda à API dados
     * de envelopes e destinatários (Dados do Cliente): as ferramentas mascaram assuntos, nomes e empresas.
     */
    public const ANTHROPIC_SUBPROCESSOR_FROM = '2026-12-13';

    /**
     * Suboperador novo, com o mesmo aviso de 30 dias: a Apple, pelo serviço de notificações (APNs) do app para iPhone,
     * publicada em 14/11/2026. Até essa data o push não leva Dados do Cliente: só o tipo do aviso, sem o assunto do
     * envelope nem os nomes (PushNotifications).
     */
    public const APPLE_SUBPROCESSOR_FROM = '2026-12-14';

    /** A Anthropic já vale como suboperadora dos Dados do Cliente (passou o aviso de 30 dias)? */
    public static function anthropicSubprocessor(): bool
    {
        return self::reached(self::ANTHROPIC_SUBPROCESSOR_FROM);
    }

    /** A Apple já vale como suboperadora (o push pode levar o assunto e os nomes)? */
    public static function appleSubprocessor(): bool
    {
        return self::reached(self::APPLE_SUBPROCESSOR_FROM);
    }

    /** O dia (aaaa-mm-dd) já chegou no fuso de exibição? */
    protected static function reached(string $date): bool
    {
        return now()->timezone(Dates::tz())->toDateString() >= $date;
    }

    /** @return array{company: ?string, cnpj: ?string, address: ?string, dpo_name: ?string, dpo_email: ?string, privacy_url: string, report: ?string, report_url: ?string, version: string, effective: string} */
    public static function get(): array
    {
        $cfg = (array) config('site.legal', []);
        $operator = Cache::remember('site.legal.operator', 600, function () {
            try {
                $cert = SealCertificate::current();
                $cert = $cert && ! $cert->is_development ? $cert : null;

                return ['company' => $cert?->subject_name, 'cnpj' => $cert?->cnpj ?: SealService::operatorCnpj()];
            } catch (\Throwable) {
                return ['company' => null, 'cnpj' => null];
            }
        });
        $company = trim((string) ($cfg['company'] ?? '')) ?: (trim((string) $operator['company']) ?: null);
        $cnpj = Cnpj::digits($cfg['cnpj'] ?? null) ?? Cnpj::digits($operator['cnpj'] ?? null);
        $report = trim((string) Setting::get('mail.report_url', ''));

        return [
            'company' => $company,
            'cnpj' => $cnpj ? Cnpj::format($cnpj) : null,
            'address' => trim((string) ($cfg['address'] ?? '')) ?: null,
            'dpo_name' => trim((string) ($cfg['dpo_name'] ?? '')) ?: null,
            'dpo_email' => filter_var($cfg['dpo_email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null,
            'privacy_url' => route('site.contact', ['assunto' => 'privacidade']),
            'report' => $report ?: null,
            'report_url' => $report === '' ? null : (filter_var($report, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$report : $report),
            'version' => self::VERSION,
            'effective' => self::EFFECTIVE,
        ];
    }

    /** "EMPRESA EXEMPLO LTDA, inscrita no CNPJ sob o nº 00.000.000/0000-00" (ou o nome do produto, sem os dados). */
    public static function party(?array $legal = null): string
    {
        $legal ??= self::get();
        $name = $legal['company'] ?: 'a empresa responsável pelo '.SiteKit::name();

        return $name.($legal['cnpj'] ? ', inscrita no CNPJ sob o nº '.$legal['cnpj'] : '').($legal['address'] ? ', com sede em '.$legal['address'] : '');
    }
}
