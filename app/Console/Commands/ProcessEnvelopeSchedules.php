<?php

namespace App\Console\Commands;

use App\Models\Envelope;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Executado a cada hora: envia lembretes, avisos de expiração e expira envelopes vencidos. */
class ProcessEnvelopeSchedules extends Command
{
    protected $signature = 'envelopes:process-schedules';

    protected $description = 'Lembretes, avisos de expiração e expiração de envelopes';

    public function handle(Notifier $notifier, AuditLogger $audit): int
    {
        Tenant::clear();
        $reminded = $expired = $warned = 0;

        Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])->with(['recipients', 'sender', 'account'])->chunkById(100, function ($envelopes) use ($notifier, $audit, &$reminded, &$expired, &$warned) {
            foreach ($envelopes as $e) {
                if ($e->expire_enabled && $e->expires_at && $e->expires_at->isPast()) {
                    $e->update(['status' => 'expired', 'status_changed_at' => now()]);
                    $e->recipients->each->update(['token_hash' => null]);
                    $audit->log($e, 'expired', 'O envelope expirou sem ser concluído');
                    $expired++;

                    continue;
                }

                $current = $e->recipients->filter(fn ($r) => $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order);

                if ($e->expire_enabled && $e->expires_at && $e->expire_warn_days > 0 && ! $e->expire_warned
                    && $e->expires_at->copy()->subDays($e->expire_warn_days)->isPast()) {
                    foreach ($current as $r) {
                        $notifier->expiring($e, $r, $r->issueToken(max(1, $e->expire_warn_days + 1)));
                    }
                    $e->update(['expire_warned' => true]);
                    $warned++;
                }

                if (! $e->reminder_enabled || ! feature('reminders', $e->sender) || $e->reminders_sent >= $e->reminder_max) {
                    continue;
                }
                $last = $e->last_reminder_at ?? $e->sent_at;
                $wait = $e->last_reminder_at ? $e->reminder_frequency_days : $e->reminder_delay_days;
                if (! $last || $last->copy()->addDays(max(1, $wait))->isFuture()) {
                    continue;
                }
                foreach ($current as $r) {
                    $notifier->invitation($e, $r, $r->issueToken(max(1, (int) $e->expire_after_days)), reminder: true);
                    $audit->log($e, 'reminder_sent', "Lembrete enviado a {$r->name} [{$r->email}]", $r);
                }
                $e->update(['reminders_sent' => $e->reminders_sent + 1, 'last_reminder_at' => now()]);
                $reminded++;
            }
        });

        $this->info("Lembretes: {$reminded} · Avisos: {$warned} · Expirados: {$expired}");

        return self::SUCCESS;
    }
}
