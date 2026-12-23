<?php

namespace App\Services;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Mail\MailFailure;
use App\Services\Mail\Unsubscribe;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\QueuedNotices;
use App\Services\Sms\SmsService;
use App\Services\Storage\StorageError;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppSigning;
use App\Support\Dates;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

/**
 * Envia as notificações por e-mail do ciclo de vida do envelope e, para quem tem WhatsApp ou SMS como forma de
 * envio, só o essencial pelo celular: convite (também no reenvio e na correção), lembrete (também o aviso de que o
 * prazo está acabando, que troca o link) e documento concluído para quem não tem e-mail. Recusa, anulação,
 * expiração e os avisos ao remetente vão só por e-mail: cada mensagem custa e enche o celular da pessoa.
 * Falhas de envio não interrompem o fluxo.
 */
class Notifier
{
    public const DO_NOT_FORWARD = 'Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas.';

    /**
     * URL absoluta para e-mails, sempre a partir do APP_URL: nunca do Host/X-Forwarded-Host da requisição
     * (um cabeçalho forjado não pode desviar links com token para outro domínio). Rota com domínio próprio sai nesse
     * domínio, com o esquema do APP_URL.
     */
    public static function url(string $name, mixed $parameters = []): string
    {
        return self::base($name).route($name, $parameters, false);
    }

    /**
     * Como url(), para uma rota assinada com prazo (assinatura relativa: vale no domínio da rota sem depender do Host da
     * requisição; conferida com hasValidRelativeSignature).
     */
    public static function signedUrl(string $name, \DateTimeInterface $expiration, array $parameters = []): string
    {
        return self::base($name).URL::temporarySignedRoute($name, $expiration, $parameters, false);
    }

