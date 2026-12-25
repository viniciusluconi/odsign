<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    use MassPrunable;

    protected $table = 'activity_log';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    /**
     * De quem o log guarda dados pessoais (nome, e-mail, celular, assunto, mensagem e o final escolhido de um link). Com a exclusão, o que ele já dizia
     * deles sai, e ficam só quem fez, o quê e quando, com o número no lugar do nome.
     */
    public const PERSONAL = [Envelope::class, User::class, Account::class, Contact::class, Partner::class, ShortUrl::class];

    /** Fora do registro automático (LogsActivity): o que tem registro próprio (duas etapas, troca de e-mail) e o que o app grava sozinho. */
    public const SKIPPED = [
        'updated_at', 'last_login_at', 'invited_at', 'phone_invite_dismissed_at', 'remember_token', 'tokens_valid_after', 'firebase_uid', 'firebase_synced_at', 'pending_email', 'pending_email_at',
        'two_factor_method', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_firebase_id',
    ];

    /** Só o nome do campo no registro, nunca o valor. */
    public const SECRET = ['password', 'credentials', 'secret', 'secret_hash', 'events_secret', 'token_hash'];

    protected static bool $paused = false;

    /** Roda $callback sem registrar nada: o que ele grava não é uma ação de ninguém. */
    public static function withoutRecording(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;
        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    /** $system: ação automática do sistema, sem autor, mesmo dentro da sessão de alguém (ex.: a volta para a IA). */
    public static function record(string $action, ?Model $target = null, array $changes = [], ?string $description = null, bool $system = false): void
    {
        if (self::$paused) {
            return;
        }

        try {
            $user = $system ? null : auth()->user();
            // A própria conta quando ela é o alvo (ex.: suspensa pelo agendador ou reativada pela baixa do Superadmin): sem
            // isso o registro ia para a conta de quem agiu, ou para nenhuma, e sumia do histórico da conta. Excluída, ela não
            // existe mais para receber o registro: fica o id (target_id).
            $accountId = $target instanceof Account
                ? ($target->exists ? $target->getKey() : null)
                : ($target?->account_id ?? Tenant::id() ?? $user?->account_id);
            // Transação própria, que dentro de outra vira um ponto de retorno: no PostgreSQL, um registro recusado faria a
            // operação principal inteira ser desfeita sem nenhum erro.
            DB::transaction(fn () => static::create([
                'user_id' => $user?->id,
                'impersonator_id' => ! $system && session()->has('impersonator_id') ? session('impersonator_id') : null,
                'account_id' => $accountId,
                'action' => $action,
                'target_type' => $target ? class_basename($target) : null,
                'target_id' => $target?->getKey(),
                // A coluna guarda 255: acima disso o PostgreSQL recusaria o registro inteiro.
                'description' => Str::limit($description ?? ($target && method_exists($target, 'activityLabel') ? $target->activityLabel() : ''), 254, '…') ?: null,
                'changes' => $changes ?: null,
                'ip' => request()?->ip(),
                'created_at' => now(),
            ]));
        } catch (\Throwable) {
            // Nunca interromper a operação principal por falha de log.
        }
    }

    /** O alvo foi excluído de vez (LogsActivity). */
    public static function forget(Model $target): void
    {
        if (in_array($target::class, self::PERSONAL, true)) {
            $rows = static::where('target_type', class_basename($target))->where('target_id', (string) $target->getKey());
            (clone $rows)->update(['description' => self::numberOf($target->getKey()), 'changes' => null]);
            // Sem usuário, o endereço é de quem agiu pelo link: a pessoa que assinou ou que fez o cadastro.
            $rows->whereNull('user_id')->update(['ip' => null]);
        }
    }

    /** O que fica no lugar do nome do alvo excluído: "#12", ou o começo do código do envelope. */
    public static function numberOf(int|string $key): string
    {
        return '#'.substr((string) $key, 0, 8);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** 1 ano (23/12/2026). Nenhuma regra do app lê registro mais antigo que um mês; a prova do envelope é a trilha (audit_events). */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subYear());
    }
}
