<?php

namespace App\Mail;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\Setting;
use App\Services\Mail\MailFailure;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifications\QueuedNotices;
use App\Support\Brand;
use App\Support\Branding;
use App\Support\LegalInfo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope as MailEnvelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\Middleware\FailOnException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * E-mail transacional único, parametrizado por modelo: convite, lembrete, concluído, recusado, anulado, código... Um só
 * layout (resources/views/mail/envelope.blade.php, v2 de 11/12/2026, corporativo e minimalista, sem fundos escuros nem
 * ícones): logotipo, cartão branco sobre o cinza bem claro (título, frase de apoio, botão ou código e, abaixo da divisória,
 * remetente, texto, mensagens opcionais e detalhes do documento), segurança e rodapé fixo. Cada modelo troca só os textos
 * e o botão.
 *
 * Na fila vai cifrado (ShouldBeEncrypted): o e-mail leva o link pessoal de assinatura ou o token de redefinição de
 * senha, que no banco só existem como hash; em texto puro em jobs/failed_jobs, eles valeriam como credencial.
 */
class EnvelopeNotification extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    /** Seis tentativas em pouco mais de 4 h: a queda passageira do provedor só atrasa o e-mail. */
    public int $tries = 6;

    /** @return list<int> segundos até cada nova tentativa */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 10800];
    }

    /** Endereço recusado e e-mail que pode ter saído terminam na hora: tentar de novo não adianta ou manda em dobro. */
    public function middleware(): array
    {
        return [new FailOnException(static fn (Throwable $e) => ! MailFailure::retryable($e))];
    }

    /**
     * Aviso de um envelope a quem o recebe: conferido antes de sair (QueuedNotices) e contado ao remetente se não sair.
     *
     * @var array{id: string, notice: string, action: string, envelope: string, recipient: int, at: int}|null
     */
    public ?array $about = null;

    public function about(string $notice, string $action, Envelope $e, Recipient $r): static
    {
        $this->about = ['id' => (string) Str::ulid(), 'notice' => $notice, 'action' => $action, 'envelope' => (string) $e->id, 'recipient' => $r->id, 'at' => now()->timestamp];

        return $this;
    }

    /** Na hora de sair: o aviso que perdeu o sentido na fila e o código ou link que já venceu ficam pelo caminho. */
    public function send($mailer)
    {
        $to = (string) ($this->to[0]['address'] ?? '');
        $why = ($this->validUntil ?? null) && now()->timestamp > $this->validUntil ? 'o código ou o link venceu'
            : ($this->about ? app(QueuedNotices::class)->obsoleteMail($this->about, $to) : null);
        if ($why) {
            Log::info('E-mail da fila não enviado', array_filter(['envelope' => $this->about['envelope'] ?? null, 'reason' => $why]));
            if ($this->about) {
                app(QueuedNotices::class)->notSent($this->about, $to, $why);
            }

            return null;
        }
        $sent = parent::send($mailer);
        if ($this->about) {
            // O e-mail já saiu: uma falha aqui não pode fazer a fila mandar de novo.
            rescue(fn () => app(QueuedNotices::class)->reached($this->about['recipient'], $to));
        }

        return $sent;
    }

    /** Fim das tentativas na fila. */
    public function failed(Throwable $e): void
    {
        if ($this->about) {
            app(EnvelopeAlerts::class)->mailFailed($this->about, (string) ($this->to[0]['address'] ?? ''), $e);
        }
    }

    /**
     * Modelos do aviso. Só identificam o e-mail (a campanha do link do site); o layout é o mesmo em todos, sem ícone. Os
     * PNG de public/email/icone-*.png ficam no servidor apenas para os e-mails já enviados, que ainda os pedem.
     */
    public const MODELS = ['assinar', 'lembrete', 'concluido', 'recusado', 'cancelado', 'visualizar', 'copia', 'entrega', 'cobranca', 'confirmacao', 'solicitacao', 'codigo'];

    /** Campanha (utm_campaign) do link do site no e-mail, pelo modelo: convite, lembrete, concluído ou aviso. */
    public const SITE_CAMPAIGNS = ['assinar' => 'convite', 'lembrete' => 'lembrete', 'concluido' => 'concluido'];

    /**
     * Link do site no logotipo e no rodapé (utm_source=email-assinatura); sem o site ligado, o endereço do app. Nunca é
     * oferta: é o link para conhecer o produto que enviou o documento (Política de privacidade, seção 13).
     */
    public static function siteUrl(string $icon): string
    {
        if (! config('site.domain')) {
            return rtrim((string) config('app.url'), '/');
        }

        return 'https://'.config('site.domain').'/?'.http_build_query(['utm_source' => 'email-assinatura', 'utm_medium' => 'email', 'utm_campaign' => self::SITE_CAMPAIGNS[$icon] ?? 'aviso']);
    }

    /**
     * Rodapé (empresa responsável pela plataforma), da mesma fonte dos documentos legais (App\Support\LegalInfo): a razão
     * social e, só quando configurado (LEGAL_ADDRESS), o endereço; sem razão social, o nome do produto. O ano é o corrente.
     */
    public static function company(): string
    {
        try {
            $legal = LegalInfo::get();
        } catch (Throwable) {
            $legal = ['company' => null, 'address' => null];
        }

        return ($legal['company'] ?: Brand::name()).'. Todos os direitos reservados.'.($legal['address'] ? ' '.$legal['address'] : '');
    }

    public const NOTE_TITLE = 'Não compartilhe este e-mail';

    /** Links do rodapé configuráveis em Superadmin › Configurações gerais: rótulo => chave em settings (ordem do design). */
    public const FOOTER_LINKS = [
        'Fale conosco' => 'mail.contact_url',
        'Termos de uso' => 'signup.terms_url',
        'Privacidade' => 'signup.privacy_url',
        'Suporte' => 'mail.support_url',
        'Denunciar e-mail' => 'mail.report_url',
    ];

    /** Rótulo do remetente no cartão; só com ele o rodapé diz "enviada por [remetente]". */
    public const FROM_SENDER = 'Enviado por';

    /**
     * @param  array<int,string>  $lines  texto do modelo, um parágrafo por item (no cartão da mensagem)
     * @param  ?string  $note  aviso de segurança abaixo do cartão (título em $noteTitle)
     * @param  string  $icon  modelo do aviso (MODELS), usado na atribuição do link do site
     * @param  ?string  $lead  frase de apoio no destaque, abaixo do título
     * @param  ?string  $fromName  pessoa em destaque no topo do cartão ("Enviado por", "Recusado por"...)
     * @param  array<int,array{label:string,text:string}>  $messages  caixas opcionais (mensagem do remetente, mensagem para você, motivo)
     * @param  array<int,array{label:string,value:string,tone?:?string}>  $details  linhas de detalhes; tone: success|danger|mono
     * @param  ?string  $code  código em destaque (modelo Código de acesso, sem botão)
     * @param  ?int  $validUntil  até quando o código ou o link vale (timestamp): depois disso, o e-mail parado na fila não sai
     */
    public function __construct(
        public string $mailSubject,
        public string $heading,
        public array $lines = [],
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $note = null,
        public ?string $replyToEmail = null,
        public string $icon = 'assinar',
        public ?string $lead = null,
        public ?string $fromName = null,
        public ?string $fromEmail = null,
        public string $fromLabel = self::FROM_SENDER,
        public array $messages = [],
        public array $details = [],
        public ?string $code = null,
        public string $noteTitle = self::NOTE_TITLE,
        /** Descadastro em um clique do aviso ao remetente (rodapé e List-Unsubscribe). */
        public ?string $unsubscribeUrl = null,
        public ?int $validUntil = null,
    ) {
        $this->locale = 'pt_BR';
        if (! in_array($this->icon, self::MODELS, true)) {
            $this->icon = 'assinar';
        }
    }

    /**
     * Texto como HTML seguro, numa linha só: o texto vem de usuários (mensagem do remetente, motivo da recusa, nomes)
     * e é sempre escapado (sem links ou formatação injetados); quebras de linha viram <br>.
     */
    public static function htmlLine(string $line): string
    {
        return str_replace(["\r\n", "\r", "\n"], '', nl2br(e($line), false));
    }

    /**
     * URL absoluta de uma imagem do layout (public/email), sempre a partir do APP_URL, com a versão do conteúdo (?v=):
     * os leitores de e-mail (o proxy de imagens do Gmail, por exemplo) guardam a imagem pelo endereço, e um ícone
     * redesenhado com o mesmo nome continuaria antigo nos e-mails novos.
     */
    public static function image(string $file): string
    {
        $url = rtrim((string) config('app.url'), '/').'/email/'.$file;
        $path = public_path('email/'.$file);

        return is_file($path) ? $url.'?v='.substr((string) md5_file($path), 0, 8) : $url;
    }

    /** Link do rodapé: endereço http(s) como está; e-mail vira mailto:. Qualquer outra coisa é ignorada. */
    public static function link(mixed $url): ?string
    {
        if (! is_string($url) || ($url = trim($url)) === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return filter_var($url, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$url : null;
    }

    /** @return array<string,string> rótulo => href, só os configurados */
    public static function footerLinks(): array
    {
        return array_filter(array_map(fn (string $key) => self::link(Setting::get($key)), self::FOOTER_LINKS));
    }

    public function envelope(): MailEnvelope
    {
        return new MailEnvelope(
            subject: $this->mailSubject,
            replyTo: $this->replyToEmail ? [$this->replyToEmail] : [],
        );
    }

    /** List-Unsubscribe (RFC 8058) nos avisos ao remetente: o Gmail e o Yahoo mostram o "Cancelar inscrição". */
    public function headers(): Headers
    {
        // `??`: e-mails já na fila antes desta versão chegam sem a propriedade.
        $url = $this->unsubscribeUrl ?? null;

        return new Headers(text: $url ? ['List-Unsubscribe' => '<'.$url.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'] : []);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.envelope',
            text: 'mail.envelope-text',
            with: [
                'appName' => (string) config('app.name'),
                'appUrl' => rtrim((string) config('app.url'), '/'),
                // Logotipo enviado no Superadmin (PNG) substitui o do cabeçalho; o rodapé é fixo, só texto.
                'logoUrl' => Branding::emailLogoUrl() ?? self::image('logo.png'),
                'preheader' => $this->lead ?? ($this->lines[0] ?? $this->heading),
                'year' => now()->year,
                'company' => self::company(),
                // Divulgação a quem recebe: o logotipo e o nome do produto no rodapé levam ao site, com a campanha do e-mail.
                'siteUrl' => self::siteUrl($this->icon),
                'legalLinks' => self::footerLinks(),
            ],
        );
    }
}
