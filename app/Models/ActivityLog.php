<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class ActivityLog extends Model
{
    protected $table = 'activity_log';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    /**
     * De quem o log guarda dados pessoais (nome, e-mail, celular, assunto e mensagem). Com a exclusão, o que ele já dizia
     * deles sai, e ficam só quem fez, o quê e quando, com o número no lugar do nome.
     */
    public const PERSONAL = [Envelope::class, User::class, Account::class, Contact::class, Partner::class];

    /** $system: ação automática do sistema, sem autor, mesmo dentro da sessão de alguém (ex.: a volta para a IA). */
    public static function record(string $action, ?Model $target = null, array $changes = [], ?string $description = null, bool $system = false): void
    {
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
                'description' => $description ?? ($target && method_exists($target, 'activityLabel') ? $target->activityLabel() : null),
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
}
