<?php

namespace App\Console\Commands;

use App\Models\Envelope;
use App\Services\AuditLogger;
use App\Services\CompletionService;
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

    public function handle(Notifier $notifier, AuditLogger $audit, CompletionService $completion, EnvelopeAlerts $alerts): int
    {
        Tenant::clear();
        $reminded = $expired = $warned = $completed = 0;

        Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])->with(['recipients', 'sender', 'account'])->chunkById(100, function ($envelopes) use ($notifier, $audit, $completion, $alerts, &$reminded, &$expired, &$warned, &$completed) {
            foreach ($envelopes as $e) {
                // Todos já assinaram, mas a conclusão falhou (ex.: S3 fora do ar ao gravar o PDF final): tenta de novo.
                if ($e->recipients->filter(fn ($r) => $r->needsAction() && ! $r->isDone())->isEmpty()) {
                    try {
                        $completion->complete($e);
                        $completed++;
                    } catch (DocumentStorageException) {
                        // Detalhe já registrado no log pelo DocumentStorage; nova tentativa na próxima execução.
                    } catch (\Throwable $ex) {
                        // Outra falha (ex.: PDF que o FPDI não importa): vai para o log e não trava os demais envelopes
                        // (conclusões, lembretes, avisos e expirações seguem); nova tentativa na próxima execução.
                        report($ex);
                    }

                    continue;
                }

                if ($e->expire_enabled && $e->expires_at && $e->expires_at->isPast()) {
                    $e->update(['status' => 'expired', 'status_changed_at' => now()]);
                    $e->recipients->each->update(['token_hash' => null]);
                    $audit->log($e, 'expired', 'O envelope expirou sem ser concluído');
                    // Sem e-mail ao remetente: o aviso fica no sino dele.
                    $alerts->expired($e);
                    $expired++;

                    continue;
                }

                $current = $e->recipients->filter(fn ($r) => $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order);
                // Último convite da ordem atual (envio, vez da ordem, correção ou reenvio): lembrete e aviso contam a
                // partir dele. Antes, saíam minutos depois do convite e o novo token invalidava o link que acabara de chegar.
                $invited = $current->max('sent_at');

                if ($e->expire_enabled && $e->expires_at && $e->expire_warn_days > 0 && ! $e->expire_warned
                    && ($warnFrom = $e->expires_at->copy()->subDays($e->expire_warn_days))->isPast()) {
                    $sent = 0;
                    foreach ($current as $r) {
                        // Convidado já dentro do prazo do aviso: o convite saiu com a data limite ("Disponível até").
                        if ($r->sent_at && $r->sent_at->gte($warnFrom)) {
                            continue;
                        }
                        $notifier->expiring($e, $r, $r->issueToken(max(1, $e->expire_warn_days + 1)));
                        $sent++;
                    }
                    $alerts->expiring($e);
                    // O aviso vale como lembrete deste ciclo: um lembrete agora mandaria um 2º e-mail e
                    // reemitiria o token, invalidando o link do aviso que acabou de sair.
                    $e->update(['expire_warned' => true] + ($sent && $e->reminder_enabled ? ['last_reminder_at' => now()] : []));
                    $warned++;

                    continue;
                }

                if (! $e->reminder_enabled || ! feature('reminders', $e->sender) || $e->reminders_sent >= $e->reminder_max) {
                    continue;
                }
                $last = $e->last_reminder_at ?? $e->sent_at;
                $wait = $e->last_reminder_at ? $e->reminder_frequency_days : $e->reminder_delay_days;
                if ($invited && (! $last || $invited->gt($last))) {
                    // Convite mais novo que o último lembrete: o primeiro lembrete dele segue o prazo inicial.
                    [$last, $wait] = [$invited, $e->reminder_delay_days];
                }
                if (! $last || $last->copy()->addDays(max(1, $wait))->isFuture()) {
                    continue;
                }
                foreach ($current as $r) {
                    // Mesma validade do convite (EnvelopeService::activateRoutingOrder); o novo link substitui o anterior.
                    $notifier->invitation($e, $r, $r->issueToken(max(1, (int) ($e->expire_after_days ?: 30))), reminder: true);
                    $audit->log($e, 'reminder_sent', "Lembrete enviado a {$r->name} [{$r->contactLabel()}]", $r);
                }
                $e->update(['reminders_sent' => $e->reminders_sent + 1, 'last_reminder_at' => now()]);
                $reminded++;
            }
        });

        $this->info("Lembretes: {$reminded} · Avisos: {$warned} · Expirados: {$expired} · Concluídos: {$completed}");

        return self::SUCCESS;
    }
}
