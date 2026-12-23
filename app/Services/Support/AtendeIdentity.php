<?php

namespace App\Services\Support;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Quem conversa com o atendimento (Libredesk). A identidade vem só dos cabeçalhos que o servidor do Libredesk acrescenta a
 * cada chamada de ferramenta, que o modelo não vê nem altera: o login assinado pelo ODSign no chat do app (id externo do
 * contato, SupportChat) ou o código que o ODSign mandou ao e-mail de login, confirmado na conversa e guardado por contato
 * do Libredesk. O e-mail digitado no chat nunca basta.
 *
 * Pelo código por e-mail ficam de fora o Superadmin e quem usa a verificação em duas etapas: o código não pode valer mais
 * que o segundo fator. Logados no app, já passaram por ele.
 */
final class AtendeIdentity
{
    public const CODE_SECONDS = 600;

    /** Tentativas por código; errou todas, a pessoa pede outro. */
    public const CODE_ATTEMPTS = 3;

    private const CODES_PER_CONTACT_PER_HOUR = 5;

    private const CODES_PER_EMAIL_PER_HOUR = 3;

    /** Validade da confirmação por código: o visitante do chat é um navegador. */
    public const LINK_SECONDS = 12 * 3600;

    private function __construct(
        public readonly int $contactId,
        public readonly string $contactType,
        private readonly string $externalId,
    ) {}

    public static function fromRequest(Request $request): ?self
    {
        $id = trim((string) $request->header('X-Libredesk-Contact-Id'));
        $type = trim((string) $request->header('X-Libredesk-Contact-Type'));
        if (! preg_match('/^[1-9][0-9]{0,17}$/D', $id) || ! in_array($type, ['visitor', 'contact'], true)) {
            return null;
        }

        return new self((int) $id, $type, trim((string) $request->header('X-Libredesk-Contact-External-Id')));
    }

    /** O `external_user_id` do JWT do chat no app: o id do usuário e uma assinatura que só o ODSign gera. */
    public static function externalIdFor(User $user): string
    {
        return 'ods-'.$user->getKey().'.'.self::signature((string) $user->getKey());
    }

    /** O usuário confirmado nesta conversa (pelo login no app ou pelo código), ou null. */
    public function user(): ?User
    {
        if ($user = self::eligible($this->login(), viaApp: true)) {
            return $user;
        }
        // Sem login no app, ou com um que não é atendido (o do Superadmin), vale o código confirmado nesta conversa.
        $link = Cache::get($this->key('link'));

        return is_array($link) && is_int($link['user'] ?? null) ? self::eligible(User::find($link['user']), viaApp: false) : null;
    }

    /** Quem está logado no app onde o chat foi aberto, atendido ou não; null no site. */
    public function login(): ?User
    {
        return $this->contactType === 'contact' && preg_match('/^ods-([0-9]+)\.([0-9a-f]{32})$/D', $this->externalId, $m) && hash_equals(self::signature($m[1]), $m[2])
            ? User::find((int) $m[1]) : null;
    }

    /**
     * O login do app vale mais que o código. Confirmar outra conta aqui faria o assistente achar que trata dela, com as
     * ferramentas agindo na do login.
     */
    private function refuseOtherAccount(): void
    {
        if ($user = self::eligible($this->login(), viaApp: true)) {
            throw new SupportToolDenied('A pessoa já está identificada pelo login no app: '.$user->name.' ('.$user->email.'), e as ferramentas agem nessa conta. Não peça código. Para tratar de outra conta, ela precisa sair do app, entrar com essa outra e abrir o chat por lá.');
        }
    }