    /** Esquema e domínio do link: o domínio próprio da rota ou o APP_URL. */
    protected static function base(string $name): string
    {
        $domain = Route::getRoutes()->getByName($name)?->getDomain();

        return $domain ? (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$domain : rtrim((string) config('app.url'), '/');
    }

    /** Link de descadastro do aviso por e-mail a quem cuida do envelope (MailPublicController). */
    protected static function unsubscribe(User $u, string $type): ?string
    {
        // Sem a rota (cache de rotas anterior à versão), o aviso sai sem o link: nunca derruba o envio.
        if (! Route::has('email.unsubscribe')) {
            return null;
        }
        try {
            return Unsubscribe::url($u, $type);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Mesmo endereço, ignorando maiúsculas e espaços (evita mandar o mesmo aviso duas vezes para a mesma pessoa). */
    public static function sameEmail(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    protected function send(?string $to, EnvelopeNotification $mail): void
    {
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->queue($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar e-mail', ['to' => $to, 'subject' => $mail->mailSubject, 'error' => self::safeError($e)]);
        }
    }

    /** Mensagem de erro do envio sem as credenciais do SMTP/SES. */
    public static function safeError(\Throwable $e): string
    {
        return StorageError::sanitize($e->getMessage(), [
            config('mail.mailers.smtp.password'),
            config('mail.mailers.smtp.username'),
            config('services.ses.key'),
            config('services.ses.secret'),
        ]);
    }

    /** Detalhes do documento no cartão do e-mail: documento, status, linhas extras e o ID. */
    protected static function details(Envelope $e, string $status, ?string $tone = null, array $extra = []): array
    {
        return [
            ['label' => 'Documento', 'value' => $e->subject],
            ['label' => 'Status', 'value' => $status, 'tone' => $tone],
            ...$extra,
            ['label' => 'ID do documento', 'value' => (string) $e->id, 'tone' => 'mono'],
        ];
    }

    /** Alguém assina neste envelope? O que só tem cópias ou visualizadores é concluído sem assinatura nenhuma. */
    protected static function anyoneSigned(Envelope $e): bool
    {
        return $e->recipients->contains(fn (Recipient $r) => $r->signs());
    }

    /** Até quando o link do documento concluído funciona, para a pessoa guardar a cópia dela a tempo. */
    protected static function linkUntil(?Recipient $r): array
    {
        return $r?->token_expires_at ? [['label' => 'Baixe até', 'value' => Dates::date($r->token_expires_at)]] : [];
    }

    /** "dd/mm/aaaa às HH:mm" no fuso de exibição. */
    protected static function when(mixed $d): string
    {
        $local = Dates::local($d ?? now());

        return $local->format('d/m/Y').' às '.$local->format('H:i');
    }

    /** Duas pessoas com o mesmo e-mail (casal, sócios) recebem um convite cada: o nome diz de quem é cada link. */
    protected static function recipientName(Envelope $e, Recipient $r): array
    {
        $shared = $e->recipients->contains(fn (Recipient $other) => $other->id !== $r->id && self::sameEmail($other->email, $r->email));

        return $shared ? [['label' => 'Para', 'value' => $r->name]] : [];
    }

    /** Botão do convite, do lembrete ou do prazo acabando, com o verbo da pessoa. */
    protected static function button(string $verb, bool $now): string
    {
        return match ($verb) {
            'assinar' => $now ? 'Assinar agora' : 'Revisar e assinar',
            'visualizar' => 'Revisar documento',
            'confirmar o recebimento' => 'Revisar e confirmar',
            default => 'Revisar e '.$verb,
        };
    }

    /** O que falta da pessoa: "aguarda sua assinatura", "Aguardando você aprovar". */
    protected static function awaits(string $verb, string $start = 'aguarda'): string
    {
        return $start.' '.(['assinar' => 'sua assinatura', 'visualizar' => 'sua visualização'][$verb] ?? 'você '.$verb);
    }

    /** @return array<int,array{label:string,text:string}> */
    protected static function message(string $label, ?string $text): array
    {
        return $text ? [['label' => $label, 'text' => $text]] : [];
    }

    /** @param  bool  $automatic  lembrete da rotina, e não do botão Lembrar */
    public function invitation(Envelope $e, Recipient $r, string $token, bool $reminder = false, bool $corrected = false, bool $resent = false, bool $automatic = false): void
    {
        $notice = match (true) {
            $reminder => $automatic ? QueuedNotices::SCHEDULED : QueuedNotices::REMINDER,
            $resent => QueuedNotices::RESENT,
            default => QueuedNotices::INVITE,
        };
        if ($e->test_link) {
            $this->trail($e, $r, $notice); // link de teste (SigningTestLinks): nenhum aviso, só a trilha

            return;
        }
        $sender = $e->sender;
        // Papel na assinatura: as ações trocam o verbo ("para você aprovar"); as qualificações vão nos detalhes.
        $verb = $r->askedTo();
        $extra = [...self::recipientName($e, $r), ...array_values(array_filter([
            $r->signAsLabel() && $r->signKind() === 'sign' ? ['label' => 'Você assina como', 'value' => $r->signAsLabel()] : null,
            $r->initialsAllPages() ? ['label' => 'Rubrica', 'value' => 'Todas as páginas, junto com a assinatura'] : null,
            ($requests = SignerAttachments::requests($r)) ? ['label' => 'Documentos pedidos', 'value' => implode(', ', array_column($requests, 'name'))] : null,
        ]))];
        $prefix = $reminder ? 'Lembrete: ' : ($corrected ? 'Corrigido: ' : '');
        $this->send($r->email, (new EnvelopeNotification(
            $prefix.$e->subject,
            match (true) {
                $reminder => 'Um documento '.self::awaits($verb),
                $corrected => "{$sender->name} corrigiu um documento para você {$verb}",
                default => "{$sender->name} enviou um documento para você {$verb}",
            },
            [($corrected ? "{$sender->name} corrigiu “{$e->subject}”" : "{$sender->name} enviou “{$e->subject}”")." para você {$verb}."],
            self::button($verb, now: $reminder),
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
            $sender->email,
            icon: $reminder ? 'lembrete' : 'assinar',
            lead: match (true) {
                $reminder => "{$sender->name} ainda aguarda você {$verb} “{$e->subject}”.",
                $corrected => 'O remetente corrigiu o envelope. Revise a versão atualizada pelo botão abaixo.',
                default => $verb === 'assinar' ? 'Revise o documento e assine em poucos minutos, sem precisar criar uma conta.' : 'Abra o documento pelo botão abaixo, sem precisar criar uma conta.',
            },
            fromName: $sender->name,
            fromEmail: $sender->email,
            messages: self::message('Mensagem do remetente', $e->message),
            details: self::details($e, self::awaits($verb, 'Aguardando'), null,
                [...$extra, ...($e->expires_at ? [['label' => 'Disponível até', 'value' => Dates::date($e->expires_at)]] : [])]),
        ))->about($notice, $action = $reminder ? 'signing_reminder' : 'signing_invite', $e, $r));
        $this->mobile($action, $e, $r, $token, $notice);
        $this->trail($e, $r, $notice);
    }

    /** O aviso na trilha: aqui, o de quem tem e-mail; o do celular entra quando o canal o aceita (QueuedNotices::left). */
    protected function trail(Envelope $e, Recipient $r, string $notice): void
    {
        if ($r->email) {
            app(QueuedNotices::class)->log($e, $r, $notice);
        }
    }

    /**
     * Mesmo aviso pelo celular, só para quem escolheu WhatsApp ou SMS como forma de envio (quem recebe por e-mail e
     * informou o celular só para o código não recebe convite nem lembrete no celular). $notice: o que o aviso é
     * (QueuedNotices), para a trilha, que só registra o envio quando o WhatsApp ou o provedor de SMS o aceita.
     */
    protected function mobile(string $action, Envelope $e, Recipient $r, ?string $token, string $notice): void
    {
        $channel = $r->channel();
        if (! $r->phone || $channel === 'email') {
            return;
        }
        try {
            match (true) {
                $channel === 'sms' => app(SmsService::class)->notifyRecipient($action, $e, $r, $token, $notice),
                // Assinatura pelo WhatsApp: o pedido com o PDF e os botões, no lugar do convite e do lembrete com link.
                $channel === 'whatsapp' && $token && $r->hasAuth('whatsapp_sign') && in_array($action, ['signing_invite', 'signing_reminder'], true) => app(WhatsAppSigning::class)->request($e, $r, $token, $notice),
                default => app(WhatsAppService::class)->notifyRecipient($action, $e, $r, $token, $notice),
            };
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar aviso pelo celular', ['action' => $action, 'recipient' => $r->id, 'error' => $ex->getMessage()]);
        }
    }

    /** Documento concluído pelo celular só para quem não tem e-mail (com e-mail, o aviso por e-mail já leva o link). */
    protected function mobileCompleted(Envelope $e, Recipient $r, ?string $token): void
    {
        // Quem assinou pelo WhatsApp recebe o PDF assinado na conversa (mesmo com e-mail); sem a ação, o aviso com link.
        try {
            if (app(WhatsAppSigning::class)->completed($e, $r)) {
                return;
            }
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar o documento assinado pelo WhatsApp', ['recipient' => $r->id, 'error' => $ex->getMessage()]);
        }
        if (! $r->email) {
            $this->mobile('envelope_completed', $e, $r, $token, QueuedNotices::COMPLETED);
        }
    }

    public function completed(Envelope $e, ?Recipient $r, ?string $url, ?string $token = null): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        // Ele pode desligar este e-mail em Configurações › Preferências de notificação (o aviso no sino continua).
        $watcher = $r ? null : $e->watcher();
        if (! $r && (! $watcher || ! NotificationCatalog::emailEnabled($watcher, 'envelope.completed'))) {
            return;
        }
        $mail = new EnvelopeNotification(
            'Concluído: '.$e->subject,
            $r ? 'O documento foi concluído' : 'Seu documento foi concluído',
            self::anyoneSigned($e)
                ? ["Todas as partes concluíram a assinatura de “{$e->subject}”.", 'Baixe o documento assinado, com a trilha de assinaturas, pelo botão acima.']
                : ["“{$e->subject}” foi enviado e está disponível para todos.", 'Baixe o documento pelo botão acima.'],
            'Ver documento concluído',
            $url,
            $r ? self::DO_NOT_FORWARD : null,
            icon: 'concluido',
            lead: self::anyoneSigned($e) ? 'Todas as partes assinaram. A versão final do documento já está disponível.' : 'A versão final do documento já está disponível.',
            fromName: $r ? $e->sender->name : null,
            fromEmail: $r ? $e->sender->email : null,
            details: self::details($e, 'Concluído', 'success', [['label' => 'Concluído em', 'value' => self::when($e->completed_at)], ...self::linkUntil($r)]),
            unsubscribeUrl: $watcher ? self::unsubscribe($watcher, 'envelope.completed') : null,
        );
        $this->send($r ? $r->email : $watcher->email, $r ? $mail->about(QueuedNotices::COMPLETED, 'envelope_completed', $e, $r) : $mail);
        if ($r) {
            $this->mobileCompleted($e, $r, $token);
            $this->trail($e, $r, QueuedNotices::COMPLETED);
        }
    }

    public function carbonCopy(Envelope $e, Recipient $r, string $url, ?string $token = null): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        $this->send($r->email, (new EnvelopeNotification(
            'Cópia: '.$e->subject,
            'Você recebeu uma cópia',
            [self::anyoneSigned($e)
                ? "{$e->sender->name} incluiu você como destinatário de cópia de “{$e->subject}”, já assinado por todas as partes."
                : "{$e->sender->name} enviou a você uma cópia de “{$e->subject}”."],
            'Ver documento concluído',
            $url,
            self::DO_NOT_FORWARD,
            icon: 'concluido',
            lead: 'O documento foi concluído e a versão final já está disponível.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            details: self::details($e, 'Concluído', 'success', [['label' => 'Concluído em', 'value' => self::when($e->completed_at)], ...self::linkUntil($r)]),
        ))->about(QueuedNotices::COMPLETED, 'envelope_completed', $e, $r));
        $this->mobileCompleted($e, $r, $token);
        $this->trail($e, $r, QueuedNotices::COMPLETED);
    }

    /** Sem $to: aviso a quem cuida do envelope (com o e-mail de quem recusou e link do envelope). Com $to: aos demais destinatários. */
    public function declined(Envelope $e, Recipient $by, ?Recipient $to = null): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        $watcher = $to ? null : $e->watcher();
        if (! $to && (! $watcher || ! NotificationCatalog::emailEnabled($watcher, 'envelope.declined'))) {
            return;
        }
        // O e-mail de quem recusou só vai para quem cuida do envelope: os demais destinatários não precisam dele.
        $this->send($to ? $to->email : $watcher->email, new EnvelopeNotification(
            "{$by->name} recusou: {$e->subject}",
            "{$by->name} recusou a assinatura",
            ["{$by->name} recusou-se a assinar “{$e->subject}”."],
            $to ? null : 'Ver detalhes',
            $to ? null : self::url('envelopes.show', $e),
            icon: 'recusado',
            lead: 'Com a recusa, o documento foi encerrado e não pode mais ser assinado.',
            fromName: $by->name,
            fromEmail: $to ? null : $by->email,
            fromLabel: 'Recusado por',
            messages: self::message('Motivo da recusa', $by->decline_reason ?: 'Não informado'),
            details: self::details($e, 'Recusado', 'danger', [['label' => 'Recusado em', 'value' => self::when($by->declined_at)]]),
            unsubscribeUrl: $watcher ? self::unsubscribe($watcher, 'envelope.declined') : null,
        ));
    }

    public function voided(Envelope $e, Recipient $r): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        $this->send($r->email, new EnvelopeNotification(
            'Anulado: '.$e->subject,
            'O documento foi anulado',
            ["{$e->sender->name} anulou “{$e->subject}”. Não é mais preciso assinar."],
            icon: 'cancelado',
            lead: 'O link de assinatura não está mais disponível.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            messages: self::message('Motivo da anulação', $e->void_reason ?: 'Não informado'),
            details: self::details($e, 'Anulado', 'danger', [['label' => 'Anulado em', 'value' => self::when($e->voided_at)]]),
        ));
    }

