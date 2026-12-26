<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Model;

/**
 * Tabela de preços do Pague pelo uso e do excedente, de um dia 1º (starts_on) até a próxima começar (Superadmin › Planos › Pague
 * pelo uso). As contas são em centavos, e cada envelope paga o preço da faixa em que cai, só a parte que está nela. Os grátis saem
 * antes e não ocupam lugar nas faixas: o primeiro cobrado é sempre o 1º da primeira.
 */
class UsagePrice extends Model
{
    use HasNumericKey, LogsActivity;

    protected $fillable = ['starts_on', 'free_envelopes', 'free_months', 'tiers', 'overage_price', 'minimum', 'link_price', 'custom_link_price'];

    /** Os preços dos links curtos com que a tabela nasce, os mesmos das colunas. */
    protected $attributes = ['link_price' => 0.10, 'custom_link_price' => 1.50];

    /**
     * tiers: [{up_to: último envelope da faixa ou null na última, price: "1.99"}]; free_months: meses grátis desde o cadastro. link_price: cada link
     * curto criado; custom_link_price: cada final personalizado, por mês.
     */
    protected $casts = ['starts_on' => 'date', 'free_envelopes' => 'integer', 'free_months' => 'integer', 'tiers' => 'array', 'overage_price' => 'decimal:2', 'minimum' => 'decimal:2',
        'link_price' => 'decimal:2', 'custom_link_price' => 'decimal:2'];

    /** A tabela que vale num mês (aaaa-mm-01). */
    public static function forMonth(string $month): self
    {
        return self::query()->whereDate('starts_on', '<=', $month)->orderByDesc('starts_on')->firstOrFail();
    }

    /** Já começou a valer: não muda nem sai, porque há (ou pode haver) uso contado por ela. */
    public function started(): bool
    {
        return $this->starts_on->toDateString() <= Dates::today();
    }

    /**
     * Quanto custam $envelopes do Pague pelo uso num mês, com $free grátis.
     *
     * @return array{envelopes: int, free: int, lines: list<array{from: int, to: int, quantity: int, price: float, amount: float}>, amount: float}
     */
    public function usage(int $envelopes, int $free): array
    {
        $free = max(0, min($free, $envelopes));
        $charged = $envelopes - $free;
        [$lines, $cents, $last] = [[], 0, 0];
        foreach ($this->tiers as $tier) {
            $to = min($charged, $tier['up_to'] ?? $charged);
            if ($to <= $last) {
                break;
            }
            $lines[] = self::line($last + 1, $to, $tier['price']);
            $cents += self::cents($tier['price']) * ($to - $last);
            $last = $to;
        }

        return ['envelopes' => $envelopes, 'free' => $free, 'lines' => $lines, 'amount' => $cents / 100];
    }

    /** O excedente: todos ao mesmo preço, sem grátis. @return array{envelopes: int, free: int, lines: list<array<string, int|float>>, amount: float} */
    public function overage(int $envelopes): array
    {
        return [
            'envelopes' => $envelopes, 'free' => 0,
            'lines' => $envelopes > 0 ? [self::line(1, $envelopes, $this->overage_price)] : [],
            'amount' => self::cents($this->overage_price) * $envelopes / 100,
        ];
    }

    /**
     * O que o Pague pelo uso cobra além dos envelopes: os links curtos criados e os finais personalizados do mês, cada um ao seu preço. Sem
     * nenhum, a lista é vazia.
     *
     * @return list<array{key: string, quantity: int, price: float, amount: float}>
     */
    public function extras(int $links, int $customs): array
    {
        $line = fn (string $key, int $quantity, string|float $price) => ['key' => $key, 'quantity' => $quantity, 'price' => self::cents($price) / 100, 'amount' => self::cents($price) * $quantity / 100];

        return array_values(array_filter([$line(ShortUrlRecord::LINK, $links, $this->link_price), $line(ShortUrlRecord::CUSTOM, $customs, $this->custom_link_price)], fn (array $l) => $l['quantity'] > 0));
    }

    /** @return array{from: int, to: int, quantity: int, price: float, amount: float} */
    protected static function line(int $from, int $to, string|float $price): array
    {
        $quantity = $to - $from + 1;

        return ['from' => $from, 'to' => $to, 'quantity' => $quantity, 'price' => self::cents($price) / 100, 'amount' => self::cents($price) * $quantity / 100];
    }

    public static function cents(string|float|int $value): int
    {
        return (int) round((float) $value * 100);
    }

    /** A tabela que esta substitui; $except: a que está sendo editada. */
    public function previous(?int $except = null): ?self
    {
        return self::query()->whereDate('starts_on', '<', $this->starts_on)->when($except ?? $this->id, fn ($q, $id) => $q->whereKeyNot($id))->orderByDesc('starts_on')->first();
    }

    /**
     * Algum valor sobe (ou o grátis diminui) em relação à outra tabela: pede o aviso de 30 dias dos Termos. $kind: só o que pesa para quem
     * está no Pague pelo uso ou para quem tem o excedente.
     */
    public function dearerThan(self $other, ?string $kind = null): bool
    {
        if ($kind !== UsageRecord::USAGE && self::cents($this->overage_price) > self::cents($other->overage_price)) {
            return true;
        }
        if ($kind === UsageRecord::OVERAGE) {
            return false;
        }
        if ($this->free_envelopes < $other->free_envelopes || $this->free_months < $other->free_months) {
            return true;
        }
        if (self::cents($this->link_price) > self::cents($other->link_price) || self::cents($this->custom_link_price) > self::cents($other->custom_link_price)) {
            return true;
        }
        // O preço só muda no começo de uma faixa: basta comparar o primeiro envelope de cada uma, das duas tabelas.
        foreach ([...$this->tierStarts(), ...$other->tierStarts()] as $n) {
            if ($this->priceOf($n) > $other->priceOf($n)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> */
    protected function tierStarts(): array
    {
        return [1, ...collect($this->tiers)->pluck('up_to')->filter()->map(fn ($n) => (int) $n + 1)->all()];
    }

    /** Preço, em centavos, do envelope cobrado número $n do mês. */
    protected function priceOf(int $n): int
    {
        $tier = collect($this->tiers)->first(fn (array $t) => $t['up_to'] === null || $n <= (int) $t['up_to']);

        return self::cents($tier['price']);
    }

    public function activityLabel(): string
    {
        return 'Preços do uso a partir de '.Dates::date($this->starts_on->toDateString());
    }
}
