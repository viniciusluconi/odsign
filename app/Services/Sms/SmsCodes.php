<?php

namespace App\Services\Sms;

use App\Models\Account;
use App\Models\Recipient;
use App\Models\SmsCode;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

/**
 * Códigos de 6 dígitos enviados por SMS: confirmação do celular, recuperação de senha, entrar sem a
 * senha e autenticação do signatário. Mesmas regras dos códigos do WhatsApp (VerificationCodes), em tabela própria.
 *
 * Firebase como método principal (04/12/2026, FirebasePhoneAuth): nas finalidades do Firebase e com o app web, o
 * código não sai daqui. O registro nasce com `via = firebase`, o navegador recebe o desafio (flash `firebaseSms` do
 * Inertia ou `challenge()` nas respostas JSON) e pede o SMS ao Firebase. O código digitado volta como token do Firebase
 * e é conferido em verify(). Se o Firebase não enviar, o navegador chama fallback() e o código sai pela SMS Mais na
 * hora; o reenvio de um código do Firebase também sai pela SMS Mais (ele pode não ter chegado).
 *
 * Código para entrar e recuperação de senha (23/12/2026): o navegador manda só o reCAPTCHA, e o pedido ao Firebase e a
 * conferência dos 6 dígitos são feitos daqui (sendFromServer, verifyOnServer), sem o celular da conta no navegador. Se o
 * Firebase recusar, o código sai pela SMS Mais no mesmo pedido.
 *
 * Com PHONE_OTP_PROVIDER=comtele (25/12/2026), os códigos da conta saem do PhoneOtpService, sem o Firebase; os que o Firebase
 * já tinha mandado seguem conferidos nele. O código de quem assina (`signing`) não muda.
 */
class SmsCodes extends VerificationCodes
{
    /** Finalidade do código => ação do SMS que envia o texto. */
    public const PURPOSES = ['phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code', 'login' => 'login_code'];

    /** Desafio do Firebase guardado para a reserva (cache, enquanto o código vale). */
    public const HANDLE_KEY = 'sms.firebase.';

    /** Sessão da verificação no Firebase (cifrada, em cache enquanto o código vale), por registro do código. */
    public const SESSION_INFO_KEY = 'sms.firebase.session.';

    /** Desafios desta sessão (a reserva só vale para quem recebeu o desafio). */
    public const SESSION_KEY = 'sms_firebase_handles';

    /** Último desafio do Firebase desta requisição (para as respostas JSON). @var array<string, mixed>|null */
    protected ?array $challenge = null;

