<?php

namespace App\Services\WhatsApp;

use App\Models\Recipient;
use App\Models\User;
use App\Models\WhatsappCode;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Códigos de 6 dígitos enviados pelo WhatsApp (modelo de autenticação da Meta): confirmação do celular,
 * recuperação de senha e autenticação do signatário. O código só fica guardado como HMAC, vale 10 minutos,
 * aceita 5 tentativas e pode ser reenviado a cada 60 s (no máximo 5 por hora para a mesma pessoa e finalidade).
 */
class WhatsAppCodes
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_HOUR = 5;

    /** Finalidade do código => ação do WhatsApp que envia o modelo. */
    public const PURPOSES = ['phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code'];

    public function __construct(protected WhatsAppService $whatsapp) {}

    /** Segundos até poder pedir outro código (0 = já pode). */
    public function cooldown(string $purpose, User|Recipient $subject): int
    {
        $last = $this->query($purpose, $subject)->latest('id')->first();
        if (! $last) {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now()));
    }

    /** Último código ainda utilizável (para a tela mostrar o passo "digite o código"). */
    public function pending(string $purpose, User|Recipient $subject): ?WhatsappCode
    {
        $code = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();

        return $code?->usable() ? $code : null;
    }

    /**
     * Gera, guarda e envia um novo código para o celular informado. Os anteriores deixam de valer.
     * Falhas viram RuntimeException com mensagem para a pessoa (sem detalhes técnicos).
     *
     * @param  array{account_id?: int|null, user_id?: int|null, recipient_id?: int|null, envelope_id?: string|null}  $context
     * @param  array<string, string|null>  $values  outras informações para modelos de utilidade (nome, documento...)
     */
    public function send(string $purpose, User|Recipient $subject, string $phone, array $context = [], array $values = []): WhatsappCode
    {
        $action = self::PURPOSES[$purpose] ?? throw new RuntimeException('Finalidade de código inválida.');
        if ($wait = $this->cooldown($purpose, $subject)) {
            throw new RuntimeException("Aguarde {$wait} s para pedir um novo código.");
        }
        $key = 'whatsapp-code:'.$purpose.':'.$this->type($subject).':'.$subject->getKey();
        $recent = $this->query($purpose, $subject)->where('created_at', '>=', now()->subHour())->count();
        if ($recent >= self::MAX_PER_HOUR || RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR * 2)) {
            throw new RuntimeException('Muitos códigos pedidos em pouco tempo. Tente de novo mais tarde.');
        }
        RateLimiter::hit($key, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $row = WhatsappCode::create([
            'purpose' => $purpose,
            'subject_type' => $this->type($subject),
            'subject_id' => $subject->getKey(),
            'phone' => $phone,
            'code_hash' => $this->hash($purpose, $subject, $code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        try {
            $this->whatsapp->sendNow($action, $phone, ['codigo' => $code] + $values + ['nome' => $subject->name], $context);
        } catch (RuntimeException $e) {
            // Não enviado: não bloqueia um novo pedido pelo intervalo de reenvio e o código anterior (se ainda
            // valer) continua utilizável, pois a pessoa pode já tê-lo recebido.
            $row->delete();

            throw $e;
        }
        // Só depois do envio aceito os códigos anteriores deixam de valer.
        $this->query($purpose, $subject)->whereNull('consumed_at')->whereKeyNot($row->id)->update(['consumed_at' => now()]);

        return $row;
    }

    /**
     * Confere o código digitado. Certo: marca como usado e devolve o registro (com o celular confirmado).
     * Errado, expirado ou com tentativas esgotadas: RuntimeException com a mensagem para a tela.
     */
    public function verify(string $purpose, User|Recipient $subject, string $code): WhatsappCode
    {
        $row = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();
        if (! $row) {
            throw new RuntimeException('Peça um código para continuar.');
        }
        if ($row->expires_at->isPast()) {
            throw new RuntimeException('O código expirou. Peça um novo.');
        }
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            throw new RuntimeException('Tentativas esgotadas. Peça um novo código.');
        }
        $digits = (string) preg_replace('/\D+/', '', $code);
        if (! hash_equals($row->code_hash, $this->hash($purpose, $subject, $digits))) {
            $row->increment('attempts');
            $left = self::MAX_ATTEMPTS - $row->attempts;

            throw new RuntimeException($left > 0 ? "Código incorreto. Você ainda tem {$left} tentativa(s)." : 'Tentativas esgotadas. Peça um novo código.');
        }
        $row->update(['consumed_at' => now()]);

        return $row;
    }

    protected function query(string $purpose, User|Recipient $subject)
    {
        return WhatsappCode::where('purpose', $purpose)->where('subject_type', $this->type($subject))->where('subject_id', $subject->getKey());
    }

    protected function type(User|Recipient $subject): string
    {
        return $subject instanceof Recipient ? 'recipient' : 'user';
    }

    protected function hash(string $purpose, User|Recipient $subject, string $code): string
    {
        return hash_hmac('sha256', $purpose.'|'.$this->type($subject).'|'.$subject->getKey().'|'.$code, (string) config('app.key'));
    }
}