    /**
     * Manda um código ao e-mail, se ele for de um usuário atendido por código. A resposta é a mesma em qualquer caso, para
     * não revelar quem tem conta; com um e-mail sem conta, o código pendente nunca confere.
     *
     * @return array<string, mixed>
     */
    public function sendCode(string $email): array
    {
        $this->refuseOtherAccount();
        $email = mb_strtolower(trim($email), 'UTF-8');
        if (mb_strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new SupportToolDenied('Peça o e-mail completo que a pessoa usa para entrar no ODSign.');
        }
        $emailKey = hash('sha256', $email);
        foreach (["atende-codes:contact:{$this->contactId}" => self::CODES_PER_CONTACT_PER_HOUR, "atende-codes:email:$emailKey" => self::CODES_PER_EMAIL_PER_HOUR] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new SupportToolDenied('Já foram enviados vários códigos agora. Peça para a pessoa conferir a caixa de entrada e o spam, ou tentar de novo em uma hora.');
            }
            RateLimiter::hit($key, 3600);
        }
        $user = self::eligible(User::where('email', $email)->first(), viaApp: false);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nonce = bin2hex(random_bytes(16));
        Cache::put($this->key('code'), ['user' => $user?->getKey(), 'nonce' => $nonce, 'hash' => self::codeHash($nonce, $code)], self::CODE_SECONDS);
        if ($user) {
            app(Notifier::class)->supportCode($user->email, ['codigo' => $code, 'nome' => $user->name, 'minutos' => (string) (self::CODE_SECONDS / 60)]);
        }

        return [
            'feito' => true,
            'orientacao' => 'Se o e-mail for de um usuário do ODSign que pode ser atendido por código, chegou nele um código de 6 dígitos, válido por 10 minutos, com o assunto "Código para o atendimento do ODSign". Peça o código e use odsign_confirmar_codigo. Se não chegar em alguns minutos, peça para conferir o spam e se a pessoa entra no ODSign com outro e-mail. Quem usa a verificação em duas etapas não recebe o código: oriente a entrar no app e abrir o chat por lá.',
        ];
    }

    /** @return array<string, mixed> */
    public function confirmCode(string $code): array
    {
        $this->refuseOtherAccount();
        $pending = Cache::get($this->key('code'));
        if (! is_array($pending)) {
            throw new SupportToolDenied('Não há código pendente nesta conversa, ou ele venceu. Peça o e-mail de novo e use odsign_identificar_pessoa.');
        }
        $attempts = 'atende-code-attempts:'.$pending['nonce'];
        if (RateLimiter::tooManyAttempts($attempts, self::CODE_ATTEMPTS)) {
            Cache::forget($this->key('code'));
            throw new SupportToolDenied('O código foi digitado errado muitas vezes e foi cancelado. Use odsign_identificar_pessoa para mandar outro.');
        }
        RateLimiter::hit($attempts, self::CODE_SECONDS);
        $digits = preg_replace('/\D+/', '', $code) ?? '';
        $user = is_int($pending['user']) && hash_equals($pending['hash'], self::codeHash($pending['nonce'], $digits))
            ? self::eligible(User::find($pending['user']), viaApp: false) : null;
        if (! $user) {
            throw new SupportToolDenied('Código incorreto. Peça para a pessoa conferir o último e-mail do ODSign e digitar o código de novo.');
        }
        Cache::forget($this->key('code'));
        Cache::put($this->key('link'), ['user' => $user->getKey()], self::LINK_SECONDS);
        ActivityLog::record('support_identity', $user, [], 'Identidade confirmada por código no chat do atendimento ('.$user->email.')', system: true);

        return [
            'confirmado' => true,
            'pessoa' => ['nome' => $user->name, 'email' => $user->email],
            'orientacao' => 'As outras ferramentas já agem na conta desta pessoa. Comece por odsign_resumo_da_conta.',
        ];
    }

    /** @return array<string, mixed> */
    public function forget(): array
    {
        Cache::forget($this->key('link'));
        Cache::forget($this->key('code'));

        return [
            'feito' => true,
            'orientacao' => $this->user() !== null
                ? 'A identificação desta conversa vem do login da pessoa no app e continua valendo. Para tratar de outra conta, ela precisa sair do app e entrar com essa outra conta.'
                : 'A conversa não está mais ligada a nenhuma conta. Para continuar, identifique a pessoa de novo.',
        ];
    }

    private static function eligible(?User $user, bool $viaApp): ?User
    {
        if (! $user || ! $user->account_id || $user->is_superadmin) {
            return null;
        }

        return $viaApp || ! $user->two_factor_confirmed_at ? $user : null;
    }

    private function key(string $what): string
    {
        return "atende:$what:{$this->contactId}";
    }

    private static function signature(string $userId): string
    {
        return substr(hash_hmac('sha256', "atende-login:$userId", (string) config('app.key')), 0, 32);
    }

    private static function codeHash(string $nonce, string $code): string
    {
        return hash_hmac('sha256', "atende-code:$nonce:$code", (string) config('app.key'));
    }
}
