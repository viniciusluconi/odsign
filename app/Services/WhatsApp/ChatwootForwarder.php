<?php

namespace App\Services\WhatsApp;

use App\Jobs\ForwardWhatsAppWebhook;
use App\Models\Integration;
use App\Models\WhatsappMessage;
use App\Support\OutboundUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Atendimento pelo Chatwoot (08/12/2026): o webhook da Meta continua chegando ao ODSign, que repassa ao Chatwoot uma
 * cópia do que é do atendimento (o que a pessoa escreveu ao número da plataforma e a situação das respostas da equipe).
 * O corpo vai como chegou, com a assinatura da Meta, que o Chatwoot confere com o segredo do app. O ODSign não lê nem
 * guarda o conteúdo: ele só passa pela fila, cifrado. Desligado até o Superadmin ligar (Integrações › Chatwoot).
 */
class ChatwootForwarder
{
    public const TYPE = 'chatwoot';

    /** Põe o evento na fila quando ele é do atendimento e a integração está ligada. Devolve se foi repassado. */
    public function forward(string $body, string $signature, array $payload): bool
    {
        $base = self::base(Integration::active(self::TYPE)?->credentials ?? []);
        if (! $base || ! ($number = $this->supportNumber($payload))) {
            return false;
        }
        ForwardWhatsAppWebhook::dispatch($base.'/webhooks/whatsapp/+'.$number, $body, $signature);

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
     * Número da plataforma (só dígitos) quando o evento tem algo do atendimento. A assinatura cobre o corpo inteiro, que
     * não pode ser cortado: lotes só com a situação dos envios do ODSign ou com outro número da conta não saem daqui.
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
                if (is_string($display) && $this->isSupport($value)) {
                    $number = preg_replace('/\D/', '', $display) ?: $number;
                }
            }
        }

        return $number;
    }

    /** Mensagem recebida, ou situação de uma mensagem que não foi o ODSign que enviou (resposta da equipe). */
    protected function isSupport(array $value): bool
    {
        if (! empty($value['messages'])) {
            return true;
        }
        foreach (is_array($value['statuses'] ?? null) ? $value['statuses'] : [] as $s) {
            if (! is_array($s) || ! is_string($s['id'] ?? null)) {
                continue;
            }
            $mark = $s['biz_opaque_callback_data'] ?? null;
            $own = is_string($mark) && str_starts_with($mark, WhatsAppService::CALLBACK_PREFIX);
            if (! $own && ! WhatsappMessage::where('wamid', $s['id'])->exists()) {
                return true;
            }
        }

        return false;
    }
}
