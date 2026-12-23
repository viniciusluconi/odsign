<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Senhas erradas, no site e nos apps, além das 5 por minuto da mesma pessoa (throttle:login): um teto por rede, contra quem
 * testa uma senha em muitas contas, e um por conta, contra quem testa muitas senhas a partir de várias redes. Só o erro conta:
 * um escritório inteiro entrando na mesma hora não soma nada. Quem já entrou por aquela rede tem a própria contagem nela, então
 * nem os erros dos colegas nem quem erra a senha dela de propósito, de outro lugar, a deixam do lado de fora.
 */
class LoginAttempts
{
    /** Erros a partir da mesma rede em NETWORK_SECONDS, somando todas as contas. */
    public const PER_NETWORK = 60;

    public const NETWORK_SECONDS = 600;

    /** Erros na mesma conta em ACCOUNT_SECONDS: somando as redes em que a pessoa nunca entrou ou em cada uma das dela. */
    public const PER_ACCOUNT = 30;

    public const ACCOUNT_SECONDS = 3600;

    /** Por quanto tempo uma entrada torna a rede conhecida. */
    protected const KNOWN_DAYS = 180;

    /** @var array<string, string> rede conhecida de cada e-mail, já consultada neste pedido */
    protected array $known = [];

    /** O que dizer a quem precisa esperar; null: pode tentar. */
    public function blocked(string $email, ?string $ip): ?string
    {
        $known = $this->known($email, $ip);
        $account = self::accountKey($email, $known);
        if (RateLimiter::tooManyAttempts($account, self::PER_ACCOUNT)) {
            return 'Muitas tentativas de entrar nesta conta. Tente de novo em '.self::minutes($account).' min ou crie uma nova senha em Esqueci minha senha.';
        }
        $network = self::networkKey($ip);

        return $known === '' && RateLimiter::tooManyAttempts($network, self::PER_NETWORK)
            ? 'Muitas tentativas a partir desta conexão. Tente de novo em '.self::minutes($network).' min.'
            : null;
    }

    public function failed(string $email, ?string $ip): void
    {
        RateLimiter::hit(self::accountKey($email, $this->known($email, $ip)), self::ACCOUNT_SECONDS);
        RateLimiter::hit(self::networkKey($ip), self::NETWORK_SECONDS);
    }

    /** Senha certa: zera só a contagem de onde a pessoa está, e não a de quem tenta de outro lugar. */
    public function succeeded(string $email, ?string $ip): void
    {
        RateLimiter::clear(self::accountKey($email, $this->known($email, $ip)));
    }

    /**
     * Criou uma nova senha pelo e-mail: entra com ela de onde estiver, no celular em que a criou e no escritório. Por um dia, a rede
     * em que ela foi criada também tem a própria contagem.
     */
    public function passwordCreated(string $email, ?string $ip): void
    {
        $here = self::block($ip);
        $here !== '' && Cache::put(self::knownKey($email, $here), 1, now()->addDay());
        $this->known = [];
        foreach ($this->networks($email)->push('', $here)->unique() as $network) {
            RateLimiter::clear(self::accountKey($email, $network));
        }
    }

    /** A rede, quando a pessoa já entrou por ela; vazio quando não. */
    protected function known(string $email, ?string $ip): string
    {
        $block = self::block($ip);

        return $this->known[$email.'|'.$ip] ??= $block !== '' && (Cache::has(self::knownKey($email, $block)) || $this->networks($email)->contains($block)) ? $block : '';
    }

    /** @return Collection<int, string> as redes por onde a pessoa já entrou */
    protected function networks(string $email): Collection
    {
        $id = User::where('email', self::normalize($email))->value('id');

        return $id ? ActivityLog::where('target_type', 'User')->where('target_id', (string) $id)->where('action', 'login')
            ->where('created_at', '>=', now()->subDays(self::KNOWN_DAYS))->latest('id')->limit(200)->pluck('ip')
            ->map(fn (?string $ip) => self::block($ip))->filter()->unique()->values() : collect();
    }

    protected static function knownKey(string $email, string $block): string
    {
        return 'login-known:'.hash('sha256', self::normalize($email).'|'.$block);
    }

    protected static function accountKey(string $email, string $known): string
    {
        return 'login-errors:'.hash('sha256', self::normalize($email).'|'.$known);
    }

    /** O bloco do endereço: no celular e em muitas empresas, o final muda a cada conexão. */
    protected static function block(?string $ip): string
    {
        return self::prefix($ip, 3, 6);
    }

    /** Um endereço IPv4; no IPv6, a rede de casa ou da empresa (/64), que tem endereços sem fim. */
    protected static function networkKey(?string $ip): string
    {
        return 'login-errors-network:'.self::prefix($ip, 4, 8);
    }

    protected static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** Primeiros bytes do endereço (IPv4, IPv6); vazio sem um endereço válido. */
    protected static function prefix(?string $ip, int $v4, int $v6): string
    {
        $bytes = (string) @inet_pton((string) $ip);

        return bin2hex(substr($bytes, 0, strlen($bytes) === 4 ? $v4 : $v6));
    }

    protected static function minutes(string $key): int
    {
        return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
    }
}
