<?php

namespace App\Services\Mail;

use App\Models\EmailSuppression;

/**
 * Endereços que não recebem e-mails da plataforma. Devolução permanente (5.x.x: caixa ou domínio inexistente) bloqueia
 * até alguém liberar; temporárias (4.x.x: caixa cheia, servidor fora) só a partir da terceira em 7 dias, por 7 dias.
 * Os e-mails de código e de senha passam sempre (SuppressionGuard): são a forma de recuperar o acesso.
 */
class Suppressions
{
    public const SOFT_LIMIT = 3;

    public const SOFT_WINDOW_DAYS = 7;

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function activeFor(string $email): ?EmailSuppression
    {
        $row = EmailSuppression::where('email', self::normalize($email))->where('active', true)->first();
        if ($row && $row->suppressed_until && $row->suppressed_until->isPast()) {
            $row->update(['active' => false, 'bounce_count' => 0]);

            return null;
        }

        return $row;
    }

    public static function recordBounce(string $email, string $status, string $detail): EmailSuppression
    {
        $email = self::normalize($email);
        $hard = str_starts_with($status, '5');
        $row = EmailSuppression::where('email', $email)->first();
        $recent = $row && $row->last_event_at && $row->last_event_at->gt(now()->subDays(self::SOFT_WINDOW_DAYS));
        $count = ($recent ? (int) $row->bounce_count : 0) + 1;
        $data = ['reason' => $hard ? 'hard_bounce' : 'soft_bounce', 'detail' => mb_substr(trim($status.' '.$detail), 0, 500), 'bounce_count' => $count, 'last_event_at' => now()];
        if ($hard) {
            $data += ['active' => true, 'suppressed_until' => null];
        } elseif ($count >= self::SOFT_LIMIT) {
            $data += ['active' => true, 'suppressed_until' => now()->addDays(self::SOFT_WINDOW_DAYS)];
        } elseif (! $row || $row->reason !== 'hard_bounce') {
            $data += ['active' => false];
        } else {
            unset($data['reason']);
        }
        if ($row) {
            $row->update($data);

            return $row;
        }

        return EmailSuppression::create(['email' => $email] + $data);
    }

    public static function block(string $email, ?string $detail = null): EmailSuppression
    {
        return EmailSuppression::updateOrCreate(['email' => self::normalize($email)], ['reason' => 'manual', 'detail' => $detail, 'active' => true, 'suppressed_until' => null, 'last_event_at' => now()]);
    }

    public static function release(string $email): bool
    {
        return EmailSuppression::where('email', self::normalize($email))->update(['active' => false, 'bounce_count' => 0, 'suppressed_until' => null]) > 0;
    }
}
