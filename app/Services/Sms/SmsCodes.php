<?php

namespace App\Services\Sms;

use App\Models\Account;
use App\Models\Recipient;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

/**
 * Códigos de 6 dígitos enviados por SMS: cadastro público, confirmação do celular, recuperação de senha, entrar sem a
 * senha, verificação em duas etapas e autenticação do signatário. Mesmas regras dos códigos do WhatsApp (VerificationCodes), em tabela própria.
 *
 * Firebase como método principal (04/12/2026, FirebasePhoneAuth): nas finalidades do Firebase e com o app web, o
 * código não sai daqui. O registro nasce com `via = firebase`, o navegador recebe o desafio (flash `firebaseSms` do
 * Inertia ou `challenge()` nas respostas JSON) e pede o SMS ao Firebase. O código digitado volta como token do Firebase
 * e é conferido em verify(). Se o Firebase não enviar, o navegador chama fallback() e o código sai pela SMS Mais na
 * hora; o reenvio de um código do Firebase também sai pela SMS Mais (ele pode não ter chegado).
 */
class SmsCodes extends VerificationCodes
{
    /** Finalidade do código => ação do SMS que envia o texto. */
    public const PURPOSES = ['signup' => 'signup_verification', 'phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code', 'login' => 'login_code', 'two_factor' => 'two_factor_code'];

    /** Desafio do Firebase guardado para a reserva (cache, enquanto o código vale). */
    public const HANDLE_KEY = 'sms.firebase.';

    /** Desafios desta sessão (a reserva só vale para quem recebeu o desafio). */
    public const SESSION_KEY = 'sms_firebase_handles';

    /** Último desafio do Firebase desta requisição (para as respostas JSON). @var array<string, mixed>|null */
    protected ?array $challenge = null;

    public function __construct(protected SmsService $sms, protected FirebasePhoneAuth $firebase) {}

    protected function purposes(): array
    {
        return self::PURPOSES;
    }

    protected function model(): string
    {
        return SmsCode::class;
    }

    protected function channel(): string
    {
        return 'sms';
    }

