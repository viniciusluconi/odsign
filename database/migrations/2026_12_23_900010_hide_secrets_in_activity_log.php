<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registros antigos de Atividades: de senha, chave, token e hash fica só que mudaram, e o documento da conta e do parceiro
 * passa a ter parte oculta, como nos registros novos (ActivityLog::SKIPPED e SECRET, TaxId::mask). Quem, quando e o alvo
 * não mudam, e nenhum registro é apagado.
 */
return new class extends Migration
{
    private const FIELDS = [
        'two_factor_method', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_firebase_id',
        'pending_email', 'pending_email_at', 'firebase_uid', 'firebase_synced_at', 'tokens_valid_after', 'secret', 'secret_hash', 'events_secret', 'token_hash',
    ];

    public function up(): void
    {
        DB::table('activity_log')->where('action', 'updated')->whereIn('target_type', ['User', 'Webhook', 'ApiToken', 'OauthClient', 'Account', 'Partner'])->whereNotNull('changes')
            ->select(['id', 'changes'])->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    $changes = json_decode((string) $row->changes, true);
                    if (! is_array($changes)) {
                        continue;
                    }
                    $clean = $changes;
                    foreach (array_intersect(self::FIELDS, array_keys($changes)) as $field) {
                        $clean[$field] = 'alterado';
                    }
                    if (is_string($clean['document'] ?? null) && ! str_contains($clean['document'], '•')) {
                        $clean['document'] = $this->mask($clean['document']);
                    }
                    if ($clean !== $changes) {
                        DB::table('activity_log')->where('id', $row->id)->update(['changes' => json_encode($clean)]);
                    }
                }
            });
    }

    /** O valor oculto não volta. */
    public function down(): void {}

    /** Como TaxId::mask na data desta migração. */
    private function mask(string $value): string
    {
        $v = (string) preg_replace('/[^0-9A-Z]/', '', strtoupper($value));

        return match (strlen($v)) {
            11 => '•••.'.substr($v, 3, 3).'.'.substr($v, 6, 3).'-••',
            14 => substr($v, 0, 2).'.'.substr($v, 2, 3).'.•••/••••-'.substr($v, 12),
            default => 'alterado',
        };
    }
};
