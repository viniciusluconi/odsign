<?php

namespace App\Services\Ai;

use App\Jobs\ExtractRecipients;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\AiReading;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\Dates;
use App\Support\Hosting;
use Illuminate\Validation\ValidationException;

/**
 * Preencher com IA (11/12/2026, docs/integracoes/anthropic.md): quando a leitura do documento pela IA aparece, o limite de
 * leituras do mês e o começo de uma leitura. A leitura nunca bloqueia nada: sem ela, Preparar é o envio de sempre.
 *
 * Aparece quando a funcionalidade `envelopes.ai_recipients` vale para a pessoa (de base: o plano não decide), a
 * integração Anthropic está ligada com a chave e o administrador não desligou a IA da conta (Configurações › Dados da
 * empresa). Grátis em todos os planos, com até 1,5 vez o limite de envelopes do mês em leituras.
 */
class AiReadings
{
    public const FEATURE = 'envelopes.ai_recipients';

    public const INTEGRATION = 'anthropic';

    /** Ajuste da conta (accounts.settings): falso desliga as opções com IA para a conta inteira. */
    public const ACCOUNT_SETTING = 'ai.enabled';

    public function __construct(protected FeatureManager $features) {}

    /** Integração ligada e com a chave da API (sem ela, nada de IA aparece em lugar nenhum). */
    public static function integration(): ?Integration
    {
        $i = Integration::active(self::INTEGRATION);

        return $i && filled($i->credential('api_key')) ? $i : null;
    }

    public static function model(?Integration $i = null): string
    {
        $i ??= self::integration();

        return (string) ($i?->credential('model') ?: config('ai.default_model'));
    }

    /** Leituras por mês: 1,5 vez o limite de envelopes, para cima (null = sem limite; 0 com o plano parado). */
    public function limit(?Account $account): ?int
    {
        $envelopes = $account?->limit('max_envelopes_month');

        return $envelopes === null ? null : (int) ceil($envelopes * (float) config('ai.readings_per_envelope', 1.5));
    }

    /**
     * Leituras que contam no mês: as concluídas, as que a IA chegou a ler (com tokens) e as em curso; as que falharam
     * antes de a IA ler e as que ficaram sem resposta além de ai.stale_minutes (o worker caiu no meio) não contam.
     */
    public function usedThisMonth(int $accountId): int
    {
        $stale = now()->subMinutes((int) config('ai.stale_minutes', 5));

        return AiReading::where('account_id', $accountId)->where('created_at', '>=', Dates::monthStart())
            ->where(fn ($q) => $q->where('status', 'done')->orWhereNotNull('input_tokens')
                ->orWhere(fn ($p) => $p->where('status', 'pending')->where('created_at', '>=', $stale)))
            ->count();
    }

    public function remaining(?Account $account): ?int
    {
        $limit = $this->limit($account);

        return $limit === null || ! $account ? $limit : max(0, $limit - $this->usedThisMonth($account->id));
    }

    /** A IA aparece para a pessoa (funcionalidade, integração e o ajuste da conta), com ou sem leituras no mês. */
    public function shown(?User $user): bool
    {
        $account = $user?->account;

        return $account !== null
            && $this->features->enabled(self::FEATURE, $user)
            && (bool) $account->setting(self::ACCOUNT_SETTING, true)
            && self::integration() !== null;
    }

    /**
     * O que as telas precisam: se aparece, se dá para ler agora (motivo quando não dá) e as leituras que restam.
     *
     * @return array{shown: bool, available: bool, reason: string|null, remaining: int|null}
     */
    public function state(?User $user): array
    {
        if (! $this->shown($user)) {
            return ['shown' => false, 'available' => false, 'reason' => null, 'remaining' => null];
        }
        $remaining = $this->remaining($user->account);
        $reason = $remaining === 0 ? 'As leituras com IA deste mês acabaram. Preencha os destinatários como sempre.' : null;

        return ['shown' => true, 'available' => $reason === null, 'reason' => $reason, 'remaining' => $remaining];
    }