    public function viewedBySender(Envelope $e, Recipient $r): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        // O próprio remetente abrindo o envelope em que também assina não gera aviso para ele mesmo.
        $watcher = $e->watcher();
        if (! $watcher || self::sameEmail($r->email, $watcher->email) || ! NotificationCatalog::emailEnabled($watcher, 'envelope.viewed')) {
            return;
        }
        $this->send($watcher->email, new EnvelopeNotification(
            "{$r->name} visualizou: {$e->subject}",
            "{$r->name} visualizou o documento",
            ["{$r->name} abriu “{$e->subject}” pela primeira vez."],
            'Ver detalhes',
            self::url('envelopes.show', $e),
            icon: 'assinar',
            lead: 'Acompanhe o andamento das assinaturas pela plataforma.',
            fromName: $r->name,
            fromEmail: $r->email,
            fromLabel: 'Visualizado por',
            details: self::details($e, 'Visualizado', null, [['label' => 'Visualizado em', 'value' => self::when(now())]]),
            unsubscribeUrl: self::unsubscribe($watcher, 'envelope.viewed'),
        ));
    }

    public function expiring(Envelope $e, Recipient $r, string $token): void
    {
        if ($e->test_link) {
            return; // link de teste (SigningTestLinks): nenhum aviso
        }
        $verb = $r->askedTo();
        $this->send($r->email, (new EnvelopeNotification(
            'Expira em breve: '.$e->subject,
            'O documento expira em breve',
            ["{$e->sender->name} aguarda você {$verb} “{$e->subject}”."],
            self::button($verb, now: true),
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
            icon: 'lembrete',
            lead: 'O prazo termina em '.Dates::date($e->expires_at).'. Depois disso, o link deixa de funcionar.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            details: self::details($e, self::awaits($verb, 'Aguardando'), null, [...self::recipientName($e, $r), ['label' => 'Expira em', 'value' => Dates::date($e->expires_at)]]),
        ))->about(QueuedNotices::EXPIRING, 'signing_reminder', $e, $r));
        // Pelo celular vai como lembrete, que também diz o prazo.
        $this->mobile('signing_reminder', $e, $r, $token, QueuedNotices::EXPIRING);
    }

    /**
     * Token de assinatura por e-mail (forma de autenticação "Token por e-mail"). Sai na hora, não pela fila: se o
     * envio falhar, a pessoa vê o aviso e pode pedir de novo (o código não fica valendo sem ter saído).
     *
     * @param  array<string, string|null>  $values  codigo, minutos, nome, remetente, documento
     *
     * @throws \RuntimeException mensagem para a pessoa
     */
    public function signingCode(string $to, array $values): void
    {
        $document = $values['documento'] ?? null;
        $mail = new EnvelopeNotification(
            'Seu código de assinatura: '.$values['codigo'],
            'Seu código para assinar',
            array_filter([
                $document ? "Use o código acima para confirmar sua assinatura em “{$document}”." : 'Use o código acima para confirmar sua assinatura.',
                'Se você não pediu este código, ignore este e-mail: ninguém assina sem ele.',
            ]),
            note: 'Este código é pessoal e vale só para esta assinatura. Não o informe a ninguém, nem a quem disser falar em nome do '.config('app.name').'.',
            icon: 'codigo',
            lead: 'Digite este código na tela de assinatura. Ele vale por '.($values['minutos'] ?? VerificationCodes::TTL_MINUTES).' minutos.',
            fromName: $values['remetente'] ?? null,
            details: $document ? [['label' => 'Documento', 'value' => $document]] : [],
            code: (string) $values['codigo'],
            noteTitle: 'Não compartilhe este código',
        );
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar o código por e-mail', ['to' => $to, 'error' => self::safeError($e)]);

            throw new \RuntimeException('Não foi possível enviar o código por e-mail agora. Tente de novo em instantes.');
        }
    }

    /**
     * Código para criar uma nova senha pelo app do celular (Esqueci minha senha nas telas do app,
     * docs/modulos/app-login.md). Sai na hora: a falha não aparece para a pessoa, que recebe sempre a mesma resposta.
     *
     * @param  array<string, string|null>  $values  codigo, nome, minutos
     */
    public function passwordCode(string $to, array $values): void
    {
        $app = config('app.name');
        $mail = new EnvelopeNotification(
            'Código para criar uma nova senha: '.$values['codigo'],
            'Crie uma nova senha',
            array_filter([
                ($values['nome'] ?? null) ? "Olá, {$values['nome']}." : null,
                'Recebemos no app do '.$app.' um pedido para criar uma nova senha para a sua conta.',
                'Se você não pediu, ignore este e-mail: sem o código, a sua senha continua a mesma.',
            ]),
            note: 'Digite este código só no app do '.$app.'. A equipe do '.$app.' nunca pede este código por telefone, e-mail ou WhatsApp.',
            icon: 'codigo',
            lead: 'Digite este código no app para criar a nova senha. Ele vale por '.($values['minutos'] ?? VerificationCodes::TTL_MINUTES).' minutos.',
            code: (string) $values['codigo'],
            noteTitle: 'Não compartilhe este código',
        );
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar o código de nova senha por e-mail', ['error' => self::safeError($e)]);

            throw new \RuntimeException('Não foi possível enviar o código por e-mail agora. Tente de novo em instantes.');
        }
    }

    /**
     * Código do chat do atendimento (Libredesk), para a pessoa confirmar que a conta é dela (AtendeIdentity). Sai na hora:
     * a resposta no chat é sempre a mesma, então a falha só fica no log.
     *
     * @param  array<string, string|null>  $values  codigo, nome, minutos
     */
    public function supportCode(string $to, array $values): void
    {
        $app = config('app.name');
        $mail = new EnvelopeNotification(
            'Código para o atendimento do '.$app.': '.$values['codigo'],
            'Confirme que é você',
            array_filter([
                ($values['nome'] ?? null) ? "Olá, {$values['nome']}." : null,
                'Para o atendimento do '.$app.' consultar e resolver o que você pediu na sua conta, informe este código na conversa.',
                'Se você não pediu atendimento, ignore este e-mail: sem o código, nada é feito na sua conta.',
            ]),
            note: 'Informe este código só na conversa que você mesmo abriu no chat do site ou do app do '.$app.'. A equipe do '.$app.' nunca pede este código por telefone e nunca pede a sua senha.',
            icon: 'codigo',
            lead: 'O código vale por '.($values['minutos'] ?? '10').' minutos.',
            code: (string) $values['codigo'],
            noteTitle: 'Não compartilhe este código',
        );
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar o código do atendimento por e-mail', ['error' => self::safeError($e)]);
        }
    }

    /**
     * Código do cadastro público, para confirmar o e-mail (na hora, fora da fila). Sem o nome digitado no formulário: até o
     * código certo, quem preencheu pode não ser o dono do endereço.
     *
     * @param  array<string, string|null>  $values  codigo, minutos
     *
     * @throws \RuntimeException com a mensagem para a pessoa
     */
    public function signupCode(string $to, array $values): void
    {
        $app = config('app.name');
        $mail = new EnvelopeNotification(
            'Código para confirmar o seu e-mail: '.$values['codigo'],
            'Confirme o seu e-mail',
            [
                'Recebemos um pedido para criar uma conta no '.$app.' com este e-mail.',
                'Se você não pediu, ignore este e-mail: sem o código, nenhuma conta é criada.',
            ],
            note: 'Digite este código só na tela de cadastro do '.$app.'. A equipe do '.$app.' nunca pede este código por telefone, e-mail ou WhatsApp.',
            icon: 'codigo',
            lead: 'Digite este código para criar a sua conta. Ele vale por '.($values['minutos'] ?? VerificationCodes::TTL_MINUTES).' minutos.',
            code: (string) $values['codigo'],
            noteTitle: 'Não compartilhe este código',
        );
        try {
            Mail::to($to)->send($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar o código do cadastro por e-mail', ['error' => self::safeError($e)]);

            throw new \RuntimeException('Não foi possível enviar o código por e-mail agora. Tente de novo em instantes.');
        }
    }

    /**
     * E-mail de teste de Superadmin › Integrações › E-mail, no mesmo layout dos avisos. Sai na hora (não pela fila),
     * com a configuração já aplicada pelo chamador, para o resultado aparecer na tela.
     *
     * @throws \RuntimeException com a mensagem do servidor sem usuário, senha, key ou secret
     */
    public function connectionTest(string $to): void
    {
        $app = config('app.name');
        try {
            Mail::to($to)->send(new EnvelopeNotification(
                'Teste de e-mail — '.$app,
                'Teste de e-mail',
                ["Se você recebeu esta mensagem, o envio de e-mails do {$app} está configurado corretamente."],
                icon: 'concluido',
                lead: 'Convites, lembretes e avisos vão sair com este remetente e este layout.',
            ));
        } catch (\Throwable $e) {
            throw new \RuntimeException(self::safeError($e));
        }
    }

    /**
     * E-mail avulso no mesmo layout (redefinição de senha, cobrança...). $options são os demais parâmetros nomeados de
     * EnvelopeNotification (icon, lead, details, noteTitle...).
     *
     * @param  array<int,string>  $lines
     * @param  array<string,mixed>  $options
     */
    public function plain(string $to, string $subject, string $heading, array $lines, ?string $actionText = null, ?string $url = null, ?string $note = null, array $options = []): void
    {
        $this->send($to, new EnvelopeNotification($subject, $heading, $lines, $actionText, $url, $note, ...$options));
    }

    /**
     * Como o plain, mas sai na hora, sem esperar a fila: links que a pessoa espera na tela (criar senha, convite,
     * esqueci a senha, confirmar o novo e-mail). Se o envio falhar agora, vai para a fila, que tenta de novo quando adianta
     * (MailFailure); o fluxo nunca é interrompido.
     *
     * @param  array<int,string>  $lines
     * @param  array<string,mixed>  $options
     */
    public function plainNow(string $to, string $subject, string $heading, array $lines, ?string $actionText = null, ?string $url = null, ?string $note = null, array $options = []): void
    {
        $mail = new EnvelopeNotification($subject, $heading, $lines, $actionText, $url, $note, ...$options);
        try {
            // Uma cópia: o envio deixa no e-mail o que a fila não consegue guardar.
            Mail::to($to)->send(clone $mail);
        } catch (\Throwable $e) {
            Log::warning('E-mail não saiu na hora', ['heading' => $heading, 'error' => self::safeError($e)]);
            if (MailFailure::retryable($e)) {
                $this->send($to, $mail);
            }
        }
    }
}
