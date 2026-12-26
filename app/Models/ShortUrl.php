<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Support\ShortLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link curto criado por um cliente (ods.li/{code}), com o código sorteado ou, no final personalizado (custom), escolhido pela pessoa. As
 * regras (limite, preço, troca de destino, exclusão e quando ele abre) ficam em App\Services\Links\ShortUrls. Sem conta (account_id nulo), é um
 * dos grátis que qualquer pessoa cria no site (App\Services\Links\FreeLinks).
 */
class ShortUrl extends Model
{
    use BelongsToAccount, HasNumericKey, LogsActivity;

    /** Quem bloqueou: a conferência do Google Web Risk ou a equipe, em Superadmin › Contas e usuários › Links curtos. */
    public const GOOGLE = 'google';

    public const TEAM = 'team';

    protected $fillable = ['account_id', 'user_id', 'code', 'custom', 'url', 'checked_at', 'blocked_at', 'blocked_reason'];

    protected $casts = ['custom' => 'boolean', 'checked_at' => 'datetime', 'blocked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** O link pronto para copiar; sem o domínio curto no ar, o que ele seria. */
    public function address(): string
    {
        return ShortLink::to($this->code) ?? 'https://'.$this->activityLabel();
    }

    /** O domínio do destino, para as telas e os registros. */
    public function host(): string
    {
        return self::hostOf($this->url);
    }

    public static function hostOf(?string $url): string
    {
        return (string) parse_url((string) $url, PHP_URL_HOST);
    }

    /** Pesquisa da lista: pelo código (também colado inteiro, com o domínio) ou por uma parte do destino. */
    public function scopeSearch(Builder $q, string $text): Builder
    {
        // Sem o "%" digitado, que casaria com tudo; o "_" fica, e casa com qualquer letra, também com ele mesmo.
        $like = fn (string $t) => '%'.str_replace('%', '', $t).'%';
        $code = preg_replace('#^(?:https?://)?[^/\s]+\.[^/\s]+/#i', '', $text);

        return $q->where(fn (Builder $w) => $w->whereLike('url', $like($text))->when($code !== '', fn (Builder $c) => $c->orWhereLike('code', $like($code))));
    }

    /** No registro de atividades, do destino vai só o domínio: o endereço pode levar o dado de alguém. A conferência de rotina não aparece. */
    public function activityChanges(array $changes): array
    {
        unset($changes['checked_at']);
        if (isset($changes['url'])) {
            $changes['url'] = self::hostOf($changes['url']);
        }

        return $changes;
    }

    public function activityLabel(): string
    {
        return (ShortLink::domain() ?? 'ods.li').'/'.$this->code;
    }
}