    /**
     * Entrou um documento no rascunho: Preparar pergunta se a IA pode preencher quem assina. A pergunta fica no envelope até a
     * resposta (start ou o descarte), porque a tela não tem outro caminho para a IA: recarregar ou voltar depois não a perde.
     * A leitura em curso e a que ainda não foi aplicada continuam: a tela pergunta depois delas. Falso: nada a perguntar.
     */
    public function offer(Envelope $envelope, User $user): bool
    {
        if (! $envelope->isDraft() || $envelope->is_template || ! $this->state($user)['available']) {
            return false;
        }
        // Direto na linha: a fila pode ter gravado o resultado de uma leitura enquanto o arquivo era convertido.
        Envelope::whereKey($envelope->getKey())
            ->where(fn ($q) => $q->whereNull('ai_extraction')->orWhereNotIn('ai_extraction->status', ['reading', 'done']))
            ->update(['ai_extraction' => ['status' => 'offered']]);

        return true;
    }

    /** Recusa a leitura quando a IA não aparece para a pessoa ou as leituras do mês acabaram. */
    public function assertAvailable(User $user): void
    {
        $state = $this->state($user);
        if (! $state['available']) {
            throw ValidationException::withMessages(['ai' => $state['reason'] ?? 'O Preencher com IA não está disponível nesta conta.']);
        }
    }

    /**
     * Começa a leitura do envelope: confere o que for preciso, registra a leitura e a põe na fila. Na hospedagem
     * compartilhada (fila pelo cron), roda depois da resposta, no mesmo processo, para não esperar até um minuto.
     *
     * @return array<string, mixed> a leitura como vai para a tela (AiReadings::present)
     */
    public function start(Envelope $envelope, User $user): array
    {
        $this->assertAvailable($user);
        if (! $envelope->isDraft() || $envelope->is_template) {
            throw ValidationException::withMessages(['ai' => 'A IA só preenche envelopes que ainda não foram enviados.']);
        }
        if (! $envelope->documents()->exists()) {
            throw ValidationException::withMessages(['ai' => 'Adicione o documento antes de pedir para a IA preencher.']);
        }
        $current = $this->present($envelope);
        if (($current['status'] ?? null) === 'reading') {
            return $current; // já está lendo (clique duplo, outra aba)
        }

        $reading = AiReading::create([
            'account_id' => $envelope->account_id, 'user_id' => $user->id, 'envelope_id' => $envelope->id,
            'status' => 'pending', 'model' => self::model(),
        ]);
        $envelope->forceFill(['ai_extraction' => ['status' => 'reading', 'reading_id' => $reading->id, 'started_at' => now()->toIso8601String()]])->save();
        ActivityLog::record('ai_requested', $envelope, [], 'Leitura dos destinatários pela IA');

        $job = new ExtractRecipients($reading->id);
        Hosting::shared() ? dispatch($job)->afterResponse() : dispatch($job);

        return $this->present($envelope->refresh()) ?? [];
    }

    /**
     * A leitura do envelope para a tela: situação (offered, reading, done, failed), as sugestões e os citados. A que passou do
     * tempo sem resposta vira falha (o worker caiu no meio, por exemplo), e a tela segue no manual.
     *
     * @return array<string, mixed>|null
     */
    public function present(Envelope $envelope): ?array
    {
        $x = $envelope->ai_extraction;
        if (! is_array($x) || ! isset($x['status'])) {
            return null;
        }
        if ($x['status'] === 'reading' && isset($x['started_at']) && now()->diffInMinutes($x['started_at'], true) >= (int) config('ai.stale_minutes', 5)) {
            // Fica gravado: a leitura sem resposta deixa de contar no limite e a tela não espera de novo. Se a fila ainda
            // terminar depois, o resultado dela vale (ExtractRecipients só grava com o envelope esperando esta leitura).
            AiReading::whereKey($x['reading_id'] ?? 0)->where('status', 'pending')->update(['status' => 'failed', 'error' => 'Sem resposta da fila no tempo esperado.']);
            $x = ['status' => 'failed', 'reading_id' => $x['reading_id'] ?? null, 'error' => RecipientExtractor::GENERIC_ERROR];
            $envelope->forceFill(['ai_extraction' => $x])->save();
        }

        return self::shape($x);
    }

    /**
     * A leitura no formato das telas, no site e nos apps.
     *
     * @param  array<string, mixed>  $x
     * @return array<string, mixed>
     */
    public static function shape(array $x): array
    {
        return [
            'status' => $x['status'],
            'document_type' => $x['document_type'] ?? null,
            'recipients' => $x['recipients'] ?? [],
            'omitted' => (int) ($x['omitted'] ?? 0),
            'mentioned' => $x['mentioned'] ?? [],
            'error' => $x['error'] ?? null,
            'finished_at' => $x['finished_at'] ?? null,
        ];
    }
}
