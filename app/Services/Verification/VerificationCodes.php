<?php

namespace App\Services\Verification;

use App\Models\Recipient;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Códigos de 6 dígitos enviados ao celular (WhatsApp ou SMS) ou ao e-mail: confirmação do celular, cadastro público,
 * recuperação de senha e autenticação do signatário (token de assinatura). O código só fica guardado como HMAC, vale 10
 * minutos (5 nos códigos da conta do PhoneOtpService), aceita 5 tentativas e pode ser reenviado a cada 60 s (no máximo 5
 * por hora para a mesma pessoa e finalidade).
 *
 * Cada canal define a tabela (modelo), as ações de envio por finalidade e como entregar a mensagem.
 */
abstract class VerificationCodes
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_HOUR = 5;

    /** @return array<string, string> finalidade => ação que envia a mensagem */
    abstract protected function purposes(): array;

    /** @return class-string<Model> modelo da tabela de códigos do canal */
    abstract protected function model(): string;

    /** Prefixo do limite por hora (RateLimiter) e do HMAC do canal. */
    abstract protected function channel(): string;

    /** Coluna da tabela do canal que guarda o destino do código (celular ou e-mail). */
    protected function destinationColumn(): string
    {
        return 'phone';
    }

    /**
     * Entrega o código ao destino ($phone: celular ou, no e-mail, o endereço). Lança RuntimeException com mensagem
     * para a pessoa quando não sai.
     *
     * @param  array<string, string|null>  $values
     * @param  array<string, mixed>  $context
     */
    abstract protected function deliver(string $action, string $phone, array $values, array $context): void;

    /** Segundos até poder pedir outro código (0 = já pode). */
    public function cooldown(string $purpose, Model $subject): int
    {
        $last = $this->query($purpose, $subject)->latest('id')->first();
        if (! $last) {
            return 0;
        }

        return max(0, static::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now()));
    }

    /** Minutos que um código desta finalidade vale (a tela diz). */
    public function ttl(string $purpose): int
    {
        return static::TTL_MINUTES;
    }

    /** Canal por onde o último código saiu de verdade: o próprio ou, no WhatsApp, a reserva por SMS (WhatsAppCodes). */
    public function sentVia(string $purpose, Model $subject): string
    {
        return $this->channel();
    }

    /** Último código ainda utilizável (para a tela mostrar o passo "digite o código"). */
    public function pending(string $purpose, Model $subject): ?Model
    {
        $code = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();

        return $code?->usable() ? $code : null;
    }

    /** Os códigos já enviados deixam de valer (o contato mudou). */
    public function cancel(string $purpose, Model $subject): void
    {
        $this->query($purpose, $subject)->whereNull('consumed_at')->update(['consumed_at' => now()]);
    }

    /**
     * Gera, guarda e envia um novo código para o destino informado (celular ou e-mail). Os anteriores deixam de valer.
     * Falhas viram RuntimeException com mensagem para a pessoa (sem detalhes técnicos).
     *
     * @param  array<string, mixed>  $context  account_id, user_id, recipient_id, envelope_id, signup_id
     * @param  array<string, string|null>  $values  outras informações para o texto (nome, documento...)
     */
    public function send(string $purpose, Model $subject, string $phone, array $context = [], array $values = []): Model
    {
        return $this->issue($purpose, $subject, $phone, $context, $values);
    }

    /**
     * Intervalo de reenvio ($cooldown) e limite por hora antes de um novo código; conta o pedido.
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    protected function guard(string $purpose, Model $subject, bool $cooldown = true): void
    {
        if ($cooldown && ($wait = $this->cooldown($purpose, $subject))) {
            throw new RuntimeException("Aguarde {$wait} s para pedir um novo código.");
        }
        $key = $this->channel().'-code:'.$purpose.':'.$this->type($subject).':'.$subject->getKey();
        $recent = $this->query($purpose, $subject)->where('created_at', '>=', now()->subHour())->count();
        if ($recent >= static::MAX_PER_HOUR || RateLimiter::tooManyAttempts($key, static::MAX_PER_HOUR * 2)) {
            throw new RuntimeException('Muitos códigos pedidos em pouco tempo. Tente de novo mais tarde.');
        }
        RateLimiter::hit($key, 3600);
    }

    /**
     * Gera, guarda e entrega o código. $cooldown false: sem o intervalo de reenvio (reserva do SMS logo depois de o
     * Firebase não ter enviado, App\Services\Sms\SmsCodes::fallback).
     *
     * @param  array<string, mixed>  $context
     * @param  array<string, string|null>  $values
     */
    protected function issue(string $purpose, Model $subject, string $phone, array $context, array $values, bool $cooldown = true): Model
    {
        $action = $this->purposes()[$purpose] ?? throw new RuntimeException('Finalidade de código inválida.');
        $this->guard($purpose, $subject, $cooldown);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $model = $this->model();
        $row = $model::create([
            'purpose' => $purpose,
            'subject_type' => $this->type($subject),
            'subject_id' => $subject->getKey(),
            $this->destinationColumn() => $phone,
            'code_hash' => $this->hash($purpose, $subject, $code),
            'expires_at' => now()->addMinutes(static::TTL_MINUTES),
        ]);
        try {
            $this->deliver($action, $phone, ['codigo' => $code] + $values + ['nome' => $subject->name], $context);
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
    public function verify(string $purpose, Model $subject, string $code): Model
    {
        $row = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();
        if (! $row) {
            throw new RuntimeException('Peça um código para continuar.');
        }
        if ($row->expires_at->isPast()) {
            throw new RuntimeException('O código expirou. Peça um novo.');
        }
        $model = $this->model();
        $this->reserveAttempt($row);
        $digits = (string) preg_replace('/\D+/', '', $code);
        if (! hash_equals($row->code_hash, $this->hash($purpose, $subject, $digits))) {
            throw $this->wrongCode($row);
        }
        // Uso único: só um pedido consome o código (outro, simultâneo, recebe o pedido de um novo).
        if (! $model::whereKey($row->id)->whereNull('consumed_at')->update(['consumed_at' => now()])) {
            throw new RuntimeException('Peça um código para continuar.');
        }

        return $row->refresh();
    }

    /**
     * Reserva a tentativa no banco antes de conferir (atômico): pedidos simultâneos não passam do limite.
     *
     * @throws RuntimeException tentativas esgotadas
     */
    protected function reserveAttempt(Model $row): void
    {
        $model = $this->model();
        if (! $model::whereKey($row->getKey())->whereNull('consumed_at')->where('attempts', '<', static::MAX_ATTEMPTS)->increment('attempts')) {
            throw new RuntimeException('Tentativas esgotadas. Peça um novo código.');
        }
        $row->refresh();
    }

    /** Código errado, com as tentativas que restam. */
    protected function wrongCode(Model $row): RuntimeException
    {
        $left = static::MAX_ATTEMPTS - (int) $row->getAttribute('attempts');

        return new RuntimeException(match (true) {
            $left <= 0 => 'Tentativas esgotadas. Peça um novo código.',
            $left === 1 => 'Código incorreto. Você ainda tem 1 tentativa.',
            default => "Código incorreto. Você ainda tem {$left} tentativas.",
        });
    }

    protected function query(string $purpose, Model $subject): Builder
    {
        $model = $this->model();

        return $model::where('purpose', $purpose)->where('subject_type', $this->type($subject))->where('subject_id', $subject->getKey());
    }

    protected function type(Model $subject): string
    {
        return match (true) {
            $subject instanceof Recipient => 'recipient',
            $subject instanceof Signup => 'signup',
            default => 'user',
        };
    }

    /** Prefixo do HMAC: o WhatsApp mantém o formato original (códigos já emitidos continuam valendo). */
    protected function hashPrefix(): string
    {
        return '';
    }

    protected function hash(string $purpose, Model $subject, string $code): string
    {
        return hash_hmac('sha256', $this->hashPrefix().$purpose.'|'.$this->type($subject).'|'.$subject->getKey().'|'.$code, (string) config('app.key'));
    }
}
