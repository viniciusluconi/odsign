<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Cada SMS enviado (ou não enviado) pela plataforma, com o provedor que o aceitou (SMS Mais ou Comtele) e as
 * tentativas por provedor; a situação de entrega chega pelo webhook do provedor ou pela consulta da situação.
 */
class SmsMessage extends Model
{
    public const STATUS_LABELS = [
        'queued' => 'Na fila',
        'uncertain' => 'Sem confirmação',
        'accepted' => 'Aceito pelo provedor',
        'sent' => 'Enviado à operadora',
        'delivered' => 'Entregue',
        'read' => 'Lido',
        'failed' => 'Falhou',
        'skipped' => 'Não enviado',
        'canceled' => 'Cancelado',
    ];

    /** Ordem de avanço: um status antigo que chega atrasado pelo webhook não faz a mensagem "voltar". */
    public const PROGRESS = ['queued' => 0, 'uncertain' => 0, 'accepted' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];

    /** Tentativas guardadas por mensagem (as mais recentes). */
    protected const MAX_ATTEMPTS = 10;

    protected $fillable = ['account_id', 'user_id', 'recipient_id', 'envelope_id', 'payment_id', 'signup_id', 'action', 'reference', 'to', 'body', 'segments', 'provider', 'attempts', 'request_id', 'provider_message_id', 'status', 'provider_status', 'status_detail', 'counts_quota', 'error', 'reply', 'replied_at', 'sent_at', 'delivered_at', 'failed_at'];

    protected $casts = ['counts_quota' => 'boolean', 'segments' => 'integer', 'attempts' => 'array', 'replied_at' => 'datetime', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'failed_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Mensagens que contam na cota mensal do plano da conta (as que falharam ou não saíram não contam). */
    public function scopeCountingQuota(Builder $q, int $accountId): Builder
    {
        return $q->where('account_id', $accountId)->where('counts_quota', true)
            ->whereNotIn('status', ['failed', 'skipped', 'canceled'])->where('created_at', '>=', now()->startOfMonth());
    }

    /** Mesma regra do scopeCountingQuota para uma mensagem já carregada (selo "conta na cota" no histórico). */
    public function countsTowardQuota(): bool
    {
        return $this->counts_quota && ! in_array($this->status, ['failed', 'skipped', 'canceled'], true);
    }

    /**
     * Identificador do envio nos provedores (ext_id da SMS Mais, custom da Comtele): o id e um HMAC curto com a
     * chave do app e a data de criação, para dois ambientes (ou um banco recriado) na mesma conta do provedor não
     * repetirem identificadores. Sempre o mesmo para a mesma mensagem: repetido, a SMS Mais não envia em dobro.
     */
    public function externalId(): string
    {
        return 'odsign-'.$this->id.'-'.substr(hash_hmac('sha256', $this->id.'|'.$this->created_at?->getTimestamp(), (string) config('app.key')), 0, 8);
    }

    /**
     * Mensagem do identificador do envio. $legacy: aceita também o formato anterior da Comtele ("odsign:{id}", sem
     * HMAC), que só existe nos envios antigos dela (a SMS Mais sempre recebeu o formato novo).
     */
    public static function findByExternalId(string $reference, bool $legacy = false): ?self
    {
        if (preg_match('/^odsign-(\d+)-[a-f0-9]{8}$/', $reference, $m)) {
            $found = self::find((int) $m[1]);

            return $found && hash_equals($found->externalId(), $reference) ? $found : null;
        }

        return $legacy && preg_match('/^odsign:(\d+)$/', $reference, $m) ? self::find((int) $m[1]) : null;
    }

    /** Anota uma tentativa (provedor, quando, desfecho, detalhe); grava junto com o próximo save(). */
    public function recordAttempt(string $provider, string $outcome, ?string $detail = null): void
    {
        $list = $this->attempts ?? [];
        $list[] = ['provider' => $provider, 'at' => now()->toIso8601String(), 'outcome' => $outcome] + ($detail ? ['detail' => Str::limit($detail, 300)] : []);
        $this->attempts = array_slice($list, -self::MAX_ATTEMPTS);
    }

    /** Desfecho da última tentativa por este provedor (null: ainda não tentou). */
    public function lastOutcome(string $provider): ?string
    {
        foreach (array_reverse($this->attempts ?? []) as $a) {
            if (($a['provider'] ?? null) === $provider) {
                return $a['outcome'] ?? null;
            }
        }

        return null;
    }

    /** Saiu por outro provedor que não o primeiro tentado (a reserva entrou em ação). */
    public function usedFallback(): bool
    {
        $first = $this->attempts[0]['provider'] ?? null;

        return $this->provider !== null && $first !== null && $first !== $this->provider;
    }
}
