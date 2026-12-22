<?php

namespace App\Console\Commands;

use App\Models\Envelope;
use App\Services\AuditLogger;
use App\Services\CompletionService;
use App\Services\EnvelopeService;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifier;
use App\Services\Storage\DocumentStorageException;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Executado a cada hora: conclui envelopes já assinados cuja conclusão falhou, envia lembretes, avisos de expiração e expira envelopes vencidos. */
class ProcessEnvelopeSchedules extends Command
{
    protected $signature = 'envelopes:process-schedules';

    protected $description = 'Lembretes, avisos de expiração e expiração de envelopes';

    /** @var array<string, int> */
    protected array $done = ['reminded' => 0, 'warned' => 0, 'expired' => 0, 'completed' => 0];

    protected Notifier $notifier;

    protected AuditLogger $audit;

    protected CompletionService $completion;

    protected EnvelopeService $envelopes;

    protected EnvelopeAlerts $alerts;

    public function handle(Notifier $notifier, AuditLogger $audit, CompletionService $completion, EnvelopeService $envelopes, EnvelopeAlerts $alerts): int
    {
        [$this->notifier, $this->audit, $this->completion, $this->envelopes, $this->alerts] = [$notifier, $audit, $completion, $envelopes, $alerts];
        Tenant::clear();
        Envelope::envelopes()->whereIn('status', Envelope::SIGNABLE)->with(['recipients', 'sender', 'account'])->chunkById(100, function ($envelopes) {
            foreach ($envelopes as $e) {
                try {
                    if ($step = $this->process($e)) {
                        $this->done[$step]++;
                    }
                } catch (DocumentStorageException) {
                    // Detalhe já registrado no log pelo DocumentStorage; nova tentativa na próxima execução.
                } catch (\Throwable $ex) {
                    // A falha de um envelope (ex.: PDF que o FPDI não importa) vai para o log e não para a rotina: os das outras
                    // contas seguem com conclusões, lembretes, avisos e expirações.
                    report($ex);
                }
            }
        });

        $this->info("Lembretes: {$this->done['reminded']} · Avisos: {$this->done['warned']} · Expirados: {$this->done['expired']} · Concluídos: {$this->done['completed']}");

        return self::SUCCESS;
    }

    /** O que o envelope precisa agora, uma coisa por execução. */
    protected function process(Envelope $e): ?string
    {
        // Todos já assinaram, mas a conclusão falhou (ex.: S3 fora do ar ao gravar o PDF final): tenta de novo.
        if ($e->recipients->filter(fn ($r) => $r->needsAction() && ! $r->isDone())->isEmpty()) {
            $this->completion->complete($e);

            return 'completed';
        }

        if ($e->deadline()?->isPast()) {
            if (! $this->envelopes->expire($e)) {
                return null;
            }
            // Sem e-mail ao remetente: o aviso fica no sino dele.
            $this->alerts->expired($e);

            return 'expired';
        }

        // Parado entre uma ordem e outra (o processo caiu logo depois de uma assinatura): chama o próximo.
        if ($this->envelopes->resumeOrder($e)) {
            return null;
        }

        $current = $e->recipients->filter(fn ($r) => $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order);
        // Último convite da ordem atual (envio, vez da ordem, correção ou reenvio): lembrete e aviso contam a
        // partir dele. Antes, saíam minutos depois do convite.
        $invited = $current->max('sent_at');

        if ($e->expires_at && $e->expire_warn_days > 0 && ! $e->expire_warned
            && ($warnFrom = $e->deadline()->subDays($e->expire_warn_days))->isPast()) {
            // Convidado já dentro do prazo do aviso: o convite saiu com a data limite ("Disponível até").
            $warn = $current->reject(fn ($r) => $r->sent_at && $r->sent_at->gte($warnFrom));
            // Marcado antes de enviar: se algo falhar no meio, a pessoa não recebe o mesmo aviso a cada hora. O aviso vale como
            // lembrete deste ciclo (um lembrete agora mandaria um 2º e-mail).
            $e->update(['expire_warned' => true] + ($warn->isNotEmpty() && $e->reminder_enabled ? ['last_reminder_at' => now()] : []));
            foreach ($warn as $r) {
                $this->notifier->expiring($e, $r, $r->repeatToken());
            }
            $this->alerts->expiring($e);

            return 'warned';
        }

        if (! $e->reminder_enabled || ! feature('reminders', $e->sender) || $e->reminders_sent >= $e->reminder_max) {
            return null;
        }
        $last = $e->last_reminder_at ?? $e->sent_at;
        $wait = $e->last_reminder_at ? $e->reminder_frequency_days : $e->reminder_delay_days;
        if ($invited && (! $last || $invited->gt($last))) {
            // Convite mais novo que o último lembrete: o primeiro lembrete dele segue o prazo inicial.
            [$last, $wait] = [$invited, $e->reminder_delay_days];
        }
        if (! $last || $last->copy()->addDays(max(1, $wait))->isFuture()) {
            return null;
        }
        // Contado antes de enviar, pelo mesmo motivo do aviso.
        $e->update(['reminders_sent' => $e->reminders_sent + 1, 'last_reminder_at' => now()]);
        foreach ($current as $r) {
            $this->notifier->invitation($e, $r, $r->repeatToken(), reminder: true);
            $this->audit->log($e, 'reminder_sent', "Lembrete enviado a {$r->name} [{$r->contactLabel()}]", $r);
        }

        return 'reminded';
    }
}
