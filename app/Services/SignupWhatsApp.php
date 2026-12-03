<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Signup;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Confirmação do celular do cadastro público pelo WhatsApp, sem código: o modelo de utilidade confirmacao_cadastro
 * ("Olá, {{1}}. Recebemos o pedido de cadastro no ODSign com este número. Você confirma o cadastro?", botões de
 * resposta rápida Confirmar e Cancelar) vai para o celular informado e a tela do cadastro espera o toque. Vale só a
 * resposta à mensagem enviada (context.id), vinda do mesmo número, enquanto o pedido vale. Desligada por padrão
 * (Superadmin › Configurações gerais › Cadastro público); sem o modelo aprovado ou o WhatsApp conectado, o cadastro
 * segue com o código por SMS.
 */
class SignupWhatsApp
{
    public const TEMPLATE = 'confirmacao_cadastro';

    public const LANGUAGE = 'pt_BR';

    /** Ação gravada em whatsapp_messages (histórico e a resposta que volta pelo webhook). */
    public const ACTION = 'signup_confirmation';

    public const SETTING = 'signup.whatsapp_confirmation';

    /** Minutos em que o toque em Confirmar vale depois do envio. */
    public const VALID_MINUTES = 30;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_PHONE_DAY = 6;

    public const MAX_PER_IP_HOUR = 10;

    public function __construct(protected WhatsAppService $whatsapp) {}

    public function enabled(): bool
    {
        return Setting::get(self::SETTING, '0') === '1';
    }

    public function template(): ?WhatsappTemplate
    {
        return WhatsappTemplate::where('name', self::TEMPLATE)->where('language', self::LANGUAGE)->where('status', 'APPROVED')->first();
    }

    /** O que impede a confirmação pelo WhatsApp agora (vazio = pronta). @return list<string> */
    public function issues(): array
    {
        $issues = [];
        if (! $this->whatsapp->configured()) {
            $issues[] = 'O WhatsApp da plataforma não está conectado (Superadmin › WhatsApp › Conexão).';
        }
        if (! $this->template()) {
            $issues[] = 'O modelo '.self::TEMPLATE.' ainda não foi aprovado pela Meta.';
        }

        return $issues;
    }

    /** Ligada e pronta: o cadastro confirma pelo WhatsApp em vez do código por SMS. */
    public function available(): bool
    {
        return $this->enabled() && $this->issues() === [];
    }

    /** Envia a pergunta ao celular do cadastro. Lança RuntimeException com a mensagem da tela. */
    public function send(Signup $signup, ?string $ip): WhatsappMessage
    {
        $phone = (string) $signup->phone;
        $today = WhatsappMessage::where('action', self::ACTION)->where('to', $phone)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= self::MAX_PER_PHONE_DAY) {
            throw new RuntimeException('Muitas confirmações pedidas para este celular. Tente de novo amanhã ou use outro número.');
        }
        if (RateLimiter::hit('signup-whatsapp:'.($ip ?: 'sem-ip'), 3600) > self::MAX_PER_IP_HOUR) {
            throw new RuntimeException('Muitas confirmações pedidas a partir desta conexão. Tente de novo em uma hora.');
        }
        $template = $this->template() ?? throw new RuntimeException('A confirmação pelo WhatsApp está indisponível no momento.');
        [$message, $error] = $this->whatsapp->sendTemplateNow($template, $phone, ['body.1' => SmsService::firstName($signup->first_name)], [], self::ACTION);
        if ($error) {
            throw new RuntimeException('Não conseguimos enviar a mensagem pelo WhatsApp para este celular. Confira o número ou receba um código por SMS.');
        }
        $signup->forceFill(['whatsapp_message_id' => $message->id, 'whatsapp_answer' => null, 'whatsapp_answered_at' => null])->save();

        return $message;
    }

    public function message(Signup $signup): ?WhatsappMessage
    {
        return $signup->whatsapp_message_id ? WhatsappMessage::find($signup->whatsapp_message_id) : null;
    }

    /** Situação para a tela: waiting, confirmed, canceled ou expired (null: nada enviado). */
    public function status(Signup $signup): ?string
    {
        $message = $this->message($signup);
        if (! $message) {
            return null;
        }
        if (in_array($signup->whatsapp_answer, ['confirmed', 'canceled'], true)) {
            return $signup->whatsapp_answer;
        }

        return $message->created_at->lt(now()->subMinutes(self::VALID_MINUTES)) ? 'expired' : 'waiting';
    }

    /** Confirmado pelo número do cadastro e ainda dentro do prazo para concluir. */
    public function confirmed(Signup $signup): bool
    {
        return $signup->whatsapp_answer === 'confirmed' && $signup->whatsapp_answered_at?->gt(now()->subMinutes(self::VALID_MINUTES));
    }

    public function cooldown(Signup $signup): int
    {
        $message = $this->message($signup);
        // Cancelada ou expirada, a nova confirmação sai na hora.
        if (! $message || $this->status($signup) !== 'waiting') {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (int) $message->created_at->diffInSeconds(now()));
    }

    /** Resposta rápida a uma confirmação do cadastro (o webhook já achou a mensagem respondida). */
    public static function isAnswer(string $type, ?WhatsappMessage $original): bool
    {
        return $type === 'button' && $original?->action === self::ACTION;
    }

    /**
     * Toque em Confirmar ou Cancelar. Só vale do mesmo número que recebeu (o wa_id devolvido pela Meta no envio,
     * que nos números antigos do Brasil vem sem o 9) e enquanto o pedido vale; responde na conversa com texto livre.
     */
    public function answer(WhatsappReply $reply, WhatsappMessage $original, ?string $button): void
    {
        $signup = Signup::where('whatsapp_message_id', $original->id)->first();
        $from = (string) $reply->from;
        $sameNumber = $from !== '' && in_array($from, array_filter([(string) $original->wa_id, (string) $original->to, (string) $signup?->phone]), true);
        if (! $signup || ! $sameNumber) {
            return;
        }
        $choice = Str::lower(Str::ascii(trim((string) $button)));
        $answer = match (true) {
            str_starts_with($choice, 'confirm') => 'confirmed',
            str_starts_with($choice, 'cancel') => 'canceled',
            default => null,
        };
        if (! $answer) {
            return;
        }
        if ($signup->completed_at || $signup->expired() || $original->created_at->lt(now()->subMinutes(self::VALID_MINUTES))) {
            $this->reply($from, $original, 'Este pedido de cadastro expirou. Volte à página do ODSign e peça uma nova confirmação.');

            return;
        }
        if ($signup->whatsapp_answer === null) {
            $signup->forceFill(['whatsapp_answer' => $answer, 'whatsapp_answered_at' => now()])->save();
        }
        $this->reply($from, $original, $signup->whatsapp_answer === 'confirmed'
            ? 'Pronto, cadastro confirmado. Volte à página do ODSign: o acesso já está liberado.'
            : 'Tudo certo, o cadastro não foi confirmado. Se não foi você quem pediu, pode ignorar esta mensagem.');
    }

    protected function reply(string $to, WhatsappMessage $original, string $text): void
    {
        $this->whatsapp->sendText($to, $text, $original->phone_number_id, [], self::ACTION.'_reply');
    }
}