    public function __construct(protected SmsService $sms, protected FirebasePhoneAuth $firebase, protected PhoneOtpService $otp) {}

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
        $this->sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context);
    }

    public function ttl(string $purpose): int
    {
        return PhoneOtpService::handles($purpose) ? $this->otp->ttl($purpose) : parent::ttl($purpose);
    }

    public function send(string $purpose, Model $subject, string $phone, array $context = [], array $values = []): Model
    {
        if (PhoneOtpService::handles($purpose)) {
            return $this->otp->send($purpose, $subject, $phone, $context, $values);
        }
        if ($this->firebase->wanted($purpose) && ! $this->pendingFirebase($purpose, $subject)) {
            return $this->sendViaFirebase($purpose, $subject, $phone, $context, $values);
        }
        if (($captcha = $this->firebase->captcha($purpose)) !== null && ! $this->pendingFirebase($purpose, $subject)) {
            return $this->sendFromServer($captcha, $purpose, $subject, $phone, $context, $values);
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
        $this->guardFirebase($purpose, $subject, $context);
        $message = $this->firebaseMessage($purpose, $phone, $context);
        $message->recordAttempt(FirebasePhoneAuth::PROVIDER, 'accepted', 'Desafio entregue ao navegador.');
        $message->save();
        $row = $this->firebaseRow($purpose, $subject, $phone, $message);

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
     * Código para entrar e recuperação de senha: o servidor pede o SMS ao Firebase com o reCAPTCHA do navegador. Se o
     * Firebase não enviar, o mesmo pedido sai pela SMS Mais na hora. Mesmas regras de disponibilidade, intervalo e limite.
     *
     * @param  array<string, mixed>  $context
     * @param  array<string, string|null>  $values
     */
    protected function sendFromServer(string $captcha, string $purpose, Model $subject, string $phone, array $context, array $values): SmsCode
    {
        $this->guardFirebase($purpose, $subject, $context);
        $message = $this->firebaseMessage($purpose, $phone, $context);
        try {
            $session = $this->firebase->sendCode($phone, $captcha);
        } catch (RuntimeException $e) {
            $this->firebaseFailed($message, $e->getMessage());

            /** @var SmsCode */
            return $this->issue($purpose, $subject, $phone, $context, $values, cooldown: false);
        }
        $message->recordAttempt(FirebasePhoneAuth::PROVIDER, 'accepted', 'Pedido pelo servidor.');
        $message->save();
        $row = $this->firebaseRow($purpose, $subject, $phone, $message);
        Cache::put(self::SESSION_INFO_KEY.$row->id, Crypt::encryptString($session), now()->addMinutes(self::TTL_MINUTES));

        return $row;
    }

    /**
     * Ação pronta, cota, intervalo de reenvio e limite por hora antes de um código pelo Firebase.
     *
     * @param  array<string, mixed>  $context
     */
    protected function guardFirebase(string $purpose, Model $subject, array $context): void
    {
        $action = self::PURPOSES[$purpose];
        if (! $this->sms->ready($action)) {
            throw new RuntimeException('O envio por SMS não está disponível no momento. Tente mais tarde ou fale com o suporte.');
        }
        $account = isset($context['account_id']) ? Account::query()->find($context['account_id']) : null;
        $this->sms->assertQuota($action, SmsActions::get($action) ?? [], $account, $context);
        $this->guard($purpose, $subject);
    }

    /** SMS do histórico pedido ao Firebase (ainda não salvo). @param array<string, mixed> $context */
    protected function firebaseMessage(string $purpose, string $phone, array $context): SmsMessage
    {
        $action = self::PURPOSES[$purpose];

        return new SmsMessage([
            'action' => $action,
            'to' => Phone::stored($phone) ?? (string) preg_replace('/\D+/', '', $phone),
            'account_id' => $context['account_id'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'recipient_id' => $context['recipient_id'] ?? null,
            'envelope_id' => $context['envelope_id'] ?? null,
            'signup_id' => $context['signup_id'] ?? null,
            'body' => 'Código de verificação pedido ao Firebase (texto do Firebase).',
            'segments' => 1,
            'provider' => FirebasePhoneAuth::PROVIDER,
            'status' => 'accepted',
            'counts_quota' => ! empty(SmsActions::get($action)['quota']),
            'sent_at' => now(),
        ]);
    }

    /** O Firebase não enviou: o histórico guarda o código do erro (e o código sai pela SMS Mais em seguida). */
    protected function firebaseFailed(SmsMessage $message, string $reason): void
    {
        $message->recordAttempt(FirebasePhoneAuth::PROVIDER, SmsException::REJECTED, "O Firebase não enviou ({$reason}); o código saiu pela SMS Mais.");
        $message->forceFill(['status' => 'failed', 'error' => "O Firebase não enviou ({$reason}).", 'failed_at' => now()])->save();
    }

    /** Registro do código que o Firebase enviou; os anteriores deixam de valer. */
    protected function firebaseRow(string $purpose, Model $subject, string $phone, SmsMessage $message): SmsCode
    {
        $row = SmsCode::create([
            'purpose' => $purpose,
            'subject_type' => $this->type($subject),
            'subject_id' => $subject->getKey(),
            'phone' => $phone,
            // Nenhum código digitado confere com este registro: só o Firebase confere (verify).
            'code_hash' => hash('sha256', random_bytes(32)),
            'via' => FirebasePhoneAuth::PROVIDER,
            'sms_message_id' => $message->id,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->query($purpose, $subject)->whereNull('consumed_at')->whereKeyNot($row->id)->update(['consumed_at' => now()]);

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
        $subject = in_array($class, [User::class, Recipient::class], true) ? $class::find($id) : null;
        if (! $row || ! $subject || $row->consumed_at || $row->via !== FirebasePhoneAuth::PROVIDER) {
            throw new RuntimeException('Peça um novo código.');
        }
        request()->session()->put(self::SESSION_KEY, array_values(array_diff($handles, [$handle])));
        $reason = is_string($reason) && preg_match('#^[a-z]+/[a-z0-9-]{2,60}$#', $reason) ? $reason : 'erro no navegador';
        if ($message = SmsMessage::find($row->sms_message_id)) {
            $this->firebaseFailed($message, $reason);
        }

        /** @var SmsCode */
        return $this->issue($row->purpose, $subject, $row->phone, (array) ($data['context'] ?? []), (array) ($data['values'] ?? []), cooldown: false);
    }

    /** Confere os 6 dígitos (SMS Mais ou, pelo servidor, no Firebase) ou o token do Firebase do código pedido no navegador. */
    public function verify(string $purpose, Model $subject, string $code): Model
    {
        if (in_array($purpose, FirebasePhoneAuth::SERVER_PURPOSES, true)) {
            $row = $this->query($purpose, $subject)->whereNull('consumed_at')->latest('id')->first();

            return $row instanceof SmsCode && $row->via === FirebasePhoneAuth::PROVIDER
                ? $this->verifyOnServer($row, $code)
                : parent::verify($purpose, $subject, $code);
        }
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

    /** Os 6 dígitos de um código pedido pelo servidor, conferidos no Firebase, com o mesmo limite de tentativas. */
    protected function verifyOnServer(SmsCode $row, string $code): SmsCode
    {
        $session = Cache::get(self::SESSION_INFO_KEY.$row->id);
        if ($row->expires_at->isPast() || ! is_string($session)) {
            throw new RuntimeException('O código expirou. Peça um novo.');
        }
        $this->reserveAttempt($row);
        $digits = (string) preg_replace('/\D+/', '', $code);
        $result = strlen($digits) === 6
            ? $this->firebase->checkCode(Crypt::decryptString($session), $digits, $row->phone)
            : ['status' => 'wrong', 'uid' => null];
        if ($result['uid'] !== null) {
            $this->firebase->forgetUser($result['uid']);
        }
        if ($result['status'] === 'unavailable') {
            // O Firebase não respondeu: a tentativa não foi da pessoa.
            SmsCode::whereKey($row->id)->where('attempts', '>', 0)->decrement('attempts');

            throw new RuntimeException('Não conseguimos conferir o código agora. Tente de novo.');
        }
        if ($result['status'] !== 'ok') {
            throw $result['status'] === 'wrong' ? $this->wrongCode($row) : new RuntimeException('O código expirou. Peça um novo.');
        }
        // Uso único: só um pedido consome o código.
        if (! SmsCode::whereKey($row->id)->whereNull('consumed_at')->update(['consumed_at' => now()])) {
            throw new RuntimeException('Peça um código para continuar.');
        }
        Cache::forget(self::SESSION_INFO_KEY.$row->id);
        SmsMessage::find($row->sms_message_id)?->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();

        return $row->refresh();
    }
}
