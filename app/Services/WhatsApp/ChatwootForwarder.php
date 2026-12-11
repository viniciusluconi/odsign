<?php

namespace App\Services\WhatsApp;

use App\Jobs\ForwardWhatsAppWebhook;
use App\Models\Integration;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Support\OutboundUrl;
use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Atendimento pelo Chatwoot (08/12/2026): o webhook da Meta continua chegando ao ODSign, que repassa ao Chatwoot uma
 * cópia do que é do atendimento (o que a pessoa escreveu ao número da plataforma e a situação das respostas da equipe).
 * O corpo vai como chegou, com a assinatura da Meta, que o Chatwoot confere com o segredo do app. O ODSign não lê nem
 * guarda o conteúdo: ele só passa pela fila, cifrado. Desligado até o Superadmin ligar (Integrações › Chatwoot).
 *
 * Os modelos que o ODSign envia (convite, lembrete, códigos) também aparecem na conversa, pelo mirror(): só o texto, sem o
 * link pessoal e com os códigos ocultos. No Chatwoot viram mensagens do tipo modelo, que o assistente virtual não lê.
 */
class ChatwootForwarder
{
    public const TYPE = 'chatwoot';

    /** Espera, em segundos, da situação de um envio do ODSign: a cópia do modelo precisa chegar antes ao Chatwoot. */
    public const STATUS_DELAY = 15;

    /** Põe o evento na fila quando ele é do atendimento e a integração está ligada. Devolve se foi repassado. */
    public function forward(string $body, string $signature, array $payload): bool
    {
        $base = self::base(Integration::active(self::TYPE)?->credentials ?? []);
        if (! $base || ! ($number = $this->supportNumber($payload))) {
            return false;
        }
        $job = ForwardWhatsAppWebhook::dispatch($base.'/webhooks/whatsapp/+'.$number, $body, $signature);
        if ($this->onlyOwnStatuses($payload)) {
            $job->delay(self::STATUS_DELAY);
        }

        return true;
    }

    /**
     * Mostra no Chatwoot um modelo que a Meta acabou de aceitar. Vai no formato do aviso da Meta para mensagens enviadas fora
     * do Chatwoot (smb_message_echoes), assinado com o segredo do app, com a marca app_template.
     *
     * @param  list<array<string, mixed>>  $components  components do envio (TemplateSchema::components)
     */
    public function mirror(WhatsappMessage $message, array $components): bool
    {
        $base = self::base(Integration::active(self::TYPE)?->credentials ?? []);
        $whatsapp = app(WhatsAppService::class);
        $secret = $whatsapp->webhookSecrets()['app_secret'];
        $phoneId = (string) ($whatsapp->credentials()['phone_number_id'] ?? '');
        $number = collect($whatsapp->snapshot()['numbers'] ?? [])->first(fn ($n) => (string) ($n['id'] ?? '') === $phoneId);
        $digits = (string) preg_replace('/\D/', '', (string) ($number['display_phone_number'] ?? ''));
        $template = WhatsappTemplate::where('name', $message->template_name)->where('language', $message->language)->first();
        if (! $base || $secret === '' || $digits === '' || ! $message->wamid || ! $template) {
            return false;
        }
        // A Meta pode devolver no wa_id o identificador da pessoa (BR.123...) em vez do número: ele vai no campo próprio.
        $hasNumber = ctype_digit((string) $message->wa_id);
        $person = ['to' => $hasNumber ? $message->wa_id : Phone::whatsapp($message->to)] + ($message->wa_id && ! $hasNumber ? ['to_user_id' => $message->wa_id] : []);
        $hideDigits = (WhatsAppActions::get($message->action)['category'] ?? null) === 'AUTHENTICATION' || $template->category === 'AUTHENTICATION';
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'smb_message_echoes', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => $digits, 'phone_number_id' => $phoneId],
            'message_echoes' => [$person + [
                'from' => $digits,
                'id' => $message->wamid,
                'timestamp' => (string) now()->timestamp,
                'type' => 'text',
                'text' => ['body' => TemplateSchema::text($template, $components, $hideDigits)],
                'app_template' => ['name' => $template->name, 'sender_name' => (string) config('app.name')],
            ]],
        ]]]]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        ForwardWhatsAppWebhook::dispatch($base.'/webhooks/whatsapp/+'.$digits, $body, 'sha256='.hash_hmac('sha256', $body, $secret));

        return true;
    }

    /** Confere se o endereço é mesmo de um Chatwoot que responde. */
    public function test(array $credentials): string
    {
        $base = self::base($credentials) ?? throw new \RuntimeException('Informe o endereço do Chatwoot antes de testar.');
        $url = $base.'/api';
        $ips = OutboundUrl::check($url);
        try {
            $res = Http::acceptJson()->connectTimeout(10)->timeout(15)->withoutRedirecting()->withOptions(OutboundUrl::pinOptions($url, $ips))->get($url);
        } catch (ConnectionException) {
            throw new \RuntimeException('O Chatwoot não respondeu. Confira o endereço e tente de novo.');
        }
        $version = $res->successful() ? $res->json('version') : null;
        if (! is_string($version) || $version === '') {
            throw new \RuntimeException('Este endereço não respondeu como um Chatwoot (HTTP '.$res->status().').');
        }

        return "Chatwoot {$version} respondeu.";
    }

    /** Endereço sem a barra do fim, ou null sem endereço. */
    protected static function base(array $credentials): ?string
    {
        return rtrim(trim((string) ($credentials['url'] ?? '')), '/') ?: null;
    }

    /**
     * Número da plataforma (só dígitos) quando o evento tem mensagem recebida ou a situação de uma enviada. A assinatura
     * cobre o corpo inteiro, que não pode ser cortado: lotes com outro número da conta não saem daqui.
     */
    protected function supportNumber(array $payload): ?string
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return null;
        }
        $sender = (string) (app(WhatsAppService::class)->credentials()['phone_number_id'] ?? '');
        $number = null;
        foreach (is_array($payload['entry'] ?? null) ? $payload['entry'] : [] as $entry) {
            foreach (is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }
                $id = $value['metadata']['phone_number_id'] ?? null;
                if ($sender === '' || ! is_scalar($id) || (string) $id !== $sender) {
                    return null;
                }
                $display = $value['metadata']['display_phone_number'] ?? null;
                if (is_string($display) && (! empty($value['messages']) || ! empty($value['statuses']))) {
                    $number = preg_replace('/\D/', '', $display) ?: $number;
                }
            }
        }

        return $number;
    }

    /** Lote só com a situação de envios do ODSign, pelo wamid ou pela marca do envio. */
    protected function onlyOwnStatuses(array $payload): bool
    {
        foreach ($payload['entry'] as $entry) {
            foreach (is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
                if (! empty($change['value']['messages'])) {
                    return false;
                }
                foreach (is_array($change['value']['statuses'] ?? null) ? $change['value']['statuses'] : [] as $s) {
                    $mark = $s['biz_opaque_callback_data'] ?? null;
                    $own = is_string($mark) && str_starts_with($mark, WhatsAppService::CALLBACK_PREFIX);
                    if (! $own && ! (is_string($s['id'] ?? null) && WhatsappMessage::where('wamid', $s['id'])->exists())) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
