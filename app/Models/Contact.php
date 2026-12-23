<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Contato da agenda da conta: todos os usuários da conta veem, usam e editam (user_id é só quem cadastrou). Só o nome é
 * obrigatório; e-mail, celular (dígitos com o DDI), CPF ou CNPJ (sem pontuação) e empresa são opcionais. O CPF ou CNPJ
 * também chega sozinho, quando a pessoa o digita ao assinar um envelope enviado a ela (App\Services\ContactBook;
 * tax_id_from_signature, até alguém da conta trocar o número).
 */
class Contact extends Model
{
    use BelongsToAccount, HasNumericKey, LogsActivity;

    protected $fillable = ['account_id', 'user_id', 'name', 'email', 'phone', 'tax_id', 'company'];

    protected $casts = ['tax_id_from_signature' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(function (Contact $c) {
            if ($c->isDirty('tax_id') && $c->tax_id_from_signature) {
                $c->tax_id_from_signature = false;
            }
        });
    }

    /** Linha da lista de Contatos (e o que o formulário edita), com o celular e o CPF ou CNPJ só como dígitos e formatado. */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'tax_id' => $this->tax_id ? TaxId::format($this->tax_id) : null,
            'company' => $this->company,
        ];
    }

    /**
     * Pesquisa da lista e das sugestões: nome (todas as palavras, sem diferença de acentos: NameSearch), e-mail e empresa
     * e, quando o texto tem números, o celular e o CPF ou CNPJ (sem a pontuação digitada). O celular só com um texto sem
     * letras (dígitos e pontuação): os números de "joao123@…" não trazem quem tem 123 no celular.
     */
    public function scopeSearch(Builder $q, string $text, bool $company = true): Builder
    {
        $like = '%'.addcslashes($text, '%_\\').'%';
        $digits = (string) preg_replace('/\D+/', '', $text);
        $phone = ! preg_match('/[\p{L}@_]/u', $text);

        return $q->where(function ($w) use ($like, $digits, $company, $text, $phone) {
            $w->where(fn ($n) => NameSearch::apply($n, $text))->orWhereLike('email', $like);
            if ($company) {
                $w->orWhereLike('company', $like);
            }
            if (strlen($digits) >= 3) {
                $w->when($phone, fn ($p) => $p->orWhereLike('phone', "%{$digits}%"))->orWhereLike('tax_id', '%'.TaxId::normalize($text).'%');
            }
        });
    }

    /** Nome para comparar: sem acentos, sem diferença de maiúsculas e com um espaço só entre as palavras. */
    public static function nameKey(?string $name): string
    {
        return Str::lower(Str::squish(Str::ascii((string) $name)));
    }

    /** E-mail e celular como a agenda guarda: e-mail minúsculo e celular só com dígitos e o DDI (null se vazio). */
    public static function normalizedEmail(?string $email): ?string
    {
        $e = mb_strtolower(trim((string) $email));

        return $e !== '' ? $e : null;
    }

    public static function normalizedPhone(?string $phone): ?string
    {
        return Phone::normalize($phone);
    }

    /** O log de atividades guarda o CPF ou CNPJ parcialmente oculto (o número completo fica só no contato). */
    public function activityChanges(array $changes): array
    {
        unset($changes['tax_id_from_signature']);
        if (array_key_exists('tax_id', $changes)) {
            $changes['tax_id'] = $changes['tax_id'] ? TaxId::mask($changes['tax_id']) : null;
        }

        return $changes;
    }
}