    protected function hashPrefix(): string
    {
        return 'sms|';
    }

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        // SMS é curto: a pessoa é chamada pelo primeiro nome.
        $values['nome'] = SmsService::firstName($values['nome'] ?? '');
        $this->sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context + ['origin' => self::origin()]);
    }

    /** Endereço onde o código é digitado, para a linha "@host #código" do SMS (SmsService::compose). */
    public static function origin(): ?string
    {
        return parse_url((string) config('app.url'), PHP_URL_HOST) ?: null;
    }

    public function send(string $purpose, Model $subject, string $phone, array $context = [], array $values = []): Model
    {
        if ($this->firebase->wanted($purpose) && ! $this->pendingFirebase($purpose, $subject)) {
            return $this->sendViaFirebase($purpose, $subject, $phone, $context, $values);
        }

        return parent::send($purpose, $subject, $phone, $context, $values);
    }

    /** Desafio do Firebase criado nesta requisição (null: o código saiu pela SMS Mais). @return array<string, mixed>|null */
    public function challenge(): ?array
    {
        return $this->challenge;
    }

    /** Código do Firebase ainda valendo: o próximo pedido (reenvio) sai pela SMS Mais. */
    protected function pendingFirebase(string $purpose, Model $subject): bool
    {
        $last = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();

        return $last?->via === FirebasePhoneAuth::PROVIDER && $last->usable();
    }

    /**
     * Registra o código do Firebase (sem enviar nada daqui) e entrega o desafio ao navegador. Mesmas regras de
     * disponibilidade, cota, intervalo e limite por hora do envio pela SMS Mais.
     *
     * @param  array<string, mixed>  $context
     * @param  array<string, string|null>  $values
     */
    protected function sendViaFirebase(string $purpose, Model $subject, string $phone, array $context, array $values): SmsCode
    {
        $action = self::PURPOSES[$purpose];
        if (! $this->sms->ready($action)) {
            throw new RuntimeException('O envio por SMS não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $def = SmsActions::get($action) ?? [];
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        if (! empty($def['quota']) && empty($def['force']) && ! $this->sms->hasQuota($account)) {
            throw new RuntimeException('O limite mensal de SMS do plano foi atingido.');
        }
        $this->guard($purpose, $subject);

        $message = new SmsMessage([
            'action' => $action,
            'to' => Phone::normalize($phone) ?? (string) preg_replace('/\D+/', '', $phone),
            'account_id' => $context['account_id'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'recipient_id' => $context['recipient_id'] ?? null,
            'envelope_id' => $context['envelope_id'] ?? null,
            'signup_id' => $context['signup_id'] ?? null,
            'body' => 'Código de verificação pedido ao Firebase (texto do Firebase).',
            'segments' => 1,
            'provider' => FirebasePhoneAuth::PROVIDER,
            'status' => 'accepted',
            'counts_quota' => ! empty($def['quota']),
            'sent_at' => now(),
        ]);
        $message->recordAttempt(FirebasePhoneAuth::PROVIDER, 'accepted', 'Desafio entregue ao navegador.');
        $message->save();

        $row = SmsCode::create([
            'purpose' => $purpose,
            'subject_type' => $this->type($subject),
            'subject_id' => $subject->getKey(),
            'phone' => $phone,
            // Nenhum código digitado confere com este registro: só o token do Firebase (verify).
            'code_hash' => hash('sha256', random_bytes(32)),
            'via' => FirebasePhoneAuth::PROVIDER,
            'sms_message_id' => $message->id,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->query($purpose, $subject)->whereNull('consumed_at')->whereKeyNot($row->id)->update(['consumed_at' => now()]);

        $handle = Str::random(40);
        Cache::put(self::HANDLE_KEY.$handle, [
            'row' => $row->id, 'subject' => [$subject::class, $subject->getKey()], 'context' => $context, 'values' => $values,
        ], now()->addMinutes(self::TTL_MINUTES));
        if (request()->hasSession()) {
            $handles = array_slice([...(array) request()->session()->get(self::SESSION_KEY, []), $handle], -5);
            request()->session()->put(self::SESSION_KEY, $handles);
        }
        $this->challenge = $this->firebase->challenge($handle, $purpose, $phone);
        // Telas do Inertia recebem o desafio uma vez (fora do histórico do navegador); respostas JSON usam challenge().
        if (! request()->expectsJson()) {
            Inertia::flash('firebaseSms', $this->challenge);
        }

        return $row;
    }

    /**
     * O Firebase não enviou o SMS (reCAPTCHA, cota, número recusado...): o mesmo pedido sai pela SMS Mais, sem o
     * intervalo de reenvio. $reason: o código de erro do Firebase, para o histórico.
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function fallback(string $handle, ?string $reason = null): SmsCode
    {
        $handles = request()->hasSession() ? (array) request()->session()->get(self::SESSION_KEY, []) : [];
        $data = in_array($handle, $handles, true) ? Cache::pull(self::HANDLE_KEY.$handle) : null;
        $row = is_array($data) ? SmsCode::find($data['row'] ?? 0) : null;
        [$class, $id] = is_array($data) ? (array) ($data['subject'] ?? []) + [null, null] : [null, null];
        $subject = in_array($class, [User::class, Signup::class, Recipient::class], true) ? $class::find($id) : null;
        if (! $row || ! $subject || $row->consumed_at || $row->via !== FirebasePhoneAuth::PROVIDER) {
            throw new RuntimeException('Peça um novo código.');
        }
        request()->session()->put(self::SESSION_KEY, array_values(array_diff($handles, [$handle])));
        $reason = is_string($reason) && preg_match('#^[a-z]+/[a-z0-9-]{2,60}$#', $reason) ? $reason : 'erro no navegador';
        if ($message = SmsMessage::find($row->sms_message_id)) {
            $message->recordAttempt(FirebasePhoneAuth::PROVIDER, SmsException::REJECTED, "O Firebase não enviou ({$reason}); o código saiu pela SMS Mais.");
            $message->forceFill(['status' => 'failed', 'error' => "O Firebase não enviou ({$reason}).", 'failed_at' => now()])->save();
        }

        /** @var SmsCode */
        return $this->issue($row->purpose, $subject, $row->phone, (array) ($data['context'] ?? []), (array) ($data['values'] ?? []), cooldown: false);
    }

    /** Confere os 6 dígitos (SMS Mais) ou o token do Firebase do código pedido ao Firebase. */
    public function verify(string $purpose, Model $subject, string $code): Model
    {
        if (! FirebasePhoneAuth::looksLikeToken($code)) {
            return parent::verify($purpose, $subject, $code);
        }
        $row = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();
        if (! $row || $row->via !== FirebasePhoneAuth::PROVIDER) {
            throw new RuntimeException('Peça um código para continuar.');
        }
        if ($row->expires_at->isPast()) {
            throw new RuntimeException('O código expirou. Peça um novo.');
        }
        try {
            $claims = $this->firebase->verify(trim($code), $row->phone, $row->created_at);
        } catch (RuntimeException) {
            throw new RuntimeException('Não conseguimos confirmar o código. Peça um novo.');
        }
        // Uso único do token e do código.
        if (! Cache::add('sms.firebase.used.'.hash('sha256', trim($code)), 1, now()->addHour())
            || ! SmsCode::whereKey($row->id)->whereNull('consumed_at')->update(['consumed_at' => now()])) {
            throw new RuntimeException('Peça um código para continuar.');
        }
        if ($message = SmsMessage::find($row->sms_message_id)) {
            $message->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
        }
        $this->firebase->forgetUser((string) $claims['sub']);

        return $row->refresh();
    }
}
